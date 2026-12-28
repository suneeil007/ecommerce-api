<?php

namespace App\Modules\Checkout\Services;

use App\Models\User;
use App\Modules\Checkout\Enums\CheckoutStatus;
use App\Modules\Checkout\Models\Checkout;
use App\Modules\Checkout\Models\GuestUser;
use App\Modules\Checkout\Repositories\Contracts\CheckoutRepositoryInterface;
use App\Modules\Profile\Models\CustomerAddress;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CheckoutService
{
    public function __construct(
        protected CheckoutRepositoryInterface $checkoutRepository
    ) {
    }

    /**
     * Create checkout for either an authenticated user or a guest.
     *
     * Exactly one of $user and $sessionId must be supplied.
     * Stock is validated but not deducted here.
     */
    public function createFromCart(
        ?User $user,
        ?string $sessionId,
        array $data
    ): Checkout {
        if (
            ($user === null && $sessionId === null)
            || ($user !== null && $sessionId !== null)
        ) {
            throw new RuntimeException(
                'A valid customer or guest cart session is required.'
            );
        }

        return DB::transaction(function () use ($user, $sessionId, $data) {
            $cart = $this->checkoutRepository->getActiveCart(
                $user,
                $sessionId
            );

            if (!$cart || $cart->items->isEmpty()) {
                throw new RuntimeException('Your cart is empty.');
            }

            /*
             * Validate the selected delivery address for authenticated users.
             *
             * The address must belong to the currently authenticated user.
             * Guest checkout continues to use guest_users.
             */
            $customerAddress = null;

            if ($user) {
                $customerAddress = CustomerAddress::query()
                    ->where('uuid', $data['address_uuid'])
                    ->where('user_id', $user->id)
                    ->first();

                if (!$customerAddress) {
                    throw new RuntimeException(
                        'The selected delivery address does not exist.'
                    );
                }
            }

            /*
             * Validate product and stock availability.
             *
             * Stock is not deducted until the order is created.
             */
            foreach ($cart->items as $cartItem) {
                $product = $cartItem->product;

                if (!$product) {
                    throw new RuntimeException(
                        'A product in your cart no longer exists.'
                    );
                }

                if (!$product->is_active) {
                    throw new RuntimeException(
                        "Product '{$product->name}' is no longer available."
                    );
                }

                $variant = $cartItem->productVariant;

                if ($cartItem->product_variant_id && !$variant) {
                    throw new RuntimeException(
                        "The selected variant for '{$product->name}' no longer exists."
                    );
                }

                if ($variant && !$variant->is_active) {
                    throw new RuntimeException(
                        "The selected variant for '{$product->name}' is no longer available."
                    );
                }

                $availableStock = $variant
                    ? $variant->stock
                    : $product->stock;

                if ($availableStock < $cartItem->quantity) {
                    throw new RuntimeException(
                        "Insufficient stock for '{$product->name}'. "
                        . "Available stock: {$availableStock}."
                    );
                }
            }

            /*
             * Create guest customer details.
             *
             * Authenticated customers use customer_addresses instead.
             */
            $guestUser = null;

            if (!$user) {
                $guestUser = GuestUser::create([
                    'name' => $data['name'],
                    'email' => strtolower(trim($data['email'])),
                    'phone' => $data['phone'],
                    'province_id' => $data['province_id'],
                    'province' => $data['province'],
                    'district_id' => $data['district_id'],
                    'district' => $data['district'],
                    'city' => $data['city'],
                    'address' => $data['address'],
                ]);
            }

            /*
             * Calculate checkout totals.
             */
            $subtotal = (float) $cart->items->sum(
                fn ($item) => (float) $item->total_price
            );

            $discountAmount = 0;
            $shippingAmount = 0;
            $taxAmount = 0;

            $totalAmount = $subtotal
                - $discountAmount
                + $shippingAmount
                + $taxAmount;

            /*
             * Create checkout.
             *
             * Authenticated checkout:
             * - user_id is populated
             * - customer_address_id is populated
             * - guest_user_id remains null
             *
             * Guest checkout:
             * - guest_user_id is populated
             * - customer_address_id remains null
             * - user_id remains null
             */
            $checkout = $this->checkoutRepository->create([
                'user_id' => $user?->id,
                'guest_user_id' => $guestUser?->id,
                'customer_address_id' => $customerAddress?->id,
                'cart_id' => $cart->id,
                'status' => CheckoutStatus::PENDING,
                'currency' => $cart->currency ?? 'NPR',
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'shipping_amount' => $shippingAmount,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'coupon_code' => null,
                'notes' => $data['notes'] ?? null,
            ]);

            /*
             * Create checkout item snapshots.
             *
             * These values will be used when converting the checkout
             * into an order, rather than recalculating prices.
             */
            foreach ($cart->items as $cartItem) {
                $variant = $cartItem->productVariant;

                $checkout->items()->create([
                    'product_id' => $cartItem->product_id,
                    'product_variant_id' => $cartItem->product_variant_id,
                    'product_name' => $cartItem->product->name,
                    'variant_name' => $variant
                        ? $this->buildVariantName($variant)
                        : null,
                    'sku' => $variant?->sku ?? $cartItem->product->sku,
                    'quantity' => $cartItem->quantity,
                    'unit_price' => $cartItem->unit_price,
                    'discount_amount' => 0,
                    'tax_amount' => 0,
                    'total_price' => $cartItem->total_price,
                ]);
            }

            return $this->checkoutRepository->loadCheckout($checkout);
        });
    }

    /**
     * Get a single checkout belonging to an authenticated user.
     */
    public function getUserCheckout(
        User $user,
        string $uuid
    ): Checkout {
        $checkout = $this->checkoutRepository->getUserCheckout(
            $user,
            $uuid
        );

        if (!$checkout) {
            throw new RuntimeException('Checkout not found.');
        }

        return $checkout;
    }

    /**
     * Get authenticated user's checkouts.
     */
    public function getUserCheckouts(User $user)
    {
        return $this->checkoutRepository->getUserCheckouts($user);
    }

    /**
     * Build a readable variant name from its option values.
     */
    protected function buildVariantName($variant): ?string
    {
        if (!$variant->relationLoaded('optionValues')) {
            $variant->load('optionValues.productOption');
        }

        $parts = [];

        foreach ($variant->optionValues as $optionValue) {
            $optionName = $optionValue->productOption?->name;

            if (!$optionName) {
                continue;
            }

            $parts[] = "{$optionName}: {$optionValue->display_value}";
        }

        return !empty($parts)
            ? implode(', ', $parts)
            : ($variant->name ?: null);
    }
}
