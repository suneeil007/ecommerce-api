<?php

namespace App\Modules\Cart\Services;

use App\Modules\Cart\Models\Cart;
use App\Modules\Cart\Repositories\Contracts\CartRepositoryInterface;
use App\Modules\Product\Models\ProductVariant;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CartService
{
    public function __construct(
        protected CartRepositoryInterface $cartRepository
    ) {
    }

    /**
     * Get the active cart for an authenticated user
     * or a guest session.
     *
     * Creates a cart if one does not exist.
     */
    public function getCart(
        ?Authenticatable $user = null,
        ?string $sessionId = null
    ): Cart {
        $this->validateCartOwner($user, $sessionId);

        $cart = $this->cartRepository->findActiveCart(
            $user,
            $sessionId
        );

        if (!$cart) {
            $cart = $this->cartRepository->createCart(
                $user,
                $sessionId,
                'NPR'
            );
        }

        return $this->cartRepository->loadCart($cart);
    }

    /**
     * Add a product variant to the cart.
     */
    public function addItem(
        string $variantUuid,
        int $quantity,
        ?Authenticatable $user = null,
        ?string $sessionId = null
    ): Cart {
        return DB::transaction(function () use (
            $variantUuid,
            $quantity,
            $user,
            $sessionId
        ) {
            $this->validateCartOwner($user, $sessionId);

            if ($quantity < 1) {
                throw new RuntimeException(
                    'Quantity must be at least 1.'
                );
            }

            $variant = ProductVariant::query()
                ->with('product')
                ->where('uuid', $variantUuid)
                ->where('is_active', true)
                ->first();

            if (!$variant) {
                throw new RuntimeException(
                    'The selected product variant does not exist or is inactive.'
                );
            }

            if (
                !$variant->product ||
                !$variant->product->is_active
            ) {
                throw new RuntimeException(
                    'The product associated with this variant is inactive.'
                );
            }

            $cart = $this->getCart(
                $user,
                $sessionId
            );

            $item = $this->cartRepository
                ->findCartItemByVariant(
                    $cart,
                    (int) $variant->id
                );

            $existingQuantity = $item
                ? (int) $item->quantity
                : 0;

            $newQuantity = $existingQuantity + $quantity;

            $this->validateStock(
                $variant,
                $newQuantity
            );

            $unitPrice = $this->getVariantPrice($variant);

            if ($item) {
                $this->cartRepository->updateCartItem(
                    $item,
                    [
                        'quantity' => $newQuantity,
                        'unit_price' => $unitPrice,
                        'total_price' => $unitPrice * $newQuantity,
                    ]
                );
            } else {
                $this->cartRepository->createCartItem(
                    $cart,
                    [
                        'product_id' => $variant->product_id,
                        'product_variant_id' => $variant->id,
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'total_price' => $unitPrice * $quantity,
                    ]
                );
            }

            return $this->cartRepository->loadCart(
                $cart->fresh()
            );
        });
    }

    /**
     * Update the quantity of a cart item.
     */
    public function updateItem(
        string $itemUuid,
        int $quantity,
        ?Authenticatable $user = null,
        ?string $sessionId = null
    ): Cart {
        return DB::transaction(function () use (
            $itemUuid,
            $quantity,
            $user,
            $sessionId
        ) {
            $this->validateCartOwner($user, $sessionId);

            if ($quantity < 1) {
                throw new RuntimeException(
                    'Quantity must be at least 1.'
                );
            }

            $cart = $this->getExistingCart(
                $user,
                $sessionId
            );

            $item = $this->cartRepository->findCartItem(
                $cart,
                $itemUuid
            );

            if (!$item) {
                throw new RuntimeException(
                    'Cart item not found.'
                );
            }

            $item->load([
                'product',
                'productVariant',
            ]);

            $variant = $item->productVariant;

            if (!$variant || !$variant->is_active) {
                throw new RuntimeException(
                    'The selected product variant is unavailable.'
                );
            }

            if (
                !$variant->product ||
                !$variant->product->is_active
            ) {
                throw new RuntimeException(
                    'The product associated with this variant is inactive.'
                );
            }

            $this->validateStock(
                $variant,
                $quantity
            );

            $unitPrice = $this->getVariantPrice($variant);

            $this->cartRepository->updateCartItem(
                $item,
                [
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'total_price' => $unitPrice * $quantity,
                ]
            );

            return $this->cartRepository->loadCart(
                $cart->fresh()
            );
        });
    }

    /**
     * Remove a single cart item.
     */
    public function removeItem(
        string $itemUuid,
        ?Authenticatable $user = null,
        ?string $sessionId = null
    ): Cart {
        return DB::transaction(function () use (
            $itemUuid,
            $user,
            $sessionId
        ) {
            $this->validateCartOwner($user, $sessionId);

            $cart = $this->getExistingCart(
                $user,
                $sessionId
            );

            $item = $this->cartRepository->findCartItem(
                $cart,
                $itemUuid
            );

            if (!$item) {
                throw new RuntimeException(
                    'Cart item not found.'
                );
            }

            $this->cartRepository->deleteCartItem($item);

            return $this->cartRepository->loadCart(
                $cart->fresh()
            );
        });
    }

    /**
     * Remove all items from the cart.
     */
    public function clearCart(
        ?Authenticatable $user = null,
        ?string $sessionId = null
    ): Cart {
        return DB::transaction(function () use (
            $user,
            $sessionId
        ) {
            $this->validateCartOwner($user, $sessionId);

            $cart = $this->getExistingCart(
                $user,
                $sessionId
            );

            $this->cartRepository->clearCart($cart);

            return $this->cartRepository->loadCart(
                $cart->fresh()
            );
        });
    }

    /**
     * Merge a guest cart into an authenticated user's cart.
     *
     * Duplicate product variants have their quantities combined.
     * The guest cart is marked as converted after successful merging.
     */
    public function mergeGuestCart(
        Authenticatable $user,
        string $sessionId
    ): Cart {
        return DB::transaction(function () use (
            $user,
            $sessionId
        ) {
            /*
            |--------------------------------------------------------------------------
            | Find Guest Cart
            |--------------------------------------------------------------------------
            */

            $guestCart = $this->cartRepository
                ->findGuestCartForUpdate($sessionId);

            /*
            |--------------------------------------------------------------------------
            | Find Authenticated User Cart
            |--------------------------------------------------------------------------
            */

            $userCart = $this->cartRepository
                ->findActiveCartForUpdate($user);

            /*
            |--------------------------------------------------------------------------
            | Create User Cart If Required
            |--------------------------------------------------------------------------
            */

            if (!$userCart) {
                $userCart = $this->cartRepository->createCart(
                    user: $user,
                    currency: $guestCart?->currency ?? 'NPR'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | No Guest Cart Found
            |--------------------------------------------------------------------------
            */

            if (!$guestCart) {
                return $this->cartRepository->loadCart(
                    $userCart->fresh()
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Prevent Merging Into The Same Cart
            |--------------------------------------------------------------------------
            */

            if ($guestCart->id === $userCart->id) {
                throw new RuntimeException(
                    'Guest cart and authenticated cart cannot be the same.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Currency
            |--------------------------------------------------------------------------
            */

            if ($guestCart->currency !== $userCart->currency) {
                throw new RuntimeException(
                    'Guest cart currency does not match the authenticated cart currency.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Get Guest Cart Items
            |--------------------------------------------------------------------------
            */

            $guestItems = $guestCart->items()
                ->lockForUpdate()
                ->get();

            foreach ($guestItems as $guestItem) {
                $guestItem->load([
                    'product',
                    'productVariant.product',
                ]);

                $variant = $guestItem->productVariant;

                /*
                |--------------------------------------------------------------------------
                | Validate Variant
                |--------------------------------------------------------------------------
                */

                if (!$variant || !$variant->is_active) {
                    throw new RuntimeException(
                        'A product in your guest cart is no longer available.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Validate Product
                |--------------------------------------------------------------------------
                */

                $product = $variant->product;

                if (!$product || !$product->is_active) {
                    throw new RuntimeException(
                        'A product in your guest cart is inactive.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Validate Guest Quantity
                |--------------------------------------------------------------------------
                */

                $guestQuantity = (int) $guestItem->quantity;

                if ($guestQuantity < 1) {
                    throw new RuntimeException(
                        'A product in your guest cart has an invalid quantity.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Find Matching User Cart Item
                |--------------------------------------------------------------------------
                */

                $userItem = $this->cartRepository
                    ->findCartItemByVariantForUpdate(
                        $userCart,
                        (int) $variant->id
                    );

                $existingQuantity = $userItem
                    ? (int) $userItem->quantity
                    : 0;

                $combinedQuantity = $existingQuantity + $guestQuantity;

                /*
                |--------------------------------------------------------------------------
                | Validate Combined Stock
                |--------------------------------------------------------------------------
                */

                $this->validateStock(
                    $variant,
                    $combinedQuantity
                );

                /*
                |--------------------------------------------------------------------------
                | Calculate Current Price
                |--------------------------------------------------------------------------
                */

                $unitPrice = $this->getVariantPrice($variant);

                /*
                |--------------------------------------------------------------------------
                | Merge Duplicate Variant
                |--------------------------------------------------------------------------
                */

                if ($userItem) {
                    $this->cartRepository->updateCartItem(
                        $userItem,
                        [
                            'quantity' => $combinedQuantity,
                            'unit_price' => $unitPrice,
                            'total_price' => $unitPrice * $combinedQuantity,
                        ]
                    );

                    $this->cartRepository->deleteCartItem(
                        $guestItem
                    );
                } else {
                    /*
                    |--------------------------------------------------------------------------
                    | Transfer New Variant To User Cart
                    |--------------------------------------------------------------------------
                    */

                    $this->cartRepository->updateCartItem(
                        $guestItem,
                        [
                            'cart_id' => $userCart->id,
                            'product_id' => $variant->product_id,
                            'product_variant_id' => $variant->id,
                            'quantity' => $guestQuantity,
                            'unit_price' => $unitPrice,
                            'total_price' => $unitPrice * $guestQuantity,
                        ]
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Mark Guest Cart As Converted
            |--------------------------------------------------------------------------
            */

            $this->cartRepository->updateCartStatus(
                $guestCart,
                'converted'
            );

            /*
            |--------------------------------------------------------------------------
            | Return Updated Authenticated Cart
            |--------------------------------------------------------------------------
            */

            return $this->cartRepository->loadCart(
                $userCart->fresh()
            );
        });
    }

    /**
     * Get an existing active cart.
     *
     * Does not create a new cart.
     */
    protected function getExistingCart(
        ?Authenticatable $user = null,
        ?string $sessionId = null
    ): Cart {
        $this->validateCartOwner($user, $sessionId);

        $cart = $this->cartRepository->findActiveCart(
            $user,
            $sessionId
        );

        if (!$cart) {
            throw new RuntimeException(
                'Cart not found.'
            );
        }

        return $cart;
    }

    /**
     * Validate cart ownership.
     */
    protected function validateCartOwner(
        ?Authenticatable $user = null,
        ?string $sessionId = null
    ): void {
        if (!$user && !$sessionId) {
            throw new RuntimeException(
                'Unable to identify the cart. Please authenticate or provide a cart session ID.'
            );
        }

        if ($user && $sessionId) {
            throw new RuntimeException(
                'Authenticated users must use their authenticated cart.'
            );
        }
    }

    /**
     * Validate requested quantity against available stock.
     */
    protected function validateStock(
        ProductVariant $variant,
        int $quantity
    ): void {
        $stock = (int) $variant->stock;

        if ($stock < $quantity) {
            throw new RuntimeException(
                "Only {$stock} item(s) are available for {$variant->sku}."
            );
        }
    }

    /**
     * Get current selling price.
     *
     * Variant price has priority.
     * Product price is used as fallback.
     */
    protected function getVariantPrice(
        ProductVariant $variant
    ): float {
        if ($variant->price !== null) {
            return (float) $variant->price;
        }

        if (
            $variant->product &&
            $variant->product->price !== null
        ) {
            return (float) $variant->product->price;
        }

        throw new RuntimeException(
            'No valid price is configured for this product variant.'
        );
    }
}
