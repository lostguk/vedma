<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\HomeNoticeResource\Pages;
use App\Models\HomeNotice;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class HomeNoticeResource extends Resource
{
    protected static ?string $model = HomeNotice::class;

    protected static ?string $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationGroup = 'Контент';

    protected static ?string $navigationLabel = 'Объявление на главной';

    protected static ?string $modelLabel = 'объявление';

    protected static ?string $pluralModelLabel = 'объявление на главной';

    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Полоска под слайдером')
                    ->description('Короткий текст на главной, сразу под большим слайдером. На компьютере полоска около 3–4 см. Выключите, когда предупреждение больше не нужно: текст сохранится.')
                    ->schema([
                        Forms\Components\Toggle::make('is_active')
                            ->label('Показывать на главной')
                            ->default(false),
                        Forms\Components\Textarea::make('text')
                            ->label('Текст')
                            ->rows(4)
                            ->maxLength(400)
                            ->placeholder('Внимание, в связи с акцией время отправления заказов увеличено')
                            ->helperText('Две-три строки. Можно перенести строку.')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('text')
                    ->label('Текст')
                    ->limit(80)
                    ->placeholder('Текст не задан'),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('На сайте')
                    ->boolean(),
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
            'index' => Pages\ListHomeNotices::route('/'),
            'edit' => Pages\EditHomeNotice::route('/{record}/edit'),
        ];
    }
}
