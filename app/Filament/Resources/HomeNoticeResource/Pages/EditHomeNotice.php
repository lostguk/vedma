<?php

declare(strict_types=1);

namespace App\Filament\Resources\HomeNoticeResource\Pages;

use App\Filament\Resources\HomeNoticeResource;
use Filament\Resources\Pages\EditRecord;

final class EditHomeNotice extends EditRecord
{
    protected static string $resource = HomeNoticeResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
