<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Тест успешного получения продукта по slug
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function test_can_get_product_by_slug(): void
    {
        $product = Product::factory()->create();

        $response = $this->getJson(route('api.v1.products.show', ['slug' => $product->slug]));

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'slug',
                    'description',
                    'price',
                    'old_price',
                    'wholesale_min_qty',
                    'wholesale_price',
                    'skips_delivery',
                    'is_new',
                    'is_bestseller',
                    'dimensions' => [
                        'width',
                        'height',
                        'length',
                        'weight',
                    ],
                    'categories',
                    'related',
                    'images_urls',
                    'created_at',
                    'updated_at',
                ],
            ]);
    }

    /**
     * Тест получения 404 ошибки при запросе несуществующего продукта
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function test_returns_404_when_product_not_found(): void
    {
        $response = $this->getJson(route('api.v1.products.show', ['slug' => 'non-existent-product']));

        $response
            ->assertNotFound()
            ->assertJsonStructure([
                'message',
            ])
            ->assertJson([
                'message' => 'Запрашиваемый ресурс не найден',
            ]);
    }

    /**
     * Тест проверки правильного формата данных в ответе
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function test_product_response_has_correct_data_types(): void
    {
        $product = Product::factory()->create([
            'price' => 99.99,
            'is_new' => true,
            'is_bestseller' => false,
        ]);

        $response = $this->getJson(route('api.v1.products.show', ['slug' => $product->slug]));

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'slug',
                    'price',
                    'old_price',
                    'wholesale_min_qty',
                    'wholesale_price',
                    'skips_delivery',
                    'is_new',
                    'is_bestseller',
                ],
            ])
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.name', $product->name)
            ->assertJsonPath('data.slug', $product->slug)
            ->assertJsonPath('data.price', 99.99)
            ->assertJsonPath('data.old_price', $product->old_price)
            ->assertJsonPath('data.is_new', true)
            ->assertJsonPath('data.is_bestseller', false);
    }

    /**
     * Тест проверки полей is_new и is_bestseller в ответе
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function test_product_response_includes_is_new_and_is_bestseller(): void
    {
        $newProduct = Product::factory()->create([
            'is_new' => true,
            'is_bestseller' => false,
        ]);

        $bestsellerProduct = Product::factory()->create([
            'is_new' => false,
            'is_bestseller' => true,
        ]);

        $bothProduct = Product::factory()->create([
            'is_new' => true,
            'is_bestseller' => true,
        ]);

        // Проверка нового продукта
        $responseNew = $this->getJson(route('api.v1.products.show', ['slug' => $newProduct->slug]));
        $responseNew
            ->assertOk()
            ->assertJsonPath('data.is_new', true)
            ->assertJsonPath('data.is_bestseller', false);

        // Проверка хита продаж
        $responseBestseller = $this->getJson(route('api.v1.products.show', ['slug' => $bestsellerProduct->slug]));
        $responseBestseller
            ->assertOk()
            ->assertJsonPath('data.is_new', false)
            ->assertJsonPath('data.is_bestseller', true);

        // Проверка продукта с обоими флагами
        $responseBoth = $this->getJson(route('api.v1.products.show', ['slug' => $bothProduct->slug]));
        $responseBoth
            ->assertOk()
            ->assertJsonPath('data.is_new', true)
            ->assertJsonPath('data.is_bestseller', true);
    }

    /**
     * Тест проверки загрузки связанных данных (категории и рекомендуемые товары)
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function test_product_includes_related_data(): void
    {
        $product = Product::factory()
            ->hasCategories(2)
            ->hasRelated(3)
            ->create();

        $response = $this->getJson(route('api.v1.products.show', ['slug' => $product->slug]));

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'categories' => [
                        '*' => [
                            'id',
                            'name',
                            'slug',
                        ],
                    ],
                    'related' => [
                        '*' => [
                            'id',
                            'name',
                            'slug',
                        ],
                    ],
                ],
            ])
            ->assertJsonCount(2, 'data.categories')
            ->assertJsonCount(3, 'data.related');
    }

    /**
     * Тест проверки хлебных крошек в детальной карточке товара
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function test_product_includes_breadcrumbs(): void
    {
        $grandParent = Category::factory()->create(['name' => 'Grand Parent', 'slug' => 'grand-parent']);
        $parent = Category::factory()->create(['name' => 'Parent', 'slug' => 'parent', 'parent_id' => $grandParent->id]);
        $child = Category::factory()->create(['name' => 'Child', 'slug' => 'child', 'parent_id' => $parent->id]);

        $product = Product::factory()->create(['name' => 'Breadcrumb Product', 'slug' => 'breadcrumb-product']);
        $product->categories()->attach($child->id);

        $response = $this->getJson(route('api.v1.products.show', ['slug' => $product->slug]));

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'breadcrumbs' => [
                        '*' => [
                            'name',
                            'slug',
                            'type',
                        ],
                    ],
                ],
            ]);

        $breadcrumbs = $response->json('data.breadcrumbs');

        $this->assertCount(5, $breadcrumbs); // Home, GrandParent, Parent, Child, Product

        $this->assertEquals('Главная', $breadcrumbs[0]['name']);
        $this->assertEquals('home', $breadcrumbs[0]['type']);

        $this->assertEquals('Grand Parent', $breadcrumbs[1]['name']);
        $this->assertEquals('category', $breadcrumbs[1]['type']);
        $this->assertEquals('grand-parent', $breadcrumbs[1]['slug']);

        $this->assertEquals('Parent', $breadcrumbs[2]['name']);
        $this->assertEquals('parent', $breadcrumbs[2]['slug']);

        $this->assertEquals('Child', $breadcrumbs[3]['name']);
        $this->assertEquals('child', $breadcrumbs[3]['slug']);

        $this->assertEquals('Breadcrumb Product', $breadcrumbs[4]['name']);
        $this->assertEquals('product', $breadcrumbs[4]['type']);
    }

    /**
     * Тест, что выбирается самая глубокая категория для крошек,
     * если товар привязан и к родительской, и к дочерней.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function test_breadcrumbs_pick_deepest_category(): void
    {
        $parent = Category::factory()->create(['name' => 'Parent', 'slug' => 'parent']);
        $child = Category::factory()->create(['name' => 'Child', 'slug' => 'child', 'parent_id' => $parent->id]);

        $product = Product::factory()->create(['name' => 'Deep Product', 'slug' => 'deep-product']);
        // Attach both parent and child
        $product->categories()->attach([$parent->id, $child->id]);

        $response = $this->getJson(route('api.v1.products.show', ['slug' => $product->slug]));

        $response->assertOk();
        $breadcrumbs = $response->json('data.breadcrumbs');

        // We expect: Home -> Parent -> Child -> Product
        // If it picks Parent, we get: Home -> Parent -> Product

        $this->assertCount(4, $breadcrumbs, 'Breadcrumbs count mismatch. Expected Home, Parent, Child, Product.');

        $this->assertEquals('Главная', $breadcrumbs[0]['name']);
        $this->assertEquals('Parent', $breadcrumbs[1]['name']);
        $this->assertEquals('Child', $breadcrumbs[2]['name']);
        $this->assertEquals('Deep Product', $breadcrumbs[3]['name']);
    }

    // --- New Tests for Index Method ---

    /**
     * Тест получения списка продуктов с пагинацией по умолчанию.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function it_returns_paginated_products_without_params(): void
    {
        Product::factory(20)->create();

        $response = $this->getJson(route('api.v1.products.index'));

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'slug',
                        'description',
                        'price',
                        'old_price',
                        'wholesale_min_qty',
                        'wholesale_price',
                        'skips_delivery',
                        'is_new',
                        'is_bestseller',
                        'dimensions',
                        'categories',
                        'related',
                        'images_urls',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'links' => [
                    'first',
                    'last',
                    'prev',
                    'next',
                ],
                'meta' => [
                    'current_page',
                    'from',
                    'last_page',
                    'links',
                    'path',
                    'per_page',
                    'to',
                    'total',
                    'price_min',
                    'price_max',
                ],
            ])
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 20);
    }

    /**
     * Тест получения списка продуктов с фильтрами, сортировкой и кастомной пагинацией.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function it_returns_filtered_sorted_paginated_products_with_params(): void
    {
        $category1 = Category::factory()->create(['slug' => 'category-a']);
        $category2 = Category::factory()->create(['slug' => 'category-b']);

        $product1 = Product::factory()->create(['name' => 'Test Apple', 'price' => 150]);
        $product1->categories()->attach($category1->id);

        $product2 = Product::factory()->create(['name' => 'Test Banana', 'price' => 120]);
        $product2->categories()->attach($category2->id);

        $product3 = Product::factory()->create(['name' => 'Test Apricot', 'price' => 80]);
        $product3->categories()->attach($category1->id);

        $product4 = Product::factory()->create(['name' => 'Test Avocado', 'price' => 250]);
        $product4->categories()->attach($category1->id);

        $params = [
            'category' => 'category-a',
            'price_from' => 100,
            'price_to' => 200,
            'sort' => 'price_asc',
            'per_page' => 5,
        ];

        $response = $this->getJson(route('api.v1.products.index', $params));

        $response
            ->assertOk()
            ->assertJsonStructure(['data', 'links', 'meta'])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $product1->id)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 5);

        // Test name sorting (desc)
        $params = [
            'category' => 'category-a',
            'sort' => 'name_desc',
            'per_page' => 5,
        ];
        $responseNameDesc = $this->getJson(route('api.v1.products.index', $params));
        $responseNameDesc->assertOk();
        $responseNameDesc->assertJsonPath('data.0.id', $product4->id);
        $responseNameDesc->assertJsonPath('data.1.id', $product3->id);
        $responseNameDesc->assertJsonPath('data.2.id', $product1->id);
        $responseNameDesc->assertJsonCount(3, 'data');
    }

    public function test_product_returns_wholesale_offer_when_it_can_be_reached(): void
    {
        $product = Product::factory()->withStock(10)->create([
            'price' => 1000,
            'wholesale_min_qty' => 5,
            'wholesale_price' => 800,
        ]);

        $this->getJson(route('api.v1.products.show', ['slug' => $product->slug]))
            ->assertOk()
            ->assertJsonPath('data.price', 1000)
            ->assertJsonPath('data.wholesale_min_qty', 5)
            ->assertJsonPath('data.wholesale_price', 800);
    }

    public function test_product_hides_wholesale_offer_when_stock_or_price_is_invalid(): void
    {
        $outOfReach = Product::factory()->withStock(3)->create([
            'price' => 1000,
            'wholesale_min_qty' => 5,
            'wholesale_price' => 800,
        ]);
        $notCheaper = Product::factory()->create([
            'price' => 1000,
            'wholesale_min_qty' => 5,
            'wholesale_price' => 1000,
        ]);

        $this->getJson(route('api.v1.products.show', ['slug' => $outOfReach->slug]))
            ->assertOk()
            ->assertJsonPath('data.wholesale_min_qty', null)
            ->assertJsonPath('data.wholesale_price', null);

        $this->getJson(route('api.v1.products.show', ['slug' => $notCheaper->slug]))
            ->assertOk()
            ->assertJsonPath('data.wholesale_min_qty', null)
            ->assertJsonPath('data.wholesale_price', null);
    }
}
