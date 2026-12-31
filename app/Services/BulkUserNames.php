<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use ZipArchive;

final class BulkUserNames
{
    public function read(UploadedFile $file): array
    {
        $path = $file->getPathname();
        $book = null;
        try {
            $reader = IOFactory::createReaderForFile($path);
            if (! $reader instanceof Xlsx && ! $reader instanceof Xls) {
                $this->invalid('Gunakan berkas Excel .xlsx atau .xls.');
            }
            if ($reader instanceof Xlsx) {
                $zip = new ZipArchive;
                if ($zip->open($path) !== true) {
                    $this->invalid('Berkas Excel rusak.');
                }
                $bytes = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $bytes += $zip->statIndex($i)['size'];
                }
                $zip->close();
                if ($bytes > 32 * 1024 * 1024) {
                    $this->invalid('Isi Excel terlalu besar. Salin kolom yang diperlukan ke berkas baru.');
                }
            }
            $sheet = $reader->listWorksheetNames($path)[0] ?? null;
            if ($sheet === null) {
                $this->invalid('Lembar kerja tidak ditemukan.');
            }
            $reader->setLoadSheetsOnly([$sheet]);
            $reader->setReadEmptyCells(false);
            $reader->setReadFilter(new class implements IReadFilter
            {
                private int $count = 0;

                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    if ($row > 5100 || ++$this->count > 100000) {
                        throw ValidationException::withMessages(['excel' => 'Maksimal 5.000 baris data dan 100.000 sel.']);
                    }

                    return true;
                }
            });
            $book = $reader->load($path);
            $page = $book->getSheet(0);
            $columns = $rows = [];
            foreach ($page->getCoordinates() as $address) {
                [$letter, $number] = Coordinate::coordinateFromString($address);
                $number = (int) $number;
                $cell = $page->getCell($address);
                $raw = $cell->getValue();
                if ($raw === null || $raw === '') {
                    continue;
                }
                $columns[$letter] ??= '';
                // Never evaluate formulas from uploaded workbooks.
                if ($cell->isFormula() || $cell->getDataType() === DataType::TYPE_ERROR || is_bool($raw)) {
                    $value = null;
                } elseif ($raw instanceof RichText) {
                    $value = trim($raw->getPlainText());
                } else {
                    $value = trim(is_string($raw) ? $raw : $cell->getFormattedValue());
                }
                $rows[$number][$letter] = $value !== null && mb_strlen($value) <= 255 ? $value : null;
            }
            if (! $rows || count($columns) < 2) {
                $this->invalid('Excel perlu memuat kolom username dan nama lengkap.');
            }
            uksort($columns, fn ($a, $b) => Coordinate::columnIndexFromString($a) <=> Coordinate::columnIndexFromString($b));

            ksort($rows);
            $header = 0;
            $suggested = [];
            $best = 0;
            foreach ($rows as $number => $cells) {
                if ($number > 100) {
                    break;
                }
                $found = [];
                foreach ($cells as $letter => $value) {
                    $label = preg_replace('/[^a-z0-9]/', '', strtolower($value ?? ''));
                    $field = match ($label) {
                        'username', 'user', 'login', 'userid', 'namapengguna', 'namaakun' => 'username',
                        'namalengkap', 'namalengkapbaru', 'fullname', 'nama', 'namaasli', 'namakaryawan', 'namapegawai' => 'full_name',
                        default => null,
                    };
                    if ($field) {
                        $found[$field][] = $letter;
                    }
                }
                if (count($found) > $best && count(array_filter($cells, fn ($v) => $v !== null && $v !== '')) >= 2 && $number < array_key_last($rows)) {
                    $header = $number;
                    $best = count($found);
                    $suggested = [];
                    foreach ($found as $field => $letters) {
                        if (count($letters) === 1) {
                            $suggested[$field] = $letters[0];
                        }
                    }
                }
            }

            return compact('sheet', 'columns', 'rows', 'header', 'suggested');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->invalid('Excel tidak dapat dibaca. Gunakan berkas .xlsx atau .xls yang tidak diproteksi.');
        } finally {
            $book?->disconnectWorksheets();
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['excel' => $message]);
    }

    public function preview(array $rows, string $username, string $fullName): array
    {
        $items = $counts = [];
        foreach ($rows as $number => $cells) {
            $login = $cells[$username] ?? '';
            $new = $cells[$fullName] ?? '';
            if (! array_key_exists($username, $cells) && ! array_key_exists($fullName, $cells)) {
                continue;
            }
            $key = mb_strtolower($login);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            $items[] = compact('number', 'login', 'new', 'key');
        }

        $matches = [];
        foreach (array_chunk(array_keys($counts), 400) as $keys) {
            $users = User::query()->select(['id', 'name', 'nama_lengkap'])
                ->whereIn(User::query()->getConnection()->raw('LOWER(name)'), array_map('strval', $keys))->get();
            foreach ($users as $user) {
                $matches[mb_strtolower($user->name)][] = $user;
            }
        }

        foreach ($items as &$item) {
            $key = $item['key'];
            $users = $matches[$key] ?? [];
            $user = count($users) === 1 ? $users[0] : null;
            $item['old'] = $user?->nama_lengkap;
            $item['status'] = match (true) {
                $item['login'] === '' => 'Username kosong atau tidak valid',
                $counts[$key] > 1 => 'Username berulang di Excel',
                $item['new'] === '' => 'Nama kosong atau tidak valid',
                ! $users => 'Username tidak ditemukan',
                ! $user => 'Username akun ambigu',
                $item['old'] === $item['new'] => 'Tidak berubah',
                default => 'Siap diperbarui',
            };
            if ($item['status'] === 'Siap diperbarui') {
                $item['id'] = $user->id;
                $item['account'] = $user->name;
            }
            unset($item['key']);
        }
        unset($item);

        return $items;
    }

    public function apply(array $items): int
    {
        $changed = 0;
        $mysql = (new User)->getConnection()->getDriverName() === 'mysql';
        foreach ($items as $item) {
            if (! isset($item['id'])) {
                continue;
            }
            // Compare the original values in the write itself, including on legacy MyISAM.
            $query = User::query()->whereKey($item['id']);
            if ($mysql) {
                $query->whereRaw('BINARY name = ? AND BINARY nama_lengkap <=> ?', [$item['account'], $item['old']]);
            } else {
                $query->where('name', $item['account'])->where('nama_lengkap', $item['old']);
            }
            $changed += $query->update(['nama_lengkap' => $item['new']]);
        }

        return $changed;
    }
}
