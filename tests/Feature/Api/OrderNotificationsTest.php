<?php

namespace Tests\Feature\Api;

use App\Models\Admin;
use App\Models\AppNotification;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Rank;
use App\Models\User;
use App\Services\RankService;
use App\Services\Store\OrderNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Every order event reaches the customer in the app and on WhatsApp.
 */
class OrderNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private Rank $silver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutDefer();

        $this->silver = Rank::create([
            'name_en' => 'Silver', 'name_ar' => 'فضي', 'min_points' => 0, 'max_points' => 999,
            'customer_points_per_scan' => 10, 'merchant_points_per_scan' => 5,
            'wheel_win_probability' => 0, 'wheel_cost_points' => 50, 'is_active' => true,
        ]);
        Rank::create([
            'name_en' => 'Gold', 'name_ar' => 'ذهبي', 'min_points' => 1000, 'max_points' => null,
            'customer_points_per_scan' => 10, 'merchant_points_per_scan' => 8,
            'wheel_win_probability' => 0, 'wheel_cost_points' => 50, 'is_active' => true,
        ]);
    }

    private function customer(string $language = 'ar', int $points = 0): User
    {
        $user = User::factory()->create(['phone_number' => '01012345678', 'role' => 'customer', 'is_active' => true]);
        $user->forceFill(['preferred_language' => $language])->save();
        Customer::create([
            'user_id' => $user->id, 'rank_id' => $this->silver->id, 'points_balance' => $points,
            'total_points_earned' => $points, 'total_points_spent' => 0,
        ]);

        return $user;
    }

    private function placeOrder(User $user, string $payment = 'cod'): Order
    {
        $category = Category::firstOrCreate(['slug' => 'switches'], ['name_en' => 'Switches', 'name_ar' => 'مفاتيح', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id, 'name_en' => 'Switch', 'name_ar' => 'مفتاح',
            'price' => 100, 'stock_quantity' => 5, 'sku' => 'SKU-'.random_int(1000, 9999), 'is_active' => true,
        ]);

        Sanctum::actingAs($user);
        $this->postJson('/api/v1/store/cart/add', ['product_id' => $product->id, 'quantity' => 2])->assertOk();
        $number = $this->postJson('/api/v1/store/checkout', [
            'full_name' => 'أحمد', 'phone' => '01012345678', 'governorate' => 'القاهرة', 'city' => 'مدينة نصر',
            'address' => 'شارع الطيران', 'payment_method' => $payment,
        ])->assertCreated()->json('data.order.order_number');

        return Order::where('order_number', $number)->firstOrFail();
    }

    private function lastNotification(User $user): AppNotification
    {
        return AppNotification::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    public function test_a_cash_order_is_announced_in_the_app_and_on_whatsapp_with_its_details(): void
    {
        $user = $this->customer();
        $order = $this->placeOrder($user);

        $notification = $this->lastNotification($user);
        $this->assertSame('order_update', $notification->type);
        $this->assertStringContainsString($order->order_number, $notification->title);
        $this->assertSame('تم استلام طلبك وسنبدأ تجهيزه.', $notification->body);
        $this->assertSame($order->order_number, $notification->data['order_number']);

        $this->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.0.data.order_number', $order->order_number)
            ->assertJsonPath('meta.unread_count', 1);
    }

    public function test_messages_follow_the_customers_language(): void
    {
        $user = $this->customer('en');
        $this->placeOrder($user);

        $this->assertSame('We got your order and are preparing it.', $this->lastNotification($user)->body);
    }

    public function test_every_status_change_by_staff_reaches_the_customer(): void
    {
        $user = $this->customer();
        $order = $this->placeOrder($user);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Admin::create(['user_id' => $admin->id, 'role' => 'super_admin']);

        foreach (['processing' => 'جارٍ التجهيز', 'shipped' => 'تم الشحن', 'delivered' => 'تم التسليم'] as $status => $label) {
            $this->actingAs($admin)
                ->from('/admin/orders')
                ->patch(route('admin.orders.status', $order), ['status' => $status])
                ->assertRedirect();

            $this->assertSame($status, $order->fresh()->status);
            $this->assertSame('order_update', $this->lastNotification($user)->type);
        }

        $this->assertSame(4, AppNotification::where('user_id', $user->id)->count());

        // Saving the same status again says nothing new
        $this->actingAs($admin)->from('/admin/orders')
            ->patch(route('admin.orders.status', $order), ['status' => 'delivered']);
        $this->assertSame(4, AppNotification::where('user_id', $user->id)->count());
    }

    public function test_staff_cannot_move_an_order_back_to_an_earlier_step(): void
    {
        $user = $this->customer();
        $order = $this->placeOrder($user);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Admin::create(['user_id' => $admin->id, 'role' => 'super_admin']);

        $this->actingAs($admin)->from('/admin/orders')->patch(route('admin.orders.status', $order), ['status' => 'shipped']);
        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertDontSee(__('admin.orders.mark_processing'))
            ->assertSee(__('admin.orders.mark_delivered'));

        $this->actingAs($admin)->from('/admin/orders')
            ->patch(route('admin.orders.status', $order), ['status' => 'processing'])
            ->assertSessionHas('error');

        $this->assertSame('shipped', $order->fresh()->status);
        // Placed, then shipped; the rejected move says nothing
        $this->assertSame(2, AppNotification::where('user_id', $user->id)->count());
    }

    public function test_an_order_staff_place_on_the_website_belongs_to_the_phone_they_typed(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'phone_number' => 'admin-abc']);
        $category = Category::firstOrCreate(['slug' => 'switches'], ['name_en' => 'Switches', 'name_ar' => 'مفاتيح', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id, 'name_en' => 'Switch', 'name_ar' => 'مفتاح',
            'price' => 100, 'stock_quantity' => 5, 'sku' => 'SKU-WEB', 'is_active' => true,
        ]);

        $this->actingAs($admin)->post(route('store.cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($admin)->post(route('store.checkout.process'), [
            'full_name' => 'أحمد', 'phone' => '01098765432', 'governorate' => 'القاهرة', 'city' => 'مدينة نصر',
            'address' => 'شارع الطيران', 'payment_method' => 'cod',
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('01098765432', $order->user->phone_number);
        $this->assertSame(1, AppNotification::where('user_id', $order->user_id)->count());
    }

    public function test_cancelling_an_order_is_confirmed_to_the_customer(): void
    {
        $user = $this->customer();
        $order = $this->placeOrder($user);

        $this->postJson('/api/v1/orders/'.$order->order_number.'/cancel')->assertOk();

        $this->assertSame('تم إلغاء طلبك.', $this->lastNotification($user)->body);
    }

    public function test_an_online_order_is_announced_only_once_it_is_paid(): void
    {
        $user = $this->customer();
        $order = Order::create([
            'order_number' => 'MQ-TEST-ONLINE', 'user_id' => $user->id, 'status' => 'new',
            'payment_method' => 'kashier', 'payment_status' => 'pending',
            'subtotal' => 100, 'discount' => 0, 'shipping_cost' => 35, 'total_amount' => 135,
        ]);
        $notifier = app(OrderNotifier::class);

        $this->assertSame(0, AppNotification::where('user_id', $user->id)->count());

        $order->update(['payment_status' => 'paid', 'status' => 'processing']);
        $notifier->paymentConfirmed($order);

        $this->assertSame('تم الدفع بنجاح، وطلبك جارٍ تجهيزه.', $this->lastNotification($user)->body);

        $notifier->paymentFailed($order);
        $this->assertSame('لم يكتمل الدفع، ولم يُخصم أي مبلغ.', $this->lastNotification($user)->body);
    }

    public function test_reaching_a_new_rank_notifies_the_customer(): void
    {
        $user = $this->customer();
        $customer = $user->customer;
        $customer->forceFill(['total_points_earned' => 1200])->save();

        $rank = app(RankService::class)->promoteIfEarned($customer);

        $this->assertSame('Gold', $rank->name_en);
        $notification = $this->lastNotification($user);
        $this->assertSame('rank_upgrade', $notification->type);
        $this->assertStringContainsString('ذهبي', $notification->body);

        // Already there: no second announcement
        $this->assertNull(app(RankService::class)->promoteIfEarned($customer->fresh()));
        $this->assertSame(1, AppNotification::where('user_id', $user->id)->count());
    }
}
