<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\V1\ShippingCalculateRequest;
use App\Services\Shipping\FreeDeliveryPrice;
use App\Services\Shipping\ShippingCalculationService;
use Illuminate\Http\JsonResponse;

final class ShippingController extends ApiController
{
    /**
     * Расчёт стоимости доставки (Metaship) 4444444
     *
     * @group Доставка
     *
     * Позволяет рассчитать стоимость доставки на основе списка товаров и адреса доставки.
     *
     * @response 200 {"status":"success","message":"Success","data":{"price":350,"options":[{"carrier":"CDEK","service":"Курьер","price":350}]}}
     */
    public function calculate(
        ShippingCalculateRequest $request,
        ShippingCalculationService $service,
        FreeDeliveryPrice $freeDeliveryPrice,
    ): JsonResponse {
        $products = $request->validated('products');
        $result = $service->calculate($products, $request->validated('address'));

        if ($result === [] || isset($result['error'])) {
            return $this->successResponse($result);
        }

        $promoCode = $request->validated('promo_code');
        $goodsTotal = $freeDeliveryPrice->goodsTotal(
            $products,
            is_string($promoCode) && $promoCode !== '' ? $promoCode : null,
        );
        $carrierPrice = $service->findCheapestPrice($result, 'PostOffice');
        $result['charged_price'] = $freeDeliveryPrice->apply($carrierPrice, $goodsTotal);

        return $this->successResponse($result);
    }
}
