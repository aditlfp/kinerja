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
use App\Services\WeekendRecapReminder;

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
        DB::statement('CREATE TABLE divisis (id INTEGER PRIMARY KEY, jabatan_id INTEGER)');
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

    private function supervisor(): void
    {
        config(['client_area' => [['utara', 'tengah']]]);
        DB::statement('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, kabupaten TEXT)');
        DB::statement('CREATE TABLE kerjasamas (id INTEGER PRIMARY KEY, client_id INTEGER)');
        DB::statement("INSERT INTO clients VALUES (1,'A','utara'),(2,'B','tengah'),(3,'C','selatan'),(4,'D','utara')");
        DB::statement('INSERT INTO kerjasamas VALUES (1,1),(2,2),(3,3),(4,4)');
        DB::statement("INSERT INTO jabatans VALUES (20,'SPV-W','CS'),(35,'SPV-W','SCR')");
        DB::statement("ALTER TABLE jabatans ADD COLUMN name_jabatan TEXT");
        DB::statement("INSERT INTO users VALUES (4,'SPV-W',20,26,1,1,1,NULL),(5,'Outside',10,9,3,1,1,NULL),(6,'Admin',10,9,2,2,1,NULL)");
        DB::table('users')->where('id',1)->update(['jabatan_id'=>11]);
        $this->leader = User::findOrFail(4);
    }

    public function test_marketing_review_excludes_own_client_drafts_and_cleaning_service(): void
    {
        $this->supervisor();
        DB::table('users')->where('id', 4)->update(['jabatan_id' => 4]);
        $this->leader = User::findOrFail(4);
        DB::table('users')->where('id', 2)->update(['jabatan_id' => 8]);
        DB::table('overtimes')->where('id', 22)->update(['status' => 'Di Ajukan']);
        foreach ([[31, 2, 'pending'], [32, 5, 'Di Ajukan'], [33, 1, 'Di Ajukan']] as [$id, $user, $status]) {
            DB::table('overtimes')->insert(['id' => $id, 'user_id' => $user, 'status' => $status]);
        }
        $options = $this->controller->overview($this->input())->getData(true);
        $this->assertTrue($options['review']);
        $this->assertSame([2, 3, 4], array_column($options['clients'], 'id'));
        $request = $this->input(['client_id' => 2, 'status' => 'Di Setujui']);
        $rows = $this->controller->index($this->input(['client_id' => 2]), 'lembur')->getData(true);
        $this->assertSame([22], array_column($rows['items'], 'id'));
        $this->assertSame([], $this->controller->index($this->input(['client_id' => 3]), 'lembur')->getData(true)['items']);
        $this->controller->decision($request, 'lembur', 22);
        $this->assertSame('Di Setujui', DB::table('overtimes')->where('id', 22)->value('status'));
        foreach ([22, 31, 32, 33] as $id) {
            try {
                $this->controller->decision($request, 'lembur', $id);
                $this->fail('Unexpected decision');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(409, $e->getStatusCode());
            }
        }
    }

    public function test_spvw_token_can_create_and_edit_only_for_selected_client(): void
    {
        $this->supervisor();
        (require database_path('migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();
        foreach (['created_at', 'desc', 'type_overtime', 'created_by_user_id'] as $column) {
            DB::statement("ALTER TABLE overtimes ADD COLUMN $column TEXT");
        }
        $this->withToken($this->leader->createToken('test', ['employee'])->plainTextToken);
        $path = '/api/mobile/v1/leader-cs/recap';
        $this->getJson($path)->assertOk()->assertJsonCount(2, 'clients');
        $this->getJson($path.'?client_id=3')->assertForbidden();
        $this->getJson($path.'/lembur')->assertUnprocessable();
        $draft = ['client_id' => 2, 'user_id' => 2, 'date_overtime' => '2026-12-20',
            'desc' => 'Tes', 'type_overtime' => 'shift'];
        $this->postJson($path.'/lembur', ['user_id' => 4] + $draft)->assertForbidden();
        $id = $this->postJson($path.'/lembur', $draft)->assertCreated()->json('item.id');
        $row = $path.'/lembur/'.$id;
        $this->postJson($row, ['client_id' => 1] + $draft)->assertNotFound();
        $this->postJson($row, ['desc' => 'Revisi'] + $draft)->assertOk()->assertJsonPath('item.desc', 'Revisi');
        $this->postJson($row.'/submit', ['client_id' => 1])->assertNotFound();
        $this->deleteJson($row, ['client_id' => 2])->assertOk();
        $this->assertDatabaseMissing('overtimes', ['id' => $id]);
    }

    public function test_spvw_clients_and_bulk_are_scoped_by_region_position_and_selected_client(): void
    {
        $this->supervisor();
        $overview = $this->controller->overview($this->input())->getData(true);
        $this->assertSame([1, 2], array_column($overview['clients'], 'id'));
        $this->assertArrayNotHasKey('employees', $overview);
        $own = $this->controller->overview($this->input(['client_id'=>1]))->getData(true);
        $this->assertSame([4], array_column($own['employees'], 'id'));
        $selected = $this->controller->overview($this->input(['client_id'=>2]))->getData(true);
        $this->assertSame([2], array_column($selected['employees'], 'id'));
        $this->assertEqualsCanonicalizing([10,20], array_column($selected['positions'], 'id'));
        $bulk = $this->controller->index($this->input(['client_id'=>2]), 'lembur')->getData(true)['bulk'];
        $this->assertSame(1, $bulk['count']);
        $this->controller->submitAll($this->input(['client_id'=>2] + $bulk), 'lembur');
        $this->assertSame('Di Ajukan', DB::table('overtimes')->where('id',22)->value('status'));
        Notification::assertNothingSent();
    }

    public function test_spvw_cannot_use_outside_client_or_edit_another_clients_record(): void
    {
        $this->supervisor();
        foreach ([3,4] as $id) {
            try {
                $this->controller->overview($this->input(['client_id'=>$id]));
                $this->fail('Mitra di luar cakupan');
            } catch (HttpException $error) {
                $this->assertSame(403, $error->getStatusCode());
            }
        }
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->controller->delete($this->input(['client_id'=>1]), 'lembur', 22);
    }

    public function test_spvw_history_requires_a_selected_client(): void
    {
        $this->supervisor();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->controller->index($this->input(), 'lembur');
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

    public function test_recap_modal_keeps_the_time_with_wib_and_omits_an_unset_deadline(): void
    {
        $notice = WeekendRecapReminder::forUser($this->leader);
        $this->view('dashboard.partials.recap-reminder-modal', ['recapReminder' => $notice])
            ->assertSee('Rekap Desember 2026')->assertDontSee('Batas pengajuan');
        $notice['deadline'] = '21 Desember 2026, 12:00';
        $this->view('dashboard.partials.recap-reminder-modal', ['recapReminder' => $notice])
            ->assertSee('12:00&nbsp;WIB', false)->assertSee(route('index.rekap.data.leader'));
    }

    public function test_weekend_reminder_uses_jakarta_days_and_admin_deadline(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-18 16:59:59 UTC'));
        $this->assertNull(WeekendRecapReminder::forUser($this->leader));
        $this->travelTo(\Carbon\Carbon::parse('2026-12-18 17:00:00 UTC'));
        $notice = WeekendRecapReminder::forUser($this->leader);
        $this->assertSame('2026-12-19', $notice['date']);
        $this->assertNull($notice['deadline']);
        $this->assertNull(WeekendRecapReminder::forUser(User::find(3)));
        $this->view('dashboard.partials.recap-reminder-modal', ['recapReminder' => $notice])
            ->assertSee('Buka Data Rekap')->assertSee(route('index.rekap.data.leader'));
        DB::table('rekap_due_date_settings')->insert(['due_date' => '2026-11-20 09:00:00']);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-20 08:59:59 Asia/Jakarta'));
        $this->assertSame('20 Desember 2026, 09:00', WeekendRecapReminder::forUser($this->leader)['deadline']);
        $this->travel(1)->seconds();
        $this->assertNull(WeekendRecapReminder::forUser($this->leader));
        $this->travelTo(\Carbon\Carbon::parse('2027-01-02 08:00:00 Asia/Jakarta'));
        $this->assertNotNull(WeekendRecapReminder::forUser($this->leader));
        $this->travelTo(\Carbon\Carbon::parse('2027-01-04 08:00:00 Asia/Jakarta'));
        $this->assertNull(WeekendRecapReminder::forUser($this->leader));
    }

    public function test_danru_reminder_opens_only_security_recap_and_notifies_marketing(): void
    {
        DB::statement("INSERT INTO jabatans VALUES (12,'CO-SCR','SCR'),(4,'MARKETING','MKT')");
        DB::statement("INSERT INTO users VALUES (8,'Danru',12,10,1,1,1,NULL),(9,'Marketing',4,11,1,1,1,NULL)");
        DB::statement("INSERT INTO overtimes VALUES (25,8,'pending','2026-12-20',NULL)");
        $this->leader = User::find(8);
        $this->assertSame('2026-12-20', WeekendRecapReminder::forUser($this->leader)['date']);
        $this->assertNull(WeekendRecapReminder::forUser(User::find(9)));
        $rows = $this->controller->index($this->input(), 'lembur')->getData(true);
        $this->assertSame([25], array_column($rows['items'], 'id'));
        $this->controller->submit($this->input(), 'lembur', 25);
        Notification::assertSentToTimes(User::find(9), OvertimeSubmitted::class, 1);
        Notification::assertNotSentTo(User::find(3), OvertimeSubmitted::class);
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
