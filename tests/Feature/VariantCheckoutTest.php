<?php

declare(strict_types=1);

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function variantOf(Product $product, array $attributes = []): ProductVariant
{
    return ProductVariant::factory()->for($product)->create(['price' => 2.5, 'stock' => 10, ...$attributes]);
}

function checkout(User $user): Order
{
    return app(OrderService::class)->createFromCart($user, [
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'delivery_type' => 'delivery',
        'shipping_name' => 'Test',
        'shipping_address_line_1' => 'Road 1',
        'shipping_area' => 'Test Area',
        'shipping_city' => 'Manama',
    ]);
}

beforeEach(function () {
    $this->product = Product::factory()->withTranslations()->create(['price' => 9, 'current_stock' => 0, 'track_inventory' => true]);
    $this->other = Product::factory()->withTranslations()->create(['price' => 90, 'current_stock' => 50, 'track_inventory' => true]);
    $this->user = User::factory()->create();
});

it('rejects a variant that belongs to another product', function () {
    $variant = variantOf($this->other, ['price' => 0.1]);

    $this->postJson('/api/v1/cart/items', [
        'product_id' => $this->product->id,
        'product_variant_id' => $variant->id,
        'quantity' => 1,
    ])->assertUnprocessable()->assertJsonValidationErrors('product_variant_id');

    expect(CartItem::count())->toBe(0);
});

it('adds a matching variant and a plain product', function () {
    $variant = variantOf($this->product);

    $this->postJson('/api/v1/cart/items', [
        'product_id' => $this->product->id,
        'product_variant_id' => $variant->id,
        'quantity' => 2,
    ])->assertCreated();

    $this->postJson('/api/v1/cart/items', ['product_id' => $this->other->id, 'quantity' => 1])->assertCreated();
});

it('orders a variant and takes stock from the variant', function () {
    $variant = variantOf($this->product);
    $cart = Cart::factory()->for($this->user)->create();
    CartItem::factory()->for($cart)->create(['product_id' => $this->product->id, 'product_variant_id' => $variant->id, 'quantity' => 3, 'price' => 2.5]);

    $order = checkout($this->user);

    expect($order->items)->toHaveCount(1)
        ->and($order->items->first()->product_variant_id)->toBe($variant->id)
        ->and($variant->refresh()->stock)->toBe(7);
});

it('refuses to order a cart row whose variant is wrong, off sale or short on stock', function (Closure $makeVariant) {
    $variant = $makeVariant->call($this);
    $cart = Cart::factory()->for($this->user)->create();
    CartItem::factory()->for($cart)->create(['product_id' => $this->product->id, 'product_variant_id' => $variant->id, 'quantity' => 3, 'price' => 0.1]);

    expect(fn () => checkout($this->user))->toThrow(RuntimeException::class, 'is not available');
})->with([
    'another product' => [fn () => variantOf($this->other)],
    'off sale' => [fn () => variantOf($this->product, ['is_available' => false])],
    'short on stock' => [fn () => variantOf($this->product, ['stock' => 2])],
]);
