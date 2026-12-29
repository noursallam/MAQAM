<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\CategoryPrize;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\PointsTransaction;
use App\Models\QrCode;
use App\Models\QrScan;
use App\Models\User;
use App\Services\ScanRepairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScanRepairTest extends TestCase
{
    use RefreshDatabase;

    private function scanWithoutPoints(): QrScan
    {
        $customer = Customer::create([
            'user_id' => User::factory()->create(['full_name' => 'سامي'])->id,
            'points_balance' => 10, 'total_points_earned' => 10, 'total_points_spent' => 0,
        ]);
        $merchant = Merchant::create([
            'user_id' => User::factory()->create()->id, 'business_name' => 'معرض الأمل',
            'merchant_code' => 'M-REPAIR', 'is_approved' => true,
        ]);
        $category = CategoryPrize::create([
            'name_en' => 'Prize', 'name_ar' => 'جائزة', 'category_type' => 'gift',
            'points_value' => 25, 'merchant_points_value' => 7, 'background_color' => '#22C55E', 'is_active' => true,
        ]);
        $code = QrCode::create([
            'serial_code' => '9999000011112222', 'category_id' => $category->id, 'points_awarded' => 25,
            'status' => 'used', 'generated_at' => now(), 'batch_id' => 'TEST',
        ]);

        return QrScan::create([
            'qr_code_id' => $code->id, 'customer_id' => $customer->id, 'merchant_id' => $merchant->id,
            'points_awarded_customer' => 0, 'points_awarded_merchant' => 0,
            'scan_location_lat' => '30.0444', 'scan_location_lng' => '31.2357',
            'scanned_at' => now(), 'is_offline' => false, 'sync_status' => 'synced', 'device_id' => 'test',
        ]);
    }

    public function test_the_preview_changes_nothing_and_the_repair_credits_once(): void
    {
        $scan = $this->scanWithoutPoints();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Admin::create(['user_id' => $admin->id, 'role' => 'super_admin']);

        $this->actingAs($admin)->get(route('admin.scans.repair'))
            ->assertOk()->assertSee('سامي')->assertSee('+25')->assertSee('+7');
        $this->assertSame(10, (int) $scan->customer->fresh()->points_balance);
        $this->assertSame(0, PointsTransaction::count());

        $this->actingAs($admin)->post(route('admin.scans.repair.run'), ['scan_ids' => (string) $scan->id])
            ->assertRedirect(route('admin.scans.index'));

        $this->assertSame(35, (int) $scan->customer->fresh()->points_balance);
        $this->assertSame(25, (int) $scan->fresh()->points_awarded_customer);
        $this->assertSame(7, (int) $scan->fresh()->points_awarded_merchant);
        $this->assertSame(1, PointsTransaction::count());

        $service = app(ScanRepairService::class);
        $this->assertCount(0, $service->pending());
        $this->assertSame(0, $service->repair([$scan->id])['scans']);
        $this->assertSame(35, (int) $scan->customer->fresh()->points_balance);
    }
}
