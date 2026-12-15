<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\PromoCodeRepository;
use App\Services\Auth\RegistrationService;
use App\Services\Auth\VerificationResendLimiter;
use App\Services\DaData\AddressSuggestService;
use App\Services\Shipping\FreeDeliveryPrice;
use App\Services\Shipping\ShippingCalculationService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final readonly class OrderService
{
    public function __construct(
        private OrderRepository $orderRepository,
        private ProductRepository $productRepository,
        private PromoCodeRepository $promoCodeRepository,
        private RegistrationService $registrationService,
        private OrderCalculationService $orderCalculationService,
        private ShippingCalculationService $shippingCalculationService,
        private FreeDeliveryPrice $freeDeliveryPrice,
        private ProductStockService $productStockService,
        private AddressSuggestService $addressSuggestService,
        private VerificationResendLimiter $verificationResendLimiter,
        private CartService $cartService,
        private OrderConversationService $orderConversationService,
    ) {}

    /**
     * Оформить заказ
     *
     * @throws Throwable
     */
    public function createOrder(array $data): Order
    {

        [$order, $registeredUser] = DB::transaction(function () use ($data) {
            // 1. Определяем пользователя
            $user = Auth::guard('sanctum')->user();
            $registeredUser = null;

            if (! $user && ($data['register'] ?? false)) {
                $user = $this->registrationService->register([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                    'middle_name' => $data['middle_name'] ?? '',
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'password_confirmation' => $data['password'],
                    'phone' => $data['phone'] ?? null,
                    'address' => $data['address'] ?? null,
                ]);
                $registeredUser = $user;
            }

            // 2. Промокод
            $promo = null;
            if (! empty($data['promo_code'])) {
                $promo = $this->promoCodeRepository->findActiveByCode($data['promo_code']);
            }

            // 3. Расчет заказа
            $productIds = collect($data['items'])->pluck('id')->all();
            $products = $this->productRepository->getByIds($productIds)->load('categories');
            $calculated = $this->orderCalculationService->calculate($products, $data['items'], $promo);
            $calculatedItems = $calculated['items'] ?? [];
            $totalWithoutDiscount = (int) round((float) ($calculated['total_without_discount'] ?? 0));
            $totalWithDiscount = (int) round((float) ($calculated['total_with_discount'] ?? 0));

            // 3.1. Серверный расчёт стоимости доставки через MetaShip.
            // Свыше порога покупатель не платит перевозчику: в заказ пишется 0.
            $skipsDelivery = Product::everySkipsDelivery(collect($data['items'])->pluck('id')->all());
            $deliveryPrice = $skipsDelivery ? null : $this->calculateDeliveryPrice($data);
            $deliveryPrice = $this->freeDeliveryPrice->apply($deliveryPrice, $totalWithDiscount);

            // 3.2. Списание остатков со склада
            $this->productStockService->deduct($calculatedItems);

            // 4. Создание заказа
            $orderData = [
                'user_id' => $user?->id,
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'address' => $skipsDelivery ? null : ($data['address'] ?? null),
                'promo_code_id' => $promo?->id,
                'total_price' => $totalWithDiscount,
                'total_price_without_discount' => $totalWithoutDiscount,
                'total_price_with_discount' => $totalWithDiscount,
                'status' => 'new',
                'payment_type' => null,
                'paid_at' => null,
                'comment' => $data['comment'] ?? null,
                'delivery_type' => $skipsDelivery ? null : ($data['delivery_type'] ?? null),
                'delivery_price' => $deliveryPrice,
                'delivery_status' => null,
                'delivery_data' => null,
            ];
            $order = $this->orderRepository->createOrder($orderData);

            // 5. Создание позиций заказа
            $items = [];
            foreach ($calculatedItems as $item) {
                $items[] = [
                    'product_id' => $item['id'],
                    'name' => $item['name'],
                    'price' => (int) round((float) $item['price']),
                    'price_without_discount' => (int) round((float) ($item['price_without_discount'] ?? $item['price'])),
                    'count' => $item['count'],
                    'total' => (int) round((float) $item['summery']),
                    'is_wholesale' => (bool) ($item['wholesale'] ?? false),
                ];
            }
            $this->orderRepository->createOrderItems($order, $items);

            if ($user instanceof User) {
                $this->cartService->clear($user);
                $this->orderConversationService->ensure($order);
            }

            return [$order, $registeredUser];
        });

        if ($registeredUser instanceof User) {
            try {
                event(new Registered($registeredUser));
                $this->verificationResendLimiter->hit($registeredUser->email);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $order;
    }

    /**
     * Получить заказы пользователя
     */
    public function getUserOrders(int $userId, int $perPage = 15): LengthAwarePaginator
    {
        $orders = $this->orderRepository->getByUserId($userId, $perPage);
        $this->orderConversationService->ensureFor($orders->getCollection());
        $this->orderRepository->loadConversations($orders->getCollection());

        return $orders;
    }

    /**
     * Рассчитать стоимость доставки через MetaShip на основе товаров, адреса и типа доставки.
     *
     * @param  array<string, mixed>  $data
     */
    private function calculateDeliveryPrice(array $data): ?int
    {
        $deliveryType = $data['delivery_type'] ?? null;
        $address = $data['address'] ?? null;

        if ($deliveryType === null || $address === null) {
            return null;
        }

        $shippingProducts = collect($data['items'])->map(fn (array $item): array => [
            'id' => $item['id'],
            'quantity' => $item['count'],
        ])->all();

        if (! $this->shippingCalculationService->hasShippableProducts($shippingProducts)) {
            return null;
        }

        try {
            $addressComplete = $this->addressSuggestService->isDeliverableAddress($address);
        } catch (RuntimeException) {
            throw ValidationException::withMessages([
                'address' => 'Не удалось проверить адрес. Выберите его из подсказок ещё раз.',
            ]);
        }

        if (! $addressComplete) {
            throw ValidationException::withMessages([
                'address' => 'Укажите полный адрес: населённый пункт, улица и дом.',
            ]);
        }

        $price = $this->shippingCalculationService->calculatePriceForDeliveryType(
            $shippingProducts,
            $address,
            $deliveryType,
        );

        if ($price === null) {
            Log::warning('Не удалось рассчитать стоимость доставки через MetaShip', [
                'delivery_type' => $deliveryType,
                'address' => $address,
                'items_count' => count($data['items']),
            ]);

            throw ValidationException::withMessages([
                'address' => 'Не удалось рассчитать стоимость доставки. Укажите полный адрес: населённый пункт, улица и дом.',
            ]);
        }

        return $price;
    }
}
