<?php

declare(strict_types=1);

namespace App\Filament\Resources\HomeNoticeResource\Pages;

use App\Filament\Resources\HomeNoticeResource;
use Filament\Resources\Pages\ListRecords;

final class ListHomeNotices extends ListRecords
{
    protected static string $resource = HomeNoticeResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
