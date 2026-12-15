<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OrderResource\Pages;
use App\Filament\Resources\OrderResource\RelationManagers;
use App\Models\Order;
use App\Repositories\MessageRepository;
use App\Services\ProductStockService;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationGroup = 'Каталог';

    protected static ?string $navigationLabel = 'Заказы';

    protected static ?string $modelLabel = 'заказ';

    protected static ?string $pluralModelLabel = 'заказы';

    public static function getNavigationBadge(): ?string
    {
        $count = app(MessageRepository::class)->countUnreadOrderRepliesForAdmin();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withUnreadCustomerReplies();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Пользователь')
                    ->schema([
                        Select::make('user_id')
                            ->label('Пользователь')
                            ->relationship('user', 'email')
                            ->searchable()
                            ->nullable()
                            ->disabled(),
                    ])->columns(1),
                Section::make('Данные пользователя')
                    ->schema([
                        TextInput::make('first_name')->label('Имя')->required(),
                        TextInput::make('last_name')->label('Фамилия')->required(),
                        TextInput::make('middle_name')->label('Отчество'),
                        TextInput::make('email')->label('Email')->email()->required(),
                        TextInput::make('phone')->label('Телефон'),
                    ])->columns(2),
                Section::make('Адрес доставки')
                    ->schema([
                        TextInput::make('address')->label('Адрес'),
                    ])->columns(2),
                Section::make('Доставка')
                    ->schema([
                        Select::make('delivery_type')
                            ->label('Тип доставки')
                            ->options([
                                'Cdek' => 'CDEK',
                                'PostOffice' => 'Почта',
                            ])->nullable(),
                        Placeholder::make('delivery_price_label')
                            ->label('Стоимость доставки')
                            ->content(static fn (?Order $record): string => self::deliveryPriceLabel($record?->delivery_price)),
                        Select::make('delivery_status')
                            ->label('Статус доставки')
                            ->options([
                                'pending' => 'Ожидает',
                                'shipped' => 'Отправлен',
                                'delivered' => 'Доставлен',
                            ])->nullable(),
                        //                        Textarea::make('delivery_data')->label('Данные доставки')->nullable(),
                    ])->columns(2),
                Section::make('Детали заказа')
                    ->schema([
                        Select::make('promo_code_id')
                            ->label('Промокод')
                            ->relationship('promoCode', 'code')
                            ->searchable()
                            ->nullable()
                            ->disabled(),
                        TextInput::make('total_price_without_discount')->label('Сумма без скидки')->numeric()->disabled(),
                        TextInput::make('total_price')->label('Сумма со скидкой')->numeric()->disabled(),
                        Select::make('status')
                            ->label('Статус оплаты')
                            ->options([
                                'new' => 'Новый',
                                'payment_pending' => 'Ожидает оплату',
                                'payment_failed' => 'Ошибка оплаты',
                                'paid' => 'Оплачен',
                                'refunded' => 'Возврат',
                                'cancelled' => 'Отменён',
                            ])->required()
                            ->disabled(),
                        Select::make('payment_type')
                            ->label('Тип оплаты')
                            ->options([
                                'card' => 'Карта',
                                'cash' => 'Наличные',
                                'online' => 'Онлайн',
                            ])->nullable()
                            ->disabled(),
                        DateTimePicker::make('paid_at')->label('Оплачен в')->nullable()->disabled(),
                        Placeholder::make('stock_released_at')
                            ->label('Склад возвращён')
                            ->content(static function (?Order $record): string {
                                if ($record?->stock_released_at === null) {
                                    return 'Нет — остаток удерживается заказом';
                                }

                                return $record->stock_released_at->format('d.m.Y H:i');
                            }),
                        Textarea::make('comment')->label('Комментарий'),
                    ])->columns(2),
                Section::make('Оплата')
                    ->schema([
                        Placeholder::make('payment_status')
                            ->label('Статус платежа')
                            ->content(static function (?Order $record): string {
                                $payment = $record?->payments()->latest('id')->first();

                                return match ($payment?->status) {
                                    'created' => 'Создан',
                                    'registered' => 'Зарегистрирован',
                                    'pending' => 'В ожидании',
                                    'paid' => 'Оплачен',
                                    'failed' => 'Ошибка',
                                    'refunded' => 'Возврат',
                                    default => '—',
                                };
                            }),
                        Placeholder::make('payment_id')
                            ->label('ID платежа')
                            ->content(static fn (?Order $record): string => (string) ($record?->payments()->latest('id')->value('public_id') ?? '—')),
                        Placeholder::make('payment_url')
                            ->label('Ссылка на оплату')
                            ->content(static fn (?Order $record): string => (string) ($record?->payments()->latest('id')->value('payment_url') ?? '—')),
                        Placeholder::make('payment_paid_at')
                            ->label('Оплачен в')
                            ->content(static fn (?Order $record): string => (string) ($record?->payments()->latest('id')->value('paid_at') ?? '—')),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable()->grow(false),
                Tables\Columns\TextColumn::make('user.id')
                    ->label('ID польз.')
                    ->tooltip('ID пользователя')
                    ->sortable()
                    ->grow(false)
                    ->width('5.5rem'),
                Tables\Columns\TextColumn::make('customer_replies_count')
                    ->label('Сообщ.')
                    ->tooltip('Новые сообщения')
                    ->badge()
                    ->color(static fn ($state): string => (int) $state > 0 ? 'warning' : 'gray')
                    ->sortable()
                    ->grow(false)
                    ->width('5rem'),
                Tables\Columns\TextColumn::make('full_name')
                    ->label('ФИО')
                    ->state(static function (Order $record): string {
                        return collect([$record->last_name, $record->first_name, $record->middle_name])
                            ->map(static fn (?string $part): string => trim((string) $part))
                            ->filter()
                            ->implode(' ');
                    })
                    ->searchable(['last_name', 'first_name', 'middle_name']),
                Tables\Columns\TextColumn::make('email')->label('Email')->searchable(),
                Tables\Columns\TextColumn::make('total_price_without_discount')->label('Без скидки')->money('RUB')->sortable(),
                Tables\Columns\TextColumn::make('total_price')->label('Со скидкой')->money('RUB')->sortable(),
                Tables\Columns\TextColumn::make('delivery_price')
                    ->label('Доставка')
                    ->state(static fn (Order $record): string => self::deliveryPriceLabel($record->delivery_price)),
                Tables\Columns\TextColumn::make('status')
                    ->label('Статус оплаты')
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => match ($state) {
                        'new' => 'Новый',
                        'payment_pending' => 'Ожидает оплату',
                        'payment_failed' => 'Ошибка оплаты',
                        'paid' => 'Оплачен',
                        'refunded' => 'Возврат',
                        'cancelled' => 'Отменён',
                        default => $state,
                    })
                    ->color(static fn (string $state): string => match ($state) {
                        'new' => 'gray',
                        'payment_pending' => 'warning',
                        'payment_failed' => 'danger',
                        'paid' => 'success',
                        'refunded' => 'info',
                        'cancelled' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\SelectColumn::make('delivery_status')
                    ->label('Статус доставки')
                    ->options([
                        'pending' => 'Ожидает',
                        'shipped' => 'Отправлен',
                        'delivered' => 'Доставлен',
                    ])
                    ->sortable(),
                Tables\Columns\TextColumn::make('created_at')->label('Создан')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Статус оплаты')
                    ->options([
                        'new' => 'Новый',
                        'payment_pending' => 'Ожидает оплату',
                        'payment_failed' => 'Ошибка оплаты',
                        'paid' => 'Оплачен',
                        'refunded' => 'Возврат',
                        'cancelled' => 'Отменён',
                    ]),
                Tables\Filters\SelectFilter::make('delivery_status')
                    ->label('Статус доставки')
                    ->options([
                        'pending' => 'Ожидает',
                        'shipped' => 'Отправлен',
                        'delivered' => 'Доставлен',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('cancelAndReleaseStock')
                    ->label('Вернуть на склад')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Отменить заказ и вернуть товары на склад?')
                    ->modalDescription('Заказ получит статус «Отменён». Повторно оплатить его будет нельзя. Если в банке ещё висит сессия оплаты — сначала нажмите «Проверить оплату».')
                    ->visible(fn (Order $record): bool => $record->canCancelAndReleaseStock())
                    ->action(function (Order $record): void {
                        try {
                            app(ProductStockService::class)->cancelAndRelease($record);
                        } catch (RuntimeException $exception) {
                            Notification::make()
                                ->title('Не удалось вернуть склад')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Заказ отменён, остатки возвращены')
                            ->success()
                            ->send();
                    }),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function deliveryPriceLabel(mixed $price): string
    {
        if ($price === null || $price === '') {
            return 'Не требуется';
        }

        if ((int) $price === 0) {
            return 'Бесплатно';
        }

        return number_format((int) $price, 0, ',', ' ').' ₽';
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ItemsRelationManager::class,
            RelationManagers\PaymentsRelationManager::class,
            RelationManagers\OrderMessagesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'create' => Pages\CreateOrder::route('/create'),
            'edit' => Pages\EditOrder::route('/{record}/edit'),
        ];
    }
}
