<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\OrderMessageMail;
use App\Models\Message;
use App\Models\Order;
use App\Models\Topic;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

final readonly class OrderConversationService
{
    public function ensure(Order $order): ?Topic
    {
        if ($order->user_id === null) {
            return null;
        }

        $topic = Topic::query()->firstOrCreate(
            ['order_id' => $order->id],
            [
                'title' => 'Заказ №'.$order->id,
                'status' => 'new',
                'user_id' => $order->user_id,
            ],
        );

        $order->setRelation('topic', $topic);

        return $topic;
    }

    /**
     * @param  Collection<int, Order>|iterable<int, Order>  $orders
     */
    public function ensureFor(iterable $orders): void
    {
        $list = $orders instanceof Collection ? $orders : collect($orders);
        $list->loadMissing('topic');

        foreach ($list as $order) {
            if (! $order instanceof Order || $order->topic !== null) {
                continue;
            }

            $this->ensure($order);
        }
    }

    public function notifyCustomer(Message $message): void
    {
        $message->loadMissing('topic.order', 'user');

        $order = $message->topic?->order;
        if ($order === null || $order->email === '' || $message->user?->is_admin !== true) {
            return;
        }

        $name = trim($order->first_name.' '.$order->last_name);
        $frontend = rtrim((string) config('app.frontend_url'), '/');

        try {
            Mail::to($order->email)->send(new OrderMessageMail(
                orderId: (string) $order->id,
                customerName: $name,
                messageText: (string) $message->content,
                ordersUrl: $frontend.'/profile/orders',
            ));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
