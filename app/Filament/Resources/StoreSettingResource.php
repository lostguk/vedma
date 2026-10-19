<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\StoreSettingResource\Pages;
use App\Models\StoreSetting;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class StoreSettingResource extends Resource
{
    protected static ?string $model = StoreSetting::class;

    protected static ?string $navigationIcon = 'heroicon-o-information-circle';

    protected static ?string $navigationGroup = 'Контент';

    protected static ?string $navigationLabel = 'Пояснение в карточке товара';

    protected static ?string $modelLabel = 'пояснение';

    protected static ?string $pluralModelLabel = 'пояснение в карточке товара';

    protected static ?int $navigationSort = 4;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Текст для всех товаров')
                    ->description('Серый блок в карточке каждого товара, под названием. Один текст на весь магазин. Оставьте поле пустым, чтобы блок скрылся.')
                    ->schema([
                        Forms\Components\Textarea::make('product_disclaimer')
                            ->label('Текст')
                            ->rows(8)
                            ->maxLength(2000)
                            ->placeholder('Все изделия мастерской…')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('product_disclaimer')
                    ->label('Текст')
                    ->limit(100)
                    ->placeholder('Не заполнено'),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Обновлено')
                    ->dateTime('d.m.Y H:i'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStoreSettings::route('/'),
            'edit' => Pages\EditStoreSetting::route('/{record}/edit'),
        ];
    }
}
