<?php

declare(strict_types=1);

use App\Models\HomeNotice;
use App\Models\HomePageContent;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows an active home notice under the slider data', function (): void {
    HomePageContent::factory()->create();
    HomeNotice::query()->delete();
    HomeNotice::query()->create([
        'is_active' => true,
        'text' => 'Внимание, время отправления увеличено',
    ]);

    $this->getJson(route('api.v1.home.show'))
        ->assertSuccessful()
        ->assertJsonPath('data.notice.text', 'Внимание, время отправления увеличено');
});

it('hides the home notice when it is switched off or empty', function (): void {
    HomePageContent::factory()->create();
    HomeNotice::query()->delete();
    HomeNotice::query()->create([
        'is_active' => false,
        'text' => 'Скрытый текст',
    ]);

    $this->getJson(route('api.v1.home.show'))
        ->assertSuccessful()
        ->assertJsonPath('data.notice', null);

    HomeNotice::query()->update([
        'is_active' => true,
        'text' => '   ',
    ]);

    $this->getJson(route('api.v1.home.show'))
        ->assertSuccessful()
        ->assertJsonPath('data.notice', null);
});
