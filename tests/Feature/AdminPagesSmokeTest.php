<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\Product;
use App\Models\Rank;
use App\Models\ShippingAddress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Opens every dashboard page as every admin role, in both languages: a page may be
 * forbidden to a role, but it must never crash or show a raw translation key.
 */
class AdminPagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    /** Downloads and endpoints that are not pages (whatsapp.status answers 502 on purpose when Senderbot is not set up). */
    private const SKIP = ['admin.logout', 'admin.locale', 'admin.api-docs.spec', 'admin.whatsapp.status'];

    /** @var array<string, string|int> */
    private array $bindings = [];

    protected function setUp(): void
    {
        parent::setUp();

        $rank = Rank::create([
            'name_en' => 'Silver', 'name_ar' => 'فضي', 'min_points' => 0, 'max_points' => 999,
            'customer_points_per_scan' => 10, 'merchant_points_per_scan' => 5,
            'wheel_win_probability' => 0, 'wheel_cost_points' => 50, 'is_active' => true,
        ]);
        $category = Category::create(['name_en' => 'Switches', 'name_ar' => 'مفاتيح', 'slug' => 'switches', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id, 'name_en' => 'Switch', 'name_ar' => 'مفتاح', 'sku' => 'SW-1',
            'price' => 100, 'stock_quantity' => 5, 'is_active' => true,
        ]);

        $user = User::create([
            'full_name' => 'أحمد', 'phone_number' => '01012345678', 'email' => 'c@example.com',
            'password' => Hash::make('x'), 'role' => 'customer', 'is_active' => true,
        ]);
        $customer = Customer::create(['user_id' => $user->id, 'rank_id' => $rank->id, 'points_balance' => 10, 'total_points_earned' => 10, 'total_points_spent' => 0]);

        $merchantUser = User::create([
            'full_name' => 'تاجر', 'phone_number' => '01112345678', 'email' => 'm@example.com',
            'password' => Hash::make('x'), 'role' => 'merchant', 'is_active' => true,
        ]);
        $merchant = Merchant::create(['user_id' => $merchantUser->id, 'business_name' => 'محل', 'merchant_code' => 'M-TEST', 'is_approved' => true]);

        $address = ShippingAddress::create([
            'user_id' => $user->id, 'recipient_name' => 'أحمد', 'phone' => '01012345678',
            'address_line1' => 'شارع 1', 'city' => 'مدينة نصر', 'governorate' => 'القاهرة', 'country' => 'Egypt',
        ]);
        $order = Order::create([
            'user_id' => $user->id, 'order_number' => 'MQ-TEST-1', 'status' => 'new', 'subtotal' => 100, 'tax' => 0,
            'discount' => 0, 'shipping_cost' => 35, 'total_amount' => 135, 'payment_method' => 'cod',
            'payment_status' => 'pending', 'shipping_address_id' => $address->id,
        ]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100, 'subtotal' => 100]);

        $this->bindings = [
            'customer' => $customer->id, 'merchant' => $merchant->id, 'product' => $product->id,
            'category' => $category->id, 'order' => $order->id, 'rank' => $rank->id, 'user' => $user->id,
        ];
    }

    private function admin(string $role): User
    {
        $user = User::create([
            'full_name' => "Admin {$role}", 'phone_number' => "admin-{$role}", 'email' => "{$role}@example.com",
            'password' => Hash::make('x'), 'role' => 'admin', 'is_active' => true,
        ]);
        Admin::create(['user_id' => $user->id, 'role' => $role]);

        return $user;
    }

    /**
     * Every dashboard GET page whose parameters we can fill.
     *
     * @return list<string>
     */
    private function pages(): array
    {
        $urls = [];

        foreach (Router::getRoutes() as $route) {
            /** @var Route $route */
            $name = $route->getName();

            if (! $name || ! str_starts_with($name, 'admin.') || ! in_array('GET', $route->methods(), true)
                || in_array($name, self::SKIP, true) || str_ends_with($name, '.export') || str_contains($name, 'download')) {
                continue;
            }

            $parameters = [];
            foreach ($route->parameterNames() as $parameter) {
                if (! isset($this->bindings[$parameter])) {
                    continue 2;
                }
                $parameters[$parameter] = $this->bindings[$parameter];
            }

            $urls[$name] = route($name, $parameters, false);
        }

        return $urls;
    }

    public function test_every_page_opens_for_the_super_admin_in_both_languages(): void
    {
        $admin = $this->admin('super_admin');
        $pages = $this->pages();
        $this->assertNotEmpty($pages);
        $problems = [];

        foreach (['ar', 'en'] as $locale) {
            foreach ($pages as $name => $url) {
                $response = $this->actingAs($admin)->withSession(['admin_locale' => $locale, 'locale' => $locale])->get($url);
                $status = $response->getStatusCode();

                if ($status >= 500) {
                    $problems[] = "{$locale} {$status} {$name} {$url}: ".mb_substr(strip_tags((string) $response->exception?->getMessage()), 0, 160);

                    continue;
                }

                if ($status === 200 && preg_match('/\b(admin|validation|store)\.[a-z_]+\.[a-z_.]+\b/', (string) $response->getContent(), $m)
                    && ! str_contains((string) $response->getContent(), "'{$m[0]}'")) {
                    $problems[] = "{$locale} raw key {$m[0]} on {$name}";
                }
            }
        }

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    public function test_other_roles_are_either_let_in_or_turned_away_never_crash(): void
    {
        $pages = $this->pages();
        $problems = [];

        foreach (['content_manager', 'support', 'finance', 'developer'] as $role) {
            $admin = $this->admin($role);

            foreach ($pages as $name => $url) {
                $status = $this->actingAs($admin)->get($url)->getStatusCode();

                if ($status >= 500) {
                    $problems[] = "{$role} {$status} {$name}";
                }
            }
        }

        $this->assertSame([], $problems, implode("\n", $problems));
    }
}
