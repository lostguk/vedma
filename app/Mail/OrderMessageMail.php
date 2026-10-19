<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class OrderMessageMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $orderId,
        public string $customerName,
        public string $messageText,
        public string $ordersUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Сообщение по заказу №'.$this->orderId,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.orders.message',
        );
    }
}
