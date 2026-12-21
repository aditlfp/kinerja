<?php

namespace Tests\Feature;

use App\Http\Controllers\Mobile\LeaderCsRekapController;
use App\Models\User;
use App\Notifications\OvertimeSubmitted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MobileRecapBulkTest extends TestCase
{
    private User $leader;
    private LeaderCsRekapController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        DB::purge('mysql');
        Notification::fake();
        DB::statement('CREATE TABLE jabatans (id INTEGER PRIMARY KEY, code_jabatan TEXT, type_jabatan TEXT)');
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, nama_lengkap TEXT, jabatan_id INTEGER, devisi_id INTEGER, kerjasama_id INTEGER, role_id INTEGER, status_id INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE rekap_due_date_settings (id INTEGER PRIMARY KEY, due_date TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE overtimes (id INTEGER PRIMARY KEY, user_id INTEGER, status TEXT, date_overtime TEXT, updated_at TEXT)');
        DB::statement("INSERT INTO jabatans VALUES (10,'CO-CS','CS'),(11,'SPV','CS')");
        DB::statement("INSERT INTO users VALUES (1,'Leader',10,9,1,1,1,NULL),(2,'Other',10,9,2,1,1,NULL),(3,'Supervisor',11,9,1,1,1,NULL)");
        $this->leader = User::findOrFail(1);
        $this->controller = app(LeaderCsRekapController::class);
        for ($i = 1; $i <= 24; $i++) {
            DB::table('overtimes')->insert([
                'id' => $i, 'user_id' => $i === 22 ? 2 : 1,
                'date_overtime' => ($i === 23 ? now()->subMonthNoOverflow() : now())->toDateString(),
                'status' => $i === 24 ? 'Approved' : ($i % 2 ? 'pending' : null),
            ]);
        }
    }

    private function input(array $data = []): Request
    {
        $request = Request::create('/', 'POST', $data);
        $request->setUserResolver(fn () => $this->leader);
        return $request;
    }

    public function test_bulk_scopes_all_pages_to_current_team_and_month_and_rejects_replays(): void
    {
        $data = $this->controller->index($this->input(), 'lembur')->getData(true);
        $this->assertCount(20, $data['items']);
        $this->assertSame(21, $data['bulk']['count']);
        $request = $this->input($data['bulk']);
        $this->assertSame(21, $this->controller->submitAll($request, 'lembur')->getData(true)['submitted']);
        $this->assertSame(21, DB::table('overtimes')->where('status','Di Ajukan')->count());
        $this->assertSame(0, DB::table('overtimes')->where('id','>',21)->where('status','Di Ajukan')->count());
        Notification::assertSentToTimes(User::find(3), OvertimeSubmitted::class, 21);
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Daftar draf berubah');
        $this->controller->submitAll($request, 'lembur');
    }

    public function test_changed_data_is_not_partially_sent(): void
    {
        $bulk = $this->controller->index($this->input(), 'lembur')->getData(true)['bulk'];
        DB::table('overtimes')->where('id', 1)->update(['status'=>'Approved']);
        try {
            $this->controller->submitAll($this->input($bulk), 'lembur');
            $this->fail('Expected conflict');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->assertSame(0, DB::table('overtimes')->where('status','Di Ajukan')->count());
        Notification::assertNothingSent();
    }

    public function test_lock_is_checked_again_before_submit(): void
    {
        $bulk = $this->controller->index($this->input(), 'lembur')->getData(true)['bulk'];
        DB::table('rekap_due_date_settings')->insert(['due_date'=> now()->startOfDay()]);
        try {
            $this->controller->submitAll($this->input($bulk), 'lembur');
            $this->fail('Expected closed period');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        Notification::assertNothingSent();
    }

    public function test_single_submission_still_notifies_only_once(): void
    {
        $this->controller->submit($this->input(), 'lembur', 1);
        $this->assertSame(1, DB::table('overtimes')->where('status', 'Di Ajukan')->count());
        Notification::assertSentToTimes(User::find(3), OvertimeSubmitted::class, 1);
    }

    public function test_bulk_never_includes_other_months_even_with_unfiltered_history(): void
    {
        DB::statement('CREATE TABLE person_outs (id INTEGER PRIMARY KEY, user_id INTEGER, status TEXT, out_date TEXT, updated_at TEXT)');
        foreach (['2026-11-30', '2026-12-01', '2027-01-01'] as $day) {
            DB::table('person_outs')->insert(['user_id' => 1, 'out_date' => $day, 'status' => 'pending']);
        }
        $type = 'personil-keluar';
        $data = $this->controller->index($this->input(), $type)->getData(true);
        $this->assertCount(3, $data['items']);
        $this->assertSame('2026-12', $data['bulk']['month']);
        $this->assertSame(1, $data['bulk']['count']);
        foreach (['2026-11','2027-01'] as $other) {
            $request = $this->input(['month' => $other, 'snapshot' => $data['bulk']['snapshot']]);
            $this->assertNull($this->controller->index($request, $type)->getData(true)['bulk']);
            try {
                $this->controller->submitAll($request, $type);
                $this->fail('Expected invalid period');
            } catch (HttpException $error) {
                $this->assertSame(409, $error->getStatusCode());
            }
        }
        $this->controller->submitAll($this->input($data['bulk']), $type);
        $this->assertSame(['2026-12-01'], DB::table('person_outs')->where('status','Di Ajukan')->pluck('out_date')->all());
    }

    public function test_unset_or_reset_deadline_keeps_recap_open_after_the_21st(): void
    {
        $this->travelTo(now()->day(30));
        $get = fn () => $this->controller->index($this->input(), 'lembur')->getData(true);
        $this->assertFalse($get()['locked']);
        $this->assertNull($get()['deadline']);
        DB::table('rekap_due_date_settings')->insert(['due_date' => '2000-01-12 10:15:00']);
        $this->assertTrue($get()['locked']);
        DB::table('rekap_due_date_settings')->delete();
        $this->assertFalse($get()['locked']);
        $this->controller->submit($this->input(), 'lembur', 1);
        $this->assertSame('Di Ajukan', DB::table('overtimes')->where('id', 1)->value('status'));
    }

    public function test_admin_deadline_closes_at_exact_minute_and_reopens_on_1(): void
    {
        $get = fn () => $this->controller->index($this->input(), 'lembur')->getData(true);
        DB::table('rekap_due_date_settings')->insert(['due_date' => '2000-01-23 14:35:00']);
        $this->travelTo(now()->day(23)->setTime(14, 34, 59));
        $this->assertFalse($get()['locked']);
        $this->assertSame(1, $get()['refresh_after_seconds']);
        $bulk = $get()['bulk'];
        $this->travelTo(now()->setTime(14, 35, 0));
        $this->assertTrue($get()['locked']);
        $this->assertNull($get()['bulk']);
        $this->travelTo(now()->addMonth()->startOfMonth());
        $this->assertFalse($get()['locked']);
        $this->assertSame('2027-01', $get()['bulk']['month']);
        $this->assertSame(0, $get()['bulk']['count']);
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('bulan berjalan');
        $this->controller->submitAll($this->input($bulk), 'lembur');
    }
}
