<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\StoreSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows the shared disclaimer on a product card and hides an empty one', function (): void {
    $product = Product::factory()->create(['name' => 'Масло']);
    StoreSetting::query()->delete();
    StoreSetting::query()->create([
        'product_disclaimer' => "Все изделия мастерской созданы вручную.\nОписание не обещает конкретный результат.",
    ]);

    $this->getJson(route('api.v1.products.show', ['slug' => $product->slug]))
        ->assertSuccessful()
        ->assertJsonPath(
            'data.disclaimer',
            "Все изделия мастерской созданы вручную.\nОписание не обещает конкретный результат.",
        );

    StoreSetting::query()->update(['product_disclaimer' => '   ']);

    $this->getJson(route('api.v1.products.show', ['slug' => $product->slug]))
        ->assertSuccessful()
        ->assertJsonPath('data.disclaimer', null);
});
