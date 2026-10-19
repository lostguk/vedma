<?php

declare(strict_types=1);

use App\Support\MessageText;
use Tests\TestCase;

uses(TestCase::class);

it('turns urls into links and escapes html', function (): void {
    $html = MessageText::toHtml("Трек 123.\nИнструкция: https://example.com/lesson.");

    expect($html)->toContain('Трек 123.')
        ->toContain('<br>')
        ->toContain('<a href="https://example.com/lesson" target="_blank" rel="noopener noreferrer">https://example.com/lesson</a>.')
        ->and(MessageText::toHtml('<script>alert(1)</script> https://example.com'))->not->toContain('<script>');
});
