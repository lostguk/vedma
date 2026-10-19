<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Сообщение по заказу №{{ $orderId }}</title>
</head>
<body style="font-family: Arial, sans-serif; background-color: #f7f7f7; margin: 0; padding: 20px;">
<div style="max-width: 540px; margin: 0 auto; background-color: #ffffff; padding: 24px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
    <h2 style="text-align: center; color: #181e39;">Сообщение по заказу №{{ $orderId }}</h2>

    <p style="font-size: 16px; color: #333;">
        Здравствуйте@if($customerName !== ''), {{ $customerName }}@endif!
    </p>

    <p style="font-size: 16px; color: #333;">
        В вашем заказе новое сообщение:
    </p>

    <div style="font-size: 16px; color: #1a1a1a; line-height: 1.5; padding: 16px; background: #f6f3ee; border-radius: 8px;">
        {!! \App\Support\MessageText::toHtml($messageText) !!}
    </div>

    <div style="text-align: center; margin: 24px 0;">
        <a href="{{ $ordersUrl }}" style="background-color: #181e39; color: #ffffff; padding: 12px 24px; border-radius: 4px; text-decoration: none; display: inline-block;">
            Открыть заказы
        </a>
    </div>

    <p style="font-size: 13px; color: #888; text-align: center;">
        Ответить можно в личном кабинете, внутри этого заказа.
    </p>
</div>
</body>
</html>
