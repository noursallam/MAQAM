<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CouponController extends Controller
{
    public function index(): View
    {
        return view('admin.coupons.index', [
            'coupons' => Coupon::withCount([
                'rewards',
                'rewards as available_rewards_count' => fn ($q) => $q->where('status', 'available'),
            ])->latest()->paginate(20)->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return view('admin.coupons.form', ['coupon' => new Coupon([
            'type' => 'percentage',
            'scope' => 'all',
            'assignment' => Coupon::ASSIGNMENT_PUBLIC_CODE,
            'valid_from' => now(),
            'valid_to' => now()->addMonth(),
            'is_active' => true,
            'is_public' => true,
        ])] + $this->targets());
    }

    public function store(Request $request): RedirectResponse
    {
        Coupon::create($this->validated($request));

        return redirect()->route('admin.coupons.index')->with('success', __('admin.coupons.add'));
    }

    public function edit(Coupon $coupon): View
    {
        return view('admin.coupons.form', compact('coupon') + $this->targets());
    }

    public function update(Request $request, Coupon $coupon): RedirectResponse
    {
        $coupon->update($this->validated($request, $coupon));

        return redirect()->route('admin.coupons.index')->with('success', __('admin.save'));
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        $coupon->delete();

        return redirect()->route('admin.coupons.index')->with('success', __('admin.delete'));
    }

    protected function validated(Request $request, ?Coupon $coupon = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:coupons,code,'.($coupon?->id ?? 'NULL')],
            'name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', 'in:percentage,fixed'],
            'value' => ['required', 'numeric', 'min:0', 'max:'.($request->input('type') === 'percentage' ? 100 : 1000000)],
            'scope' => ['required', 'in:all,category,product,merchant'],
            // A scoped coupon needs its target, or it would match nothing (or everyone, for merchants)
            'category_id' => ['nullable', 'required_if:scope,category', 'exists:categories,id'],
            'product_id' => ['nullable', 'required_if:scope,product', 'exists:products,id'],
            'merchant_id' => ['nullable', 'required_if:scope,merchant', 'exists:merchants,id'],
            'assignment' => ['required', 'in:public_code,personal_grant'],
            'valid_from' => ['required', 'date'],
            'valid_to' => ['required', 'date', 'after:valid_from'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_customer' => ['nullable', 'integer', 'min:1'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'is_public' => ['nullable', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active');
        $data['is_public'] = $request->boolean('is_public');
        $data['min_order_amount'] = $data['min_order_amount'] ?? 0;

        // Keep only the target that matches the scope
        foreach (['category' => 'category_id', 'product' => 'product_id', 'merchant' => 'merchant_id'] as $scope => $field) {
            $data[$field] = $data['scope'] === $scope ? ($data[$field] ?? null) : null;
        }

        return $data;
    }

    /**
     * What a scoped coupon can point at, for the form's target selects.
     *
     * @return array{categories: \Illuminate\Support\Collection, products: \Illuminate\Support\Collection, merchants: \Illuminate\Support\Collection}
     */
    protected function targets(): array
    {
        return [
            'categories' => \App\Models\Category::orderBy('name_ar')->get(['id', 'name_ar', 'name_en']),
            'products' => \App\Models\Product::orderBy('name_ar')->get(['id', 'name_ar', 'name_en', 'sku']),
            'merchants' => \App\Models\Merchant::where('is_approved', true)->orderBy('business_name')->get(['id', 'business_name', 'merchant_code']),
        ];
    }
}
