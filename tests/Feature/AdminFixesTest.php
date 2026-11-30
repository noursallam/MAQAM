<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\MerchantChangeRequest;
use App\Models\Order;
use App\Models\PointsTransaction;
use App\Models\Product;
use App\Models\Rank;
use App\Models\User;
use App\Services\Store\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminFixesTest extends TestCase
{
    use RefreshDatabase;

    protected Product $product;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $rank = Rank::create([
            'name_en' => 'Silver', 'name_ar' => 'فضي', 'min_points' => 0, 'max_points' => 999,
            'customer_points_per_scan' => 10, 'merchant_points_per_scan' => 5,
            'wheel_win_probability' => 0, 'wheel_cost_points' => 50, 'is_active' => true,
        ]);
        $category = Category::create(['name_en' => 'Switches', 'name_ar' => 'مفاتيح', 'slug' => 'switches', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $category->id, 'name_en' => 'Switch', 'name_ar' => 'مفتاح', 'sku' => 'SW-1',
            'price' => 100, 'stock_quantity' => 10, 'is_active' => true,
        ]);
        $user = User::create([
            'full_name' => 'أحمد', 'phone_number' => '01012345678', 'email' => 'c@example.com',
            'password' => Hash::make('x'), 'role' => 'customer', 'is_active' => true,
        ]);
        $this->customer = Customer::create(['user_id' => $user->id, 'rank_id' => $rank->id, 'points_balance' => 100000, 'total_points_earned' => 100000, 'total_points_spent' => 0]);
    }

    private function admin(string $role = 'super_admin'): User
    {
        $user = User::create([
            'full_name' => "Admin {$role}", 'phone_number' => "admin-{$role}", 'email' => "{$role}@example.com",
            'password' => Hash::make('x'), 'role' => 'admin', 'is_active' => true,
        ]);
        Admin::create(['user_id' => $user->id, 'role' => $role]);

        return $user;
    }

    private function walletOrder(int $quantity = 2): Order
    {
        $this->actingAs($this->customer->user)->post(route('store.cart.add'), ['product_id' => $this->product->id, 'quantity' => $quantity]);
        $this->actingAs($this->customer->user)->post(route('store.checkout.process'), [
            'full_name' => 'أحمد', 'phone' => '01012345678', 'governorate' => 'القاهرة',
            'city' => 'مدينة نصر', 'address' => 'شارع 1', 'payment_method' => 'wallet',
        ])->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    public function test_cancelling_from_the_dashboard_returns_stock_and_points(): void
    {
        $order = $this->walletOrder();
        $balanceAfterPaying = $this->customer->fresh()->points_balance;
        $this->assertSame(8, $this->product->fresh()->stock_quantity);

        $this->actingAs($this->admin())->patch(route('admin.orders.status', $order), ['status' => 'cancelled', 'cancellation_reason' => 'طلب العميل'])
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('refunded', $order->payment_status);
        $this->assertSame(10, $this->product->fresh()->stock_quantity);
        $this->assertGreaterThan($balanceAfterPaying, $this->customer->fresh()->points_balance);
        $this->assertTrue(PointsTransaction::where('customer_id', $this->customer->id)->where('type', 'refund')->exists());
    }

    public function test_refunding_a_delivered_order_marks_it_refunded_and_gives_back_points(): void
    {
        $order = $this->walletOrder(1);
        $order->update(['status' => 'delivered']);

        $this->actingAs($this->admin())->patch(route('admin.orders.status', $order), ['status' => 'refunded']);

        $order->refresh();
        $this->assertSame('refunded', $order->status);
        $this->assertSame('refunded', $order->payment_status);
        $this->assertSame(100000, (int) $this->customer->fresh()->points_balance);
    }

    public function test_deletes_that_would_erase_order_history_are_refused(): void
    {
        $this->walletOrder(1);
        $admin = $this->admin();

        $this->actingAs($admin)->delete(route('admin.products.destroy', $this->product))->assertSessionHas('error');
        $this->actingAs($admin)->delete(route('admin.categories.destroy', $this->product->category_id))->assertSessionHas('error');
        $this->actingAs($admin)->delete(route('admin.customers.destroy', $this->customer))->assertSessionHas('error');

        $this->assertDatabaseHas('products', ['id' => $this->product->id]);
        $this->assertDatabaseHas('users', ['id' => $this->customer->user_id]);
        $this->assertSame(1, \App\Models\OrderItem::count());
    }

    public function test_an_unused_product_can_still_be_deleted(): void
    {
        $spare = Product::create([
            'category_id' => $this->product->category_id, 'name_en' => 'Spare', 'name_ar' => 'احتياطي', 'sku' => 'SP-1',
            'price' => 10, 'stock_quantity' => 1, 'is_active' => true,
        ]);

        $this->actingAs($this->admin())->delete(route('admin.products.destroy', $spare))->assertSessionHas('success');
        $this->assertDatabaseMissing('products', ['id' => $spare->id]);
    }

    public function test_merchant_change_requests_need_the_merchants_module(): void
    {
        $this->actingAs($this->admin('finance'))->get(route('admin.merchant-change-requests.index'))->assertForbidden();
        $this->actingAs($this->admin('support'))->get(route('admin.merchant-change-requests.index'))->assertOk();
    }

    public function test_global_search_hides_sections_the_role_cannot_open(): void
    {
        $response = $this->actingAs($this->admin('finance'))->get(route('admin.search', ['q' => '0101234']));

        $response->assertOk();
        $this->assertCount(0, $response->viewData('customers'), 'finance has no customers module');
    }

    public function test_editing_a_customer_does_not_overwrite_points(): void
    {
        $admin = $this->admin();
        $this->customer->update(['points_balance' => 500]);

        $this->actingAs($admin)->put(route('admin.customers.update', $this->customer), [
            'full_name' => 'أحمد علي', 'phone_number' => '01012345678', 'points_balance' => 0, 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame(500, (int) $this->customer->fresh()->points_balance);
        $this->assertSame('أحمد علي', $this->customer->user->fresh()->full_name);
    }

    public function test_points_adjustment_cannot_go_below_zero_or_be_zero(): void
    {
        $admin = $this->admin();
        $this->customer->update(['points_balance' => 100]);

        $this->actingAs($admin)->post(route('admin.customers.adjust-points', $this->customer), ['amount' => -500, 'reason' => 'x'])
            ->assertSessionHasErrors('amount');
        $this->actingAs($admin)->post(route('admin.customers.adjust-points', $this->customer), ['amount' => 0, 'reason' => 'x'])
            ->assertSessionHasErrors('amount');

        $this->actingAs($admin)->post(route('admin.customers.adjust-points', $this->customer), ['amount' => -100, 'reason' => 'x'])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, (int) $this->customer->fresh()->points_balance);
        $this->assertSame(-100, (int) PointsTransaction::latest('id')->first()->amount);
    }

    public function test_a_category_coupon_saves_its_target_and_discounts_only_that_category(): void
    {
        $other = Category::create(['name_en' => 'Cables', 'name_ar' => 'كابلات', 'slug' => 'cables', 'is_active' => true]);
        $cable = Product::create([
            'category_id' => $other->id, 'name_en' => 'Cable', 'name_ar' => 'كابل', 'sku' => 'CB-1',
            'price' => 200, 'stock_quantity' => 5, 'is_active' => true,
        ]);

        $this->actingAs($this->admin())->post(route('admin.coupons.store'), [
            'code' => 'SWITCH10', 'type' => 'percentage', 'value' => 10, 'scope' => 'category', 'category_id' => $this->product->category_id,
            'assignment' => 'public_code', 'valid_from' => now()->subDay()->toDateString(), 'valid_to' => now()->addDay()->toDateString(),
            'is_active' => 1, 'is_public' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->product->category_id, Coupon::where('code', 'SWITCH10')->value('category_id'));

        $this->actingAs($this->customer->user);
        $cart = app(CartService::class);
        $cart->addItem($this->product->id, 1);
        $cart->addItem($cable->id, 1);
        $cart->applyCoupon('SWITCH10');

        $this->assertSame(10.0, $cart->getSummary()['discount']);
    }

    public function test_a_scoped_coupon_requires_its_target_and_percentages_stop_at_100(): void
    {
        $this->actingAs($this->admin())->post(route('admin.coupons.store'), [
            'code' => 'BAD', 'type' => 'percentage', 'value' => 150, 'scope' => 'product',
            'assignment' => 'public_code', 'valid_from' => now()->toDateString(), 'valid_to' => now()->addDay()->toDateString(),
        ])->assertSessionHasErrors(['value', 'product_id']);
    }

    public function test_saving_a_product_keeps_options_that_carts_point_at(): void
    {
        $large = $this->product->options()->create(['name' => 'Size', 'value' => 'L', 'price' => 150, 'sort_order' => 1]);

        $this->actingAs($this->admin())->put(route('admin.products.update', $this->product), [
            'name_en' => 'Switch renamed', 'name_ar' => 'مفتاح', 'category_id' => $this->product->category_id,
            'price' => 100, 'stock_quantity' => 10, 'is_active' => 1,
            'options' => [['name' => 'Size', 'value' => 'L', 'price' => 160]],
        ]);

        $this->assertDatabaseHas('product_options', ['id' => $large->id, 'price' => 160]);
    }

    public function test_stock_is_not_overwritten_when_it_changed_since_the_page_loaded(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.inventory.adjust', $this->product), ['stock_quantity' => 50, 'expected_quantity' => 7])
            ->assertSessionHas('error');
        $this->assertSame(10, $this->product->fresh()->stock_quantity);

        $this->actingAs($admin)->post(route('admin.inventory.adjust', $this->product), ['stock_quantity' => 50, 'expected_quantity' => 10])
            ->assertSessionHas('success');
        $this->assertSame(50, $this->product->fresh()->stock_quantity);
    }
}
