<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Mail\OrderMessageMail;
use App\Models\Category;
use App\Models\Message;
use App\Models\Order;
use App\Models\Product;
use App\Models\Topic;
use App\Models\User;
use App\Services\OrderConversationService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class OrderConversationTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_gets_its_own_conversation_hidden_from_support_chat(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'email' => $user->email,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
        ]);
        Topic::factory()->create([
            'user_id' => $user->id,
            'title' => 'Обычный вопрос',
        ]);

        Sanctum::actingAs($user);

        $orders = $this->getJson('/api/v1/orders');
        $orders->assertOk()
            ->assertJsonPath('data.data.0.conversation.unread_count', 0);

        $topicId = $orders->json('data.data.0.conversation.topic_id');
        $this->assertNotNull($topicId);
        $this->assertDatabaseHas('topics', [
            'id' => $topicId,
            'order_id' => $order->id,
            'user_id' => $user->id,
        ]);

        $this->getJson('/api/v1/topics')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.title', 'Обычный вопрос');
    }

    public function test_admin_message_is_clickable_context_and_notifies_by_email(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'email' => 'buyer@example.com',
            'first_name' => 'Майя',
            'last_name' => 'Чёрная',
        ]);

        Sanctum::actingAs($user);
        $topicId = $this->getJson('/api/v1/orders')->json('data.data.0.conversation.topic_id');

        $sentAt = now()->subMinute();
        Message::factory()->create([
            'user_id' => $admin->id,
            'topic_id' => $topicId,
            'content' => 'Ваш заказ отправлен. Трек 800123. Лекция: https://example.com/lesson',
            'created_at' => $sentAt,
            'updated_at' => $sentAt,
        ]);

        Mail::assertSent(OrderMessageMail::class, function (OrderMessageMail $mail): bool {
            return $mail->hasTo('buyer@example.com')
                && $mail->messageText === 'Ваш заказ отправлен. Трек 800123. Лекция: https://example.com/lesson'
                && str_contains($mail->ordersUrl, '/profile/orders');
        });

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/topics/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_messages_count', 0);

        $this->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('data.data.0.conversation.unread_count', 1);

        $this->getJson('/api/v1/topics/'.$topicId)
            ->assertOk()
            ->assertJsonPath('data.messages.0.content', 'Ваш заказ отправлен. Трек 800123. Лекция: https://example.com/lesson');

        $this->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('data.data.0.conversation.unread_count', 0);

        $this->postJson('/api/v1/topics/'.$topicId.'/messages', [
            'content' => 'Спасибо, получила',
        ])->assertCreated();

        $loaded = Order::query()->withUnreadCustomerReplies()->findOrFail($order->id);
        $this->assertSame(1, (int) $loaded->customer_replies_count);

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/topics/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_messages_count', 0);

        $stranger = User::factory()->create();
        Sanctum::actingAs($stranger);
        $this->getJson('/api/v1/topics/'.$topicId)->assertNotFound();
    }

    public function test_guest_order_has_no_conversation(): void
    {
        $order = Order::factory()->create([
            'user_id' => null,
            'email' => 'guest@example.com',
        ]);

        app(OrderConversationService::class)->ensure($order);

        $this->assertDatabaseMissing('topics', [
            'order_id' => $order->id,
        ]);
    }

    public function test_checkout_opens_conversation_for_signed_in_customer(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['exclude_from_shipping' => true]);
        $product = Product::factory()->create(['price' => 100]);
        $product->categories()->attach($category->id);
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
            'delivery_type' => 'PostOffice',
            'address' => 'Краснодар, ул. Красная, 1',
        ]);

        $response->assertCreated();
        $orderId = $response->json('data.id');
        $this->assertDatabaseHas('topics', [
            'order_id' => $orderId,
            'user_id' => $user->id,
        ]);
        $response->assertJsonPath('data.conversation.topic_id', Topic::query()->where('order_id', $orderId)->value('id'));
    }
}
