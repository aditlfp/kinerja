<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class BulkUpdateUserTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('mysql');
        DB::unprepared("CREATE TABLE users(id INTEGER PRIMARY KEY, name TEXT, nama_lengkap TEXT, updated_at TEXT, deleted_at TEXT);
            INSERT INTO users VALUES (1,'SAC001','Lama',NULL,NULL),(2,'SAC002','Dua',NULL,NULL),
            (3,'X','Dihapus',NULL,'2026-01-01'),(4,'0007','Tujuh',NULL,NULL);");
        $this->admin = (new User)->forceFill(['id' => 42, 'role_id' => 2]);
        $this->actingAs($this->admin);
    }

    private function upload(string $format = 'Xlsx'): array
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([
            ['Data contoh'],
            ['Nama asli', 'Unit', 'Login'],
            ['Nama baru', 'A', ' sac001 '],
            ['A', 'A', 'SAC002'],
            ['B', 'A', 'sac002'],
            ['Abaikan', 'A', 'X'],
            [null, 'A', 'unknown'],
            ['=1+1', 'A', '0007'],
        ]);
        ob_start();
        IOFactory::createWriter($book, $format)->save('php://output');
        $file = UploadedFile::fake()->createWithContent('data.'.strtolower($format), ob_get_clean());
        $this->post(route('admin.user.bulkUpdate.upload'), ['excel' => $file])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.user.bulkUpdate'));

        return $this->get(route('admin.user.bulkUpdate'))->assertOk()->assertSee('C — Login')->viewData('state');
    }

    private function preview(array $state): array
    {
        $this->post(route('admin.user.bulkUpdate.preview'), [
            'token' => $state['token'], 'username' => 'C', 'full_name' => 'A',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return $this->get(route('admin.user.bulkUpdate'))->assertOk()
            ->assertSee('Username berulang di Excel')->assertSee('Username tidak ditemukan')
            ->assertSee('Nama kosong atau tidak valid')->assertSee('Perbarui 1 nama')->viewData('state');
    }

    public function test_only_previewed_changes_are_applied_once(): void
    {
        $this->get(route('admin.user.bulkUpdate'))->assertOk()->assertSee('Baca kolom Excel');
        $state = $this->upload();
        $this->assertSame(2, $state['header']);
        $this->assertSame('C', $state['suggested']['username']);
        $this->assertSame('A', $state['suggested']['full_name']);
        $state = $this->preview($state);
        $this->assertDatabaseHas('users', ['id' => 1, 'nama_lengkap' => 'Lama']);
        $url = route('admin.user.bulkUpdate.apply');
        $this->post($url, ['token' => $state['token']])->assertSessionHasErrors('confirm');
        $payload = ['token' => $state['token'], 'confirm' => 1, 'items' => [['id' => 2, 'new' => 'Palsu']]];
        $this->post($url, $payload)->assertRedirect()->assertSessionHas('bulk_result.changed', 1);
        $this->assertSame(['Nama baru', 'Dua', 'Dihapus', 'Tujuh'], DB::table('users')->orderBy('id')->pluck('nama_lengkap')->all());
        $this->post($url, $payload)->assertSessionHasErrors('excel');
    }

    public function test_rejects_same_column_and_skips_concurrent_changes(): void
    {
        $state = $this->upload('Xls');
        $this->post(route('admin.user.bulkUpdate.preview'), [
            'token' => $state['token'], 'username' => 'C', 'full_name' => 'C',
        ])->assertSessionHasErrors('full_name');
        $preview = $this->preview($state);
        DB::table('users')->where('id', 1)->update(['nama_lengkap' => 'Diubah admin lain']);
        $this->post(route('admin.user.bulkUpdate.apply'), ['token' => $preview['token'], 'confirm' => 1])
            ->assertSessionHas('bulk_result.stale', 1);
        $this->assertDatabaseHas('users', ['id' => 1, 'nama_lengkap' => 'Diubah admin lain']);
    }

    public function test_headerless_file_keeps_the_first_employee_and_allows_manual_selection(): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([['SAC001', 'Rani'], ['SAC002', 'Arif']]);
        ob_start();
        IOFactory::createWriter($book, 'Xlsx')->save('php://output');
        $file = UploadedFile::fake()->createWithContent('pegawai.xlsx', ob_get_clean());
        $this->post(route('admin.user.bulkUpdate.upload'), ['excel' => $file])->assertSessionHasNoErrors();
        $state = $this->get(route('admin.user.bulkUpdate'))->assertSee('Tanpa nama kolom')->viewData('state');
        $this->assertSame(0, $state['header']);
        foreach ([0 => 2, 1 => 1] as $header => $ready) {
            $this->post(route('admin.user.bulkUpdate.preview'), [
                'token' => $state['token'], 'header' => $header, 'username' => 'A', 'full_name' => 'B',
            ])->assertSessionHasNoErrors();
            $state = $this->get(route('admin.user.bulkUpdate'))->assertOk()->viewData('state');
            $this->assertSame($ready, $state['ready']);
            $this->assertSame($header + 1, $state['items'][0]['number']);
        }
    }

    public function test_admin_only_and_cancel(): void
    {
        $state = $this->upload();
        $this->post(route('admin.user.bulkUpdate.cancel'), ['token' => $state['token']])->assertRedirect();
        $this->get(route('admin.user.bulkUpdate'))->assertSee('Baca kolom Excel');
        $this->actingAs((new User)->forceFill(['id' => 5, 'role_id' => 1]));
        $this->get(route('admin.user.bulkUpdate'))->assertForbidden();
    }
}
