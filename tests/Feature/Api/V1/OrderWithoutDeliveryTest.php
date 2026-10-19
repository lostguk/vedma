<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OrderWithoutDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_lecture_order_does_not_ask_for_address_or_shipping(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create([
            'price' => 1,
            'skips_delivery' => true,
        ]);
        /** @var Authenticatable $authUser */
        $authUser = $user;

        $this->actingAs($authUser);

        $response = $this->postJson('/api/v1/order', [
            'items' => [
                ['id' => $product->id, 'count' => 1],
            ],
            'register' => false,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'phone' => '+7 999 111 22 33',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total_price', 1);

        $this->assertDatabaseHas('orders', [
            'email' => $user->email,
            'total_price' => 1,
            'delivery_price' => null,
            'delivery_type' => null,
            'address' => null,
        ]);
    }

    public function test_physical_order_still_requires_address(): void
    {
        $product = Product::factory()->create([
            'price' => 100,
            'skips_delivery' => false,
        ]);

        $this->postJson('/api/v1/order', [
            'items' => [
                ['id' => $product->id, 'count' => 1],
            ],
            'register' => false,
            'first_name' => 'Иван',
            'last_name' => 'Иванов',
            'email' => 'physical@example.com',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['address', 'delivery_type']);
    }

    public function test_mixed_cart_still_requires_delivery(): void
    {
        $lecture = Product::factory()->create(['price' => 1, 'skips_delivery' => true]);
        $candle = Product::factory()->create(['price' => 500, 'skips_delivery' => false]);

        $this->postJson('/api/v1/order', [
            'items' => [
                ['id' => $lecture->id, 'count' => 1],
                ['id' => $candle->id, 'count' => 1],
            ],
            'register' => false,
            'first_name' => 'Иван',
            'last_name' => 'Иванов',
            'email' => 'mixed@example.com',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['address', 'delivery_type']);
    }
}
