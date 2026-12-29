<?php

namespace Tests\Feature;

use App\Http\Controllers\CheckPointController;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkOrderWindowTest extends TestCase
{
    private const DAY = '2024-01-15';
    private const MOBILE = '/api/mobile/v1/performance/tasks';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->travelTo(now()->parse('2026-12-20 12:00')); // Sunday, reporting closed.
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('mysql');
        foreach ([
            'users' => 'deleted_at, devisi_id',
            'work_orders' => 'user_id, tanggal, deskripsi, created_by, has_complete integer default 0',
            'work_order_images' => 'work_order_id, sort_order, path',
            'check_point_report_settings' => 'last_day',
            'check_points' => 'user_id, divisi_id, work_order_id, type_check',
            'check_point_participants' => 'check_point_id, user_id',
            'check_point_items' => 'check_point_id, pekerjaan_cp_id, input_manual, deskripsi, tanggal, latitude, longtitude, execution_time, execution_place, approve_status, note, urutan',
            'check_point_images' => 'check_point_item_id, path, urutan',
        ] as $table => $columns) {
            DB::statement("create table $table (id integer primary key, $columns, created_at, updated_at)");
        }
        DB::table('users')->insert(['id' => 1, 'devisi_id' => 3]);
        $this->actingAs(User::findOrFail(1)->setRelation('divisi', null)->setRelation('jabatan', null));
        WorkOrder::create(['user_id' => 1, 'tanggal' => self::DAY, 'deskripsi' => 'Periksa mesin']);
    }

    private function payload(): array
    {
        return ['user_id' => 1, 'divisi_id' => 3, 'work_order_id' => 1,
            'tanggal' => [1 => self::DAY], 'pekerjaan_id' => [1 => 'manual'], 'deskripsi' => [1 => 'Selesai']];
    }

    public function test_old_order_opens_only_its_own_row_and_regular_form_stays_locked(): void
    {
        $controller = app(CheckPointController::class);
        $this->get(route('checkpoint-user.create'))->assertRedirect(route('checkpoint-user.index'));
        $form = $controller->create(Request::create('/', 'GET', ['work_order' => 1]));
        $this->assertTrue($form['orderOnly']);
        $this->assertSame(self::DAY, $form['selectedDate']);
        $row = view('check.partials.job-row', $form->getData() + ['index' => 0])->render();
        $this->assertStringContainsString('Periksa mesin', $row);
        $this->assertStringContainsString('photo-camera', $row);
        $this->assertStringNotContainsString('job-dropdown', $row);
        $this->assertStringNotContainsString('remove-job', $row);
    }

    public function test_open_week_allows_regular_work_today_but_only_orders_in_previous_weeks(): void
    {
        $this->travelTo(now()->parse('2026-12-21 12:00'));
        $url = route('checkpoint-user.store');
        $regular = $this->payload();
        unset($regular['work_order_id']);
        $regular['input_manual'] = [1 => 'Reguler'];
        $this->post($url, $regular)->assertRedirect(route('checkpoint-user.index'));
        $this->assertDatabaseCount('check_points', 0);
        $regular['tanggal'] = [1 => today()->toDateString()];
        $this->post($url, $regular)->assertRedirect(route('checkpoint-user.index'));
        $this->assertDatabaseHas('check_point_items', ['input_manual' => 'Reguler']);
        $this->post($url, $this->payload())->assertRedirect(route('checkpoint-user.index'));
        $this->assertDatabaseCount('check_points', 2);
        $this->assertTrue(WorkOrder::first()->has_complete);
    }

    public function test_only_the_original_order_can_be_completed_once_when_closed(): void
    {
        Storage::fake('public');
        $url = route('checkpoint-user.store');
        $data = $this->payload();
        $this->postJson($url, array_diff_key($data, ['work_order_id' => true]))->assertForbidden();
        $this->postJson($url, $data + ['work_mode' => 'shared'])->assertUnprocessable();
        $this->postJson($url, array_replace($data, ['tanggal' => ['2024-01-16']]))->assertUnprocessable();
        $this->postJson($url, $data + ['input_manual' => [2 => 'Extra']])->assertUnprocessable();
        $this->assertDatabaseCount('check_points', 0);
        $photo = UploadedFile::fake()->create('bukti.jpg', 12, 'image/jpeg');
        $this->post($url, $data + [
            'img' => [1 => [$photo]], 'execution_time' => [1 => '01:00'], 'execution_place' => [1 => 'Manual'],
        ])->assertRedirect(route('checkpoint-user.index'));
        $this->assertDatabaseHas('check_point_items', [
            'execution_time' => now('Asia/Jakarta')->format('H:i:s'), 'execution_place' => null,
        ]);
        $this->assertDatabaseCount('check_point_images', 1);
        Storage::disk('public')->assertExists('images/'.DB::table('check_point_images')->value('path'));
        $this->assertDatabaseHas('check_point_items', ['input_manual' => 'Periksa mesin', 'tanggal' => self::DAY.' 00:00:00']);
        $this->assertTrue(WorkOrder::first()->has_complete);
        $this->postJson($url, $data)->assertUnprocessable();
        $this->assertDatabaseCount('check_points', 1);
    }

    public function test_pending_list_includes_older_orders_even_if_the_same_date_has_evidence(): void
    {
        WorkOrder::create(['user_id' => 1, 'tanggal' => self::DAY, 'deskripsi' => 'Kedua']);
        WorkOrder::create(['user_id' => 1, 'tanggal' => '2026-12-21', 'deskripsi' => 'Besok']);
        WorkOrder::create(['user_id' => 2, 'tanggal' => self::DAY, 'deskripsi' => 'Lain']);
        $controller = app(CheckPointController::class);
        $this->assertSame([1, 2], $controller->index(Request::create('/'))['pendingOrders']->modelKeys());
        $this->post(route('checkpoint-user.store'), $this->payload())->assertRedirect(route('checkpoint-user.index'));
        $view = $controller->index(Request::create('/', 'GET', ['month' => '2024-01']));
        $this->assertSame([2], $view['pendingOrders']->modelKeys());
        $this->assertTrue($view['calendar'][14]['hasData']);
    }

    public function test_other_users_and_future_orders_are_rejected(): void
    {
        $url = route('checkpoint-user.store');
        $order = WorkOrder::first();
        $order->update(['user_id' => 2]);
        $this->postJson($url, $this->payload())->assertNotFound();
        $order->update(['user_id' => 1, 'tanggal' => '2026-12-21']);
        $this->postJson($url, array_replace($this->payload(), ['tanggal' => ['2026-12-21']]))->assertUnprocessable();
        $this->assertDatabaseCount('check_points', 0);
    }

    public function test_mobile_keeps_regular_input_closed_and_records_the_order_date(): void
    {
        $data = ['date' => self::DAY, 'name' => 'Other'];
        $this->postJson(self::MOBILE, $data)->assertForbidden();
        $data['order_id'] = 1;
        $this->postJson(self::MOBILE, $data + ['people' => [2]])->assertUnprocessable();
        $this->postJson(self::MOBILE, $data + [
            'execution_time' => '01:00', 'execution_place' => 'Manual',
            'latitude' => -7.862, 'longitude' => 111.45,
        ])->assertCreated();
        $this->assertDatabaseHas('check_point_items', [
            'execution_time' => now('Asia/Jakarta')->format('H:i:s'),
            'execution_place' => '-7.862000, 111.450000',
        ]);
        $this->assertDatabaseHas('check_point_items', ['input_manual' => 'Periksa mesin', 'tanggal' => self::DAY.' 00:00:00']);
        $this->postJson(self::MOBILE, $data)->assertStatus(409);
    }
}
