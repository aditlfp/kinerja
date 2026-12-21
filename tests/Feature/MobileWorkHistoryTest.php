<?php

namespace Tests\Feature;

use App\Http\Controllers\Mobile\PersonalController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MobileWorkHistoryTest extends TestCase
{
    private function history(array $query): array
    {
        $request = Request::create('/', 'GET', $query);
        $request->setUserResolver(fn () => (new User())->forceFill(['id' => 1]));
        return app(PersonalController::class)->history($request)->getData(true);
    }

    public function test_selected_month_includes_both_boundaries_only_for_signed_in_user(): void
    {
        config(['database.default' => 'history_test', 'database.connections.history_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        $this->travelTo(now()->setDate(2027, 1, 10));
        DB::statement('CREATE TABLE absensis (id INTEGER PRIMARY KEY, user_id INTEGER, tanggal_absen TEXT, shift_id INTEGER)');
        DB::statement('CREATE TABLE laporans (id INTEGER PRIMARY KEY, user_id INTEGER, created_at TEXT, ruangan_id INTEGER)');
        foreach (['2026-11-30 23:59:59','2026-12-01 00:00:00','2026-12-31 23:59:59','2027-01-01 00:00:00'] as $timestamp) {
            foreach ([1,2] as $user) {
                DB::table('absensis')->insert(['user_id'=>$user, 'tanggal_absen'=>substr($timestamp,0,10)]);
                DB::table('laporans')->insert(['user_id'=>$user, 'created_at'=>$timestamp]);
            }
        }
        $previous = $this->history(['month'=>'2026-12']);
        $current = $this->history([]);
        $this->assertSame('2027-01', $current['month']);
        foreach (['attendance','reports'] as $key) {
            $this->assertSame(['2026-12-31','2026-12-01'], array_column($previous[$key]['data'], 'date'));
            $this->assertSame(['2027-01-01'], array_column($current[$key]['data'], 'date'));
        }
    }

    public function test_rejects_invalid_month(): void
    {
        $this->expectException(ValidationException::class);
        $this->history(['month'=>'2026-13']);
    }
}
