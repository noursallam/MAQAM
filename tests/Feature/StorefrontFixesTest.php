<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Rank;
use App\Models\User;
use App\Services\Store\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StorefrontFixesTest extends TestCase
{
    use RefreshDatabase;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Rank::create([
            'name_en' => 'Silver', 'name_ar' => 'فضي', 'min_points' => 0, 'max_points' => 999,
            'customer_points_per_scan' => 10, 'merchant_points_per_scan' => 5,
            'wheel_win_probability' => 0, 'wheel_cost_points' => 50, 'is_active' => true,
        ]);
        $category = Category::create(['name_en' => 'Switches', 'name_ar' => 'مفاتيح', 'slug' => 'switches', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $category->id, 'name_en' => 'Switch', 'name_ar' => 'مفتاح', 'sku' => 'SW-1',
            'price' => 100, 'stock_quantity' => 5, 'is_active' => true,
        ]);
    }

    private function customer(array $attributes = []): User
    {
        $user = User::create($attributes + [
            'full_name' => 'أحمد', 'phone_number' => '01012345678', 'email' => 'ahmed@example.com',
            'password' => Hash::make('secret-pass'), 'role' => 'customer', 'is_active' => true,
        ]);
        Customer::create(['user_id' => $user->id, 'points_balance' => 100000, 'total_points_earned' => 0, 'total_points_spent' => 0]);

        return $user;
    }

    private function shipping(array $overrides = []): array
    {
        return $overrides + [
            'full_name' => 'أحمد', 'phone' => '01012345678', 'governorate' => 'القاهرة',
            'city' => 'مدينة نصر', 'address' => 'شارع 1', 'payment_method' => 'cod',
        ];
    }

    public function test_the_guest_cart_survives_signing_in(): void
    {
        $user = $this->customer();
        $cart = app(CartService::class);

        $this->app['session']->start();
        $guestSessionId = $this->app['session']->getId();
        $cart->addItem($this->product->id, 2);

        // What signing in does: a new session id, then the cart hand-over
        $this->app['auth']->login($user);
        $this->assertNotSame($guestSessionId, $this->app['session']->getId());
        $cart->transferGuestCartToUser($user->id, $guestSessionId);

        $this->assertSame(2, (int) Cart::where('user_id', $user->id)->first()->items()->sum('quantity'));
    }

    public function test_a_frozen_account_cannot_sign_in_and_an_open_session_is_ended(): void
    {
        $user = $this->customer(['is_active' => false]);

        $this->post(route('store.login.submit'), ['phone' => '01012345678', 'password' => 'secret-pass'])
            ->assertSessionHasErrors('phone');
        $this->assertGuest();

        $this->actingAs($user)->get(route('store.profile'))->assertRedirect(route('store.login'));
        $this->assertGuest();
    }

    public function test_a_coupon_stops_applying_when_the_cart_falls_below_its_minimum(): void
    {
        Coupon::create([
            'code' => 'BIG100', 'name' => 'Big', 'type' => 'fixed', 'value' => 100, 'scope' => 'all',
            'min_order_amount' => 300, 'valid_from' => now()->subDay(), 'valid_to' => now()->addDay(), 'is_active' => true, 'is_public' => true, 'used_count' => 0,
        ]);
        $cart = app(CartService::class);

        $item = $cart->addItem($this->product->id, 3);
        $cart->applyCoupon('BIG100');
        $this->assertSame(100.0, $cart->getSummary()['discount']);

        $cart->updateQuantity($item->id, 1);

        $summary = $cart->getSummary();
        $this->assertSame(0.0, $summary['discount']);
        $this->assertNull($summary['coupon']);
    }

    public function test_two_options_of_one_product_cannot_take_more_than_its_stock(): void
    {
        $small = $this->product->options()->create(['name' => 'Size', 'value' => 'S', 'price' => 100, 'sort_order' => 1]);
        $large = $this->product->options()->create(['name' => 'Size', 'value' => 'L', 'price' => 120, 'sort_order' => 2]);
        $cart = app(CartService::class);

        $cart->addItem($this->product->id, 4, optionId: $small->id);
        $second = $cart->addItem($this->product->id, 4, optionId: $large->id);

        $this->assertSame(1, $second->quantity, 'only one unit of stock is left for the second option');
        $this->assertSame(5, (int) $cart->getCart()->items()->sum('quantity'));
    }

    public function test_colours_of_one_product_stay_separate_lines(): void
    {
        $this->product->colors()->create(['name' => 'Red', 'hex' => '#ff0000']);
        $this->product->colors()->create(['name' => 'Blue', 'hex' => '#0000ff']);
        $cart = app(CartService::class);

        $cart->addItem($this->product->id, 1, color: 'Red');
        $cart->addItem($this->product->id, 1, color: 'Blue');

        $this->assertCount(2, $cart->getCart()->items);
    }

    public function test_only_the_buyer_sees_the_order_confirmation(): void
    {
        $buyer = $this->customer();
        $this->actingAs($buyer)->post(route('store.cart.add'), ['product_id' => $this->product->id]);
        $this->actingAs($buyer)->post(route('store.checkout.process'), $this->shipping())->assertSessionHasNoErrors();
        $order = Order::latest('id')->firstOrFail();

        $this->actingAs($buyer)->get(route('store.order.confirmation', $order->order_number))->assertOk();

        $stranger = $this->customer(['phone_number' => '01198765432', 'email' => 'other@example.com']);
        $this->flushSession();
        $this->actingAs($stranger)->get(route('store.order.confirmation', $order->order_number))->assertNotFound();
    }

    public function test_staff_cannot_pay_with_a_customers_points(): void
    {
        $this->customer();
        $staff = User::create([
            'full_name' => 'Staff', 'phone_number' => 'admin-1', 'email' => 'staff@example.com',
            'password' => Hash::make('x'), 'role' => 'admin', 'is_active' => true,
        ]);
        Admin::create(['user_id' => $staff->id, 'role' => 'super_admin']);

        $this->actingAs($staff)->post(route('store.cart.add'), ['product_id' => $this->product->id]);
        $this->actingAs($staff)->post(route('store.checkout.process'), $this->shipping(['payment_method' => 'wallet']))
            ->assertSessionHasErrors('phone');

        $this->assertSame(0, Order::count());
        $this->assertSame(100000, (int) Customer::first()->points_balance);
    }

    public function test_abandoned_card_orders_are_released_after_two_hours(): void
    {
        $buyer = $this->customer();
        $this->actingAs($buyer)->post(route('store.cart.add'), ['product_id' => $this->product->id, 'quantity' => 2]);
        $this->actingAs($buyer)->post(route('store.checkout.process'), $this->shipping());
        $order = Order::latest('id')->firstOrFail();
        $order->forceFill(['payment_method' => 'kashier', 'payment_status' => 'pending'])->save();
        $this->assertSame(3, $this->product->fresh()->stock_quantity);

        $this->artisan('orders:release-unpaid')->assertExitCode(0);
        $this->assertNotSame('cancelled', $order->fresh()->status, 'a fresh order is still within its payment window');

        $this->travel(3)->hours();
        $this->artisan('orders:release-unpaid')->assertExitCode(0);

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(5, $this->product->fresh()->stock_quantity);
    }

    public function test_profile_save_keeps_the_saved_address_when_left_blank(): void
    {
        $user = $this->customer();
        $this->actingAs($user)->put(route('store.profile.update'), ['full_name' => 'أحمد', 'city' => 'المعادي', 'address' => 'شارع 9']);
        $this->actingAs($user)->put(route('store.profile.update'), ['full_name' => 'أحمد', 'city' => 'الدقي', 'address' => '']);

        $address = \App\Models\ShippingAddress::where('user_id', $user->id)->where('is_default', true)->firstOrFail();
        $this->assertSame('الدقي', $address->city);
        $this->assertSame('شارع 9', $address->address_line1);
    }

    private function coupon(array $attributes): Coupon
    {
        return Coupon::create($attributes + [
            'name' => 'Coupon', 'type' => 'percentage', 'value' => 50, 'scope' => 'all',
            'assignment' => Coupon::ASSIGNMENT_PUBLIC_CODE, 'valid_from' => now()->subDay(),
            'valid_to' => now()->addDay(), 'is_active' => true, 'is_public' => true, 'used_count' => 0,
        ]);
    }

    public function test_a_product_coupon_discounts_only_that_product(): void
    {
        $other = Product::create([
            'category_id' => $this->product->category_id, 'name_en' => 'Cable', 'name_ar' => 'كابل', 'sku' => 'CB-1',
            'price' => 200, 'stock_quantity' => 5, 'is_active' => true,
        ]);
        $this->coupon(['code' => 'HALFSWITCH', 'scope' => 'product', 'product_id' => $this->product->id]);
        $cart = app(CartService::class);
        $cart->addItem($this->product->id, 1);
        $cart->addItem($other->id, 1);

        $cart->applyCoupon('HALFSWITCH');

        $this->assertSame(50.0, $cart->getSummary()['discount'], 'half of the 100 switch, not of the 300 cart');
    }

    public function test_a_personal_grant_cannot_be_typed_in_by_anyone(): void
    {
        $this->coupon(['code' => 'VIPONLY', 'assignment' => Coupon::ASSIGNMENT_PERSONAL_GRANT, 'is_public' => false]);
        $cart = app(CartService::class);
        $cart->addItem($this->product->id, 1);

        $this->expectExceptionMessage(__('store.cart.invalid_coupon'));
        $cart->applyCoupon('VIPONLY');
    }

    public function test_the_per_customer_limit_counts_earlier_orders(): void
    {
        $buyer = $this->customer();
        $coupon = $this->coupon(['code' => 'ONCE', 'usage_limit_per_customer' => 1]);

        $this->actingAs($buyer)->post(route('store.cart.add'), ['product_id' => $this->product->id]);
        $this->actingAs($buyer)->post(route('store.cart.coupon.apply'), ['code' => 'ONCE'])->assertSessionHasNoErrors();
        $this->actingAs($buyer)->post(route('store.checkout.process'), $this->shipping())->assertSessionHasNoErrors();
        $this->assertSame($coupon->id, Order::latest('id')->first()->coupon_id);

        $this->actingAs($buyer)->post(route('store.cart.add'), ['product_id' => $this->product->id]);
        $this->actingAs($buyer)->post(route('store.cart.coupon.apply'), ['code' => 'ONCE']);

        $this->assertSame(0.0, app(CartService::class)->getSummary()['discount']);
    }
}
