<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Repositories\ProductRepository;
use App\Repositories\PromoCodeRepository;
use App\Services\OrderCalculationService;

/**
 * Обнуляет цену перевозчика, когда сумма заказа выше порога бесплатной доставки.
 */
final readonly class FreeDeliveryPrice
{
    public function __construct(
        private OrderCalculationService $orderCalculationService,
        private ProductRepository $productRepository,
        private PromoCodeRepository $promoCodeRepository,
    ) {}

    public function apply(?int $carrierPrice, int $goodsTotal): ?int
    {
        if ($carrierPrice === null) {
            return null;
        }

        $threshold = (int) config('services.shipping.free_delivery_from', 70_000);
        if ($threshold > 0 && $goodsTotal > $threshold) {
            return 0;
        }

        return $carrierPrice;
    }

    /**
     * Сумма товаров так же, как в заказе: опт и промокод уже учтены.
     *
     * @param  array<int, array{id:int, quantity?:int, count?:int}>  $products
     */
    public function goodsTotal(array $products, ?string $promoCode): int
    {
        $items = [];
        foreach ($products as $product) {
            $items[] = [
                'id' => (int) $product['id'],
                'count' => (int) ($product['quantity'] ?? $product['count'] ?? 1),
            ];
        }

        $promo = null;
        if (is_string($promoCode) && $promoCode !== '') {
            $promo = $this->promoCodeRepository->findActiveByCode($promoCode);
        }

        $models = $this->productRepository
            ->getByIds(array_column($items, 'id'))
            ->load('categories');

        $calculated = $this->orderCalculationService->calculate(
            $models,
            $items,
            $promo,
            $promoCode,
        );

        return (int) $calculated['total_with_discount'];
    }
}
