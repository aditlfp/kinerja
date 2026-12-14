<?php

namespace Tests\Feature;

use App\Models\CheckPointItem;
use App\Models\User;
use App\Services\MobileRejectedNotices;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MobileRejectedNoticesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('mysql');
        Schema::create('users', fn (Blueprint $table) => $table->id());
        Schema::create('check_points', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });
        Schema::create('check_point_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('check_point_id');
            $table->string('approve_status');
            $table->text('note')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_09_000001_create_mobile_rejected_notice_opens_table.php'))->up();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_notice_expires_24_hours_after_first_open_and_new_revision_resets_it(): void
    {
        Carbon::setTestNow('2026-12-09 10:00:00');
        DB::table('users')->insert([['id' => 7], ['id' => 8]]);
        $checkpointId = DB::table('check_points')->insertGetId(['user_id' => 7]);
        $itemId = DB::table('check_point_items')->insertGetId([
            'check_point_id' => $checkpointId,
            'approve_status' => 'denied',
            'note' => 'Foto kurang jelas',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = new User;
        $user->setRawAttributes(['id' => 7]);
        $other = new User;
        $other->setRawAttributes(['id' => 8]);
        $service = new MobileRejectedNotices;
        $item = CheckPointItem::findOrFail($itemId);
        $row = (object) [
            'id' => $checkpointId,
            'item_id' => $itemId,
            'revision' => MobileRejectedNotices::revision($item),
            'date' => '2026-12-09',
            'reason' => $item->note,
        ];
        $rows = collect([$row]);

        $this->assertNull($service->visible($rows, 7)->first()['expires_at']);
        try {
            $service->open($other, $itemId);
            $this->fail('Other employee must not open this notice.');
        } catch (ModelNotFoundException) {
            // Ownership is enforced by the item query.
        }
        $this->assertSame('2026-12-10 10:00:00', $service->open($user, $itemId)->format('Y-m-d H:i:s'));
        $this->assertCount(1, $service->visible($rows, 7));

        Carbon::setTestNow('2026-12-10 09:59:59');
        $this->assertCount(1, $service->visible($rows, 7));
        $service->open($user, $itemId);
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->assertCount(0, $service->visible($rows, 7));

        DB::table('check_point_items')->where('id', $itemId)->update([
            'note' => 'Foto harus diulang',
            'updated_at' => now(),
        ]);
        $newItem = CheckPointItem::findOrFail($itemId);
        $row->revision = MobileRejectedNotices::revision($newItem);
        $row->reason = $newItem->note;
        $this->assertNull($service->visible($rows, 7)->first()['expires_at']);
        $this->assertSame('2026-12-11 10:00:00', $service->open($user, $itemId)->format('Y-m-d H:i:s'));
    }
}
