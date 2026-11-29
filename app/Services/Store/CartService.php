<?php

namespace App\Services\Store;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\CustomerReward;
use App\Models\Order;
use App\Models\Product;
use App\Models\SystemSetting;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class CartService
{
    /**
     * Get or create the active Cart instance for current user/session.
     */
    public function getCart(): Cart
    {
        $userId = Auth::id();
        $sessionId = Session::getId();

        $cart = null;

        if ($userId) {
            $cart = Cart::with(['items.product.category', 'items.product.thumbnail', 'items.product.images', 'items.productOption'])
                ->where('user_id', $userId)
                ->latest()
                ->first();
        }

        if (! $cart) {
            $cart = Cart::with(['items.product.category', 'items.product.thumbnail', 'items.product.images', 'items.productOption'])
                ->where('session_id', $sessionId)
                ->whereNull('user_id')
                ->latest()
                ->first();
        }

        if (! $cart) {
            $cart = Cart::create([
                'user_id' => $userId,
                'session_id' => $sessionId,
                'expires_at' => now()->addDays(14),
                'total' => 0,
            ]);
            $cart->load(['items.product.category', 'items.product.thumbnail', 'items.product.images', 'items.productOption']);
        }

        return $cart;
    }

    /**
     * Add a product to the cart with optional variant and option-specific price.
     */
    public function addItem(int $productId, int $quantity = 1, ?string $color = null, ?string $option = null, ?int $optionId = null): CartItem
    {
        $product = Product::with(['options', 'colors'])->findOrFail($productId);

        if (! $product->is_active) {
            throw new Exception(__('store.cart.product_unavailable'));
        }

        if ((int) $product->stock_quantity <= 0) {
            throw new Exception(__('store.cart.product_unavailable'));
        }

        $cart = $this->getCart();

        $quantity = max(1, $quantity);

        // Resolve product option if selected
        $productOption = null;
        if ($optionId) {
            $productOption = $product->options->firstWhere('id', $optionId);
        } elseif ($option) {
            $productOption = $product->options->firstWhere('id', (int) $option)
                ?? $product->options->firstWhere('value', $option);
        }

        // Determine price: use option price if set, otherwise base product price
        $unitPrice = (float) $product->price;
        if ($productOption && $productOption->price !== null && (float) $productOption->price > 0) {
            $unitPrice = (float) $productOption->price;
        }

        // Build descriptive option label
        $labels = [];
        if ($color) {
            $colorLabel = __('store.product.colors');
            $labels[] = ($colorLabel ? $colorLabel . ': ' : 'اللون: ') . $color;
        }
        if ($productOption) {
            $labels[] = ($productOption->name ? $productOption->name . ': ' : '') . $productOption->value;
        } elseif ($option) {
            $labels[] = $option;
        }
        $optionLabel = !empty($labels) ? implode(' · ', $labels) : null;

        if ($unitPrice <= 0) {
            throw new Exception(__('store.cart.product_unavailable'));
        }

        // The same product, option and colour is one line (the label carries the colour)
        $item = $cart->items()
            ->where('product_id', $product->id)
            ->where('product_option_id', $productOption?->id)
            ->where('option_label', $optionLabel)
            ->first();

        // Other lines of this product (other options or colours) share its stock
        $inOtherLines = (int) $cart->items()
            ->where('product_id', $product->id)
            ->when($item, fn ($q) => $q->where('id', '!=', $item->id))
            ->sum('quantity');
        $room = $product->stock_quantity > 0 ? max(0, $product->stock_quantity - $inOtherLines) : null;

        $newQty = ($item?->quantity ?? 0) + $quantity;
        if ($room !== null) {
            if ($room === 0) {
                throw new Exception(__('store.shop.out_of_stock'));
            }
            $newQty = min($newQty, $room);
        }

        if ($item) {
            $item->update(['quantity' => $newQty, 'unit_price' => $unitPrice]);
        } else {
            $item = $cart->items()->create([
                'product_id' => $product->id,
                'product_option_id' => $productOption?->id,
                'option_label' => $optionLabel,
                'quantity' => $newQty,
                'unit_price' => $unitPrice,
            ]);
        }

        $this->refreshTotals($cart);

        return $item;
    }

    /**
     * Update quantity of a cart item.
     */
    public function updateQuantity(int $itemId, int $quantity): ?CartItem
    {
        $cart = $this->getCart();
        $item = $cart->items()->find($itemId);

        if (! $item) {
            return null;
        }

        if ($quantity <= 0) {
            $item->delete();
            $this->refreshTotals($cart);
            return null;
        }

        $product = $item->product;
        if ($product && $product->stock_quantity > 0) {
            // Leave room for this product's other lines (other options or colours)
            $inOtherLines = (int) $cart->items()->where('product_id', $product->id)->where('id', '!=', $item->id)->sum('quantity');
            $quantity = max(1, min($quantity, $product->stock_quantity - $inOtherLines));
        }

        $item->update(['quantity' => $quantity]);
        $this->refreshTotals($cart);

        return $item;
    }

    /**
     * Remove an item from the cart.
     */
    public function removeItem(int $itemId): bool
    {
        $cart = $this->getCart();
        $deleted = (bool) $cart->items()->where('id', $itemId)->delete();
        $this->refreshTotals($cart);

        return $deleted;
    }

    /**
     * Clear all items in the cart.
     */
    public function clear(): void
    {
        $cart = $this->getCart();
        $cart->items()->delete();
        $cart->update([
            'coupon_code' => null,
            'total' => 0,
        ]);
    }

    /**
     * Apply coupon code to the cart.
     */
    public function applyCoupon(string $code): array
    {
        $code = trim($code);
        $coupon = Coupon::where('code', $code)->first();
        $cart = $this->getCart();
        $subtotal = $this->calculateSubtotal($cart);

        // Not a public coupon: it may be a reward this customer won (wheel coupon, discount or gift product).
        // A personal-grant coupon is only usable through the reward it was granted as.
        if (! $coupon || ! $coupon->isCurrentlyValid() || ! $coupon->isPublicCode()) {
            $reward = $this->findUsableReward($cart, $code);

            if (! $reward) {
                throw new Exception(__('store.cart.invalid_coupon'));
            }

            $cart->update(['coupon_code' => $reward->code]);
            $this->refreshTotals($cart);

            return [
                'success' => true,
                'code' => $reward->code,
                'discount' => $this->calculateRewardDiscount($cart, $reward, $subtotal),
            ];
        }

        if ($coupon->min_order_amount && $subtotal < $coupon->min_order_amount) {
            throw new Exception(__('store.cart.coupon_min_spend', ['amount' => $coupon->min_order_amount]));
        }

        if ($problem = $this->couponProblem($cart, $coupon)) {
            throw new Exception($problem);
        }

        $cart->update(['coupon_code' => $coupon->code]);
        $this->refreshTotals($cart);

        return [
            'success' => true,
            'code' => $coupon->code,
            'discount' => $this->calculateDiscount($cart, $coupon, $subtotal),
        ];
    }

    /**
     * Remove applied coupon.
     */
    public function removeCoupon(): void
    {
        $cart = $this->getCart();
        $cart->update(['coupon_code' => null]);
        $this->refreshTotals($cart);
    }

    /**
     * Calculate all totals for the cart.
     */
    public function getSummary(?Cart $cart = null): array
    {
        $cart = $cart ?? $this->getCart();
        $cart->loadMissing(['items.product']);

        $subtotal = $this->calculateSubtotal($cart);
        $itemsCount = $cart->items->sum('quantity');

        $discount = 0.00;
        $coupon = null;
        $reward = null;
        if ($cart->coupon_code) {
            $coupon = Coupon::where('code', $cart->coupon_code)->first();
            if ($coupon && $coupon->isCurrentlyValid() && $coupon->isPublicCode()) {
                // The minimum spend (and the coupon's other rules) must still hold after the cart
                // changes, not only when applied. The code stays on the cart and comes back into
                // force if the cart qualifies again.
                if (($coupon->min_order_amount && $subtotal < $coupon->min_order_amount) || $this->couponProblem($cart, $coupon)) {
                    $coupon = null;
                } else {
                    $discount = $this->calculateDiscount($cart, $coupon, $subtotal);
                }
            } else {
                $coupon = null;
                $reward = $this->findUsableReward($cart, $cart->coupon_code);
                $discount = $reward ? $this->calculateRewardDiscount($cart, $reward, $subtotal) : 0.00;
            }
        }

        $shippingFlat = (float) SystemSetting::getValue('shipping_cost', 35.00);
        $freeShippingThreshold = (float) SystemSetting::getValue('free_shipping_threshold', 500.00);

        $shipping = ($subtotal >= $freeShippingThreshold && $subtotal > 0) ? 0.00 : ($itemsCount > 0 ? $shippingFlat : 0.00);

        $total = max(0, $subtotal - $discount + $shipping);

        return [
            'subtotal' => round($subtotal, 2),
            'discount' => round($discount, 2),
            'shipping' => round($shipping, 2),
            'total' => round($total, 2),
            'items_count' => $itemsCount,
            'coupon_code' => $coupon?->code ?? $reward?->code,
            'coupon' => $coupon,
            'reward' => $reward,
        ];
    }

    /**
     * Total items count in the active cart.
     */
    public function count(): int
    {
        return (int) $this->getCart()->items()->sum('quantity');
    }

    /**
     * Reassociate guest cart with logged-in user.
     */
    public function transferGuestCartToUser(int $userId, ?string $guestSessionId = null): void
    {
        // Pass the id from before Auth::login(), which regenerates the session
        $sessionId = $guestSessionId ?? Session::getId();
        $guestCart = Cart::with('items.product')->where('session_id', $sessionId)->whereNull('user_id')->latest()->first();

        if (! $guestCart) {
            return;
        }

        $userCart = Cart::where('user_id', $userId)->latest()->first();

        if (! $userCart) {
            $guestCart->update(['user_id' => $userId]);
            return;
        }

        // Merge items: the same product with the same option and label is one line; never above stock
        foreach ($guestCart->items as $item) {
            $existing = $userCart->items()
                ->where('product_id', $item->product_id)
                ->where('product_option_id', $item->product_option_id)
                ->where('option_label', $item->option_label)
                ->first();
            if ($existing) {
                $quantity = $existing->quantity + $item->quantity;
                $stock = (int) ($item->product?->stock_quantity ?? 0);
                $existing->update(['quantity' => $stock > 0 ? min($quantity, $stock) : $quantity]);
            } else {
                $item->update(['cart_id' => $userCart->id]);
            }
        }

        if (! $userCart->coupon_code && $guestCart->coupon_code) {
            $userCart->update(['coupon_code' => $guestCart->coupon_code]);
        }

        $guestCart->delete();
        $this->refreshTotals($userCart);
    }

    /**
     * A reward code only works for the customer who owns it, while it is still usable.
     */
    protected function findUsableReward(Cart $cart, string $code): ?CustomerReward
    {
        if (! $cart->user_id) {
            return null;
        }

        $reward = CustomerReward::with(['coupon', 'product'])
            ->where('code', trim($code))
            ->whereHas('customer', fn ($q) => $q->where('user_id', $cart->user_id))
            ->first();

        return $reward && $reward->isUsable() ? $reward : null;
    }

    protected function calculateRewardDiscount(Cart $cart, CustomerReward $reward, float $subtotal): float
    {
        if ($reward->type === CustomerReward::TYPE_COUPON) {
            return $reward->coupon && $subtotal >= (float) $reward->coupon->min_order_amount
                ? $this->calculateDiscount($cart, $reward->coupon, $subtotal)
                : 0.00;
        }

        if ($reward->type === CustomerReward::TYPE_DISCOUNT) {
            $value = (float) $reward->amount_value;

            return min($subtotal, $reward->amount_type === 'percentage' ? $subtotal * $value / 100 : $value);
        }

        // A gift product costs nothing and discounts nothing
        return 0.00;
    }

    protected function calculateSubtotal(Cart $cart): float
    {
        return (float) $cart->items->sum(function ($item) {
            // A line with a priced option is charged at the option price captured on add
            $price = $item->product && ! $item->product_option_id
                ? (float) $item->product->price
                : (float) $item->unit_price;
            return $price * $item->quantity;
        });
    }

    /**
     * Why this cart may not use the coupon, or null when it may.
     */
    protected function couponProblem(Cart $cart, Coupon $coupon): ?string
    {
        if ($coupon->usage_limit_per_customer) {
            // The per-customer limit needs to know who the customer is
            if (! $cart->user_id) {
                return __('store.auth.login_required');
            }

            $used = Order::where('user_id', $cart->user_id)
                ->where('coupon_id', $coupon->id)
                ->where('status', '!=', 'cancelled')
                ->count();

            if ($used >= $coupon->usage_limit_per_customer) {
                return __('store.cart.invalid_coupon');
            }
        }

        if ($coupon->scope === 'merchant' && $coupon->merchant_id) {
            $boundMerchantId = $cart->user_id ? User::whereKey($cart->user_id)->value('bound_merchant_id') : null;

            if ((int) $boundMerchantId !== (int) $coupon->merchant_id) {
                return __('store.cart.invalid_coupon');
            }
        }

        if (in_array($coupon->scope, ['category', 'product'], true) && $this->eligibleSubtotal($cart, $coupon) <= 0) {
            return __('store.cart.invalid_coupon');
        }

        return null;
    }

    /**
     * The part of the subtotal a category or product coupon applies to (the whole cart otherwise).
     */
    protected function eligibleSubtotal(Cart $cart, Coupon $coupon): float
    {
        $lines = match ($coupon->scope) {
            'category' => $cart->items->filter(fn ($item) => $item->product && (int) $item->product->category_id === (int) $coupon->category_id),
            'product' => $cart->items->filter(fn ($item) => (int) $item->product_id === (int) $coupon->product_id),
            default => $cart->items,
        };

        return (float) $lines->sum(function ($item) {
            $price = $item->product && ! $item->product_option_id ? (float) $item->product->price : (float) $item->unit_price;

            return $price * $item->quantity;
        });
    }

    protected function calculateDiscount(Cart $cart, Coupon $coupon, float $subtotal): float
    {
        // A category or product coupon discounts only those lines
        $subtotal = min($subtotal, $this->eligibleSubtotal($cart, $coupon));

        if ($coupon->type === 'percentage') {
            $discount = ($subtotal * (float) $coupon->value) / 100;
            if ($coupon->max_discount_amount && $discount > (float) $coupon->max_discount_amount) {
                $discount = (float) $coupon->max_discount_amount;
            }
            return min($subtotal, $discount);
        }

        return min($subtotal, (float) $coupon->value);
    }

    protected function refreshTotals(Cart $cart): void
    {
        $summary = $this->getSummary($cart);
        $cart->update(['total' => $summary['total']]);
    }
}
