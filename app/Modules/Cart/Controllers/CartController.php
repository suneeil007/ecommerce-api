<?php

namespace App\Modules\Cart\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Cart\Requests\StoreCartItemRequest;
use App\Modules\Cart\Requests\UpdateCartItemRequest;
use App\Modules\Cart\Resources\CartResource;
use App\Modules\Cart\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class CartController extends Controller
{
    public function __construct(
        protected CartService $cartService
    ) {
    }

    /**
     * GET /api/cart
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $this->getAuthenticatedUser($request);

            if ($user) {
                $cart = $this->cartService->getCart(
                    user: $user
                );

                return ApiResponse::success(
                    new CartResource($cart),
                    'Cart retrieved successfully.'
                );
            }

            $sessionId = $this->getOrCreateGuestSessionId(
                $request
            );

            $cart = $this->cartService->getCart(
                sessionId: $sessionId
            );

            return $this->cartResponse(
                $cart,
                'Cart retrieved successfully.',
                $sessionId
            );
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST /api/cart/items
     */
    public function store(
        StoreCartItemRequest $request
    ): JsonResponse {
        try {
            $user = $this->getAuthenticatedUser($request);

            $sessionId = null;

            if (!$user) {
                $sessionId = $this->getOrCreateGuestSessionId(
                    $request
                );
            }

            $cart = $this->cartService->addItem(
                variantUuid: $request->validated('product_variant_id'),
                quantity: (int) $request->validated('quantity'),
                user: $user,
                sessionId: $sessionId
            );

            return $this->cartResponse(
                $cart,
                'Item added to cart successfully.',
                $sessionId,
                201
            );
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST /api/cart/merge
     *
     * Requires Sanctum authentication.
     */
    public function merge(Request $request): JsonResponse
    {
        try {
            $user = $this->getAuthenticatedUser($request);

            if (!$user) {
                return ApiResponse::error(
                    'Unauthenticated.',
                    401
                );
            }

            $sessionId = $this->getGuestSessionId($request);

            if (!$sessionId) {
                return ApiResponse::error(
                    'A valid guest cart session ID is required.',
                    422
                );
            }

            $cart = $this->cartService->mergeGuestCart(
                user: $user,
                sessionId: $sessionId
            );

            return ApiResponse::success(
                new CartResource($cart),
                'Guest cart merged successfully.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * PUT/PATCH /api/cart/items/{item}
     */
    public function update(
        UpdateCartItemRequest $request,
        string $item
    ): JsonResponse {
        try {
            $user = $this->getAuthenticatedUser($request);

            $sessionId = null;

            if (!$user) {
                $sessionId = $this->getGuestSessionId($request);

                if (!$sessionId) {
                    return ApiResponse::error(
                        'Guest cart session ID is required.',
                        400
                    );
                }
            }

            $cart = $this->cartService->updateItem(
                itemUuid: $item,
                quantity: (int) $request->validated('quantity'),
                user: $user,
                sessionId: $sessionId
            );

            return $this->cartResponse(
                $cart,
                'Cart item updated successfully.',
                $sessionId
            );
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * DELETE /api/cart/items/{item}
     */
    public function destroy(
        Request $request,
        string $item
    ): JsonResponse {
        try {
            $user = $this->getAuthenticatedUser($request);

            $sessionId = null;

            if (!$user) {
                $sessionId = $this->getGuestSessionId($request);

                if (!$sessionId) {
                    return ApiResponse::error(
                        'Guest cart session ID is required.',
                        400
                    );
                }
            }

            $cart = $this->cartService->removeItem(
                itemUuid: $item,
                user: $user,
                sessionId: $sessionId
            );

            return $this->cartResponse(
                $cart,
                'Cart item removed successfully.',
                $sessionId
            );
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * DELETE /api/cart
     */
    public function clear(Request $request): JsonResponse
    {
        try {
            $user = $this->getAuthenticatedUser($request);

            $sessionId = null;

            if (!$user) {
                $sessionId = $this->getGuestSessionId($request);

                if (!$sessionId) {
                    return ApiResponse::error(
                        'Guest cart session ID is required.',
                        400
                    );
                }
            }

            $cart = $this->cartService->clearCart(
                user: $user,
                sessionId: $sessionId
            );

            return $this->cartResponse(
                $cart,
                'Cart cleared successfully.',
                $sessionId
            );
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * Get authenticated Sanctum user.
     */
    protected function getAuthenticatedUser(
        Request $request
    ): ?\Illuminate\Contracts\Auth\Authenticatable {
        return Auth::guard('sanctum')->user();
    }

    /**
     * Get an existing guest session ID.
     */
    protected function getGuestSessionId(
        Request $request
    ): ?string {
        $sessionId = $request->header('X-Cart-Session');

        if (!$sessionId || !Str::isUuid($sessionId)) {
            return null;
        }

        return $sessionId;
    }

    /**
     * Get or create a guest session ID.
     */
    protected function getOrCreateGuestSessionId(
        Request $request
    ): string {
        $sessionId = $this->getGuestSessionId($request);

        if ($sessionId) {
            return $sessionId;
        }

        return (string) Str::uuid();
    }

    /**
     * Build cart response.
     */
    protected function cartResponse(
        $cart,
        string $message,
        ?string $sessionId = null,
        int $status = 200
    ): JsonResponse {
        $response = ApiResponse::success(
            new CartResource($cart),
            $message,
            $status
        );

        if ($sessionId) {
            $response->header(
                'X-Cart-Session',
                $sessionId
            );
        }

        return $response;
    }

    /**
     * Handle cart exceptions.
     */
    protected function handleException(
        Throwable $e
    ): JsonResponse {
        if ($e instanceof RuntimeException) {
            return ApiResponse::error(
                $e->getMessage(),
                400
            );
        }

        report($e);

        return ApiResponse::error(
            'Something went wrong while processing the cart.',
            500
        );
    }
}
