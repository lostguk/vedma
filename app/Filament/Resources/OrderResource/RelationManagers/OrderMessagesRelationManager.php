<?php

declare(strict_types=1);

namespace App\Filament\Resources\OrderResource\RelationManagers;

use App\Models\Message;
use App\Models\Order;
use App\Models\Topic;
use App\Models\User;
use App\Services\TopicService;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class OrderMessagesRelationManager extends RelationManager
{
    protected static string $relationship = 'messages';

    protected static ?string $title = 'Переписка с покупателем';

    protected static ?string $modelLabel = 'сообщение';

    protected static ?string $pluralModelLabel = 'сообщения';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Order && $ownerRecord->user_id !== null;
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        if (! $ownerRecord instanceof Order) {
            return null;
        }

        $topic = $ownerRecord->topic;
        $admin = Filament::auth()->user();
        if (! $topic instanceof Topic || ! $admin instanceof User) {
            return null;
        }

        $count = $topic->getUnreadMessagesCountFor($admin);

        return $count > 0 ? (string) $count : null;
    }

    public function mount(): void
    {
        $order = $this->getOwnerRecord();
        $admin = Filament::auth()->user();
        if (! $order instanceof Order || ! $admin instanceof User) {
            return;
        }

        $topic = $order->topic;
        if (! $topic instanceof Topic) {
            return;
        }

        app(TopicService::class)->markTopicAsRead($topic, $admin);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Textarea::make('content')
                    ->label('Сообщение')
                    ->required()
                    ->rows(6)
                    ->helperText('Ссылку можно вставить как есть: покупатель сможет на неё нажать. Письмо уйдёт на почту из заказа.')
                    ->columnSpanFull(),
                SpatieMediaLibraryFileUpload::make('attachments')
                    ->label('Файлы')
                    ->collection(Message::ATTACHMENTS_COLLECTION)
                    ->multiple()
                    ->disk('public')
                    ->directory('message_attachments')
                    ->visibility('public')
                    ->maxSize(5120)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('content')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Когда')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.email')
                    ->label('Кто')
                    ->formatStateUsing(function (?string $state, Message $record): string {
                        if ($record->user?->is_admin) {
                            return 'Магазин';
                        }

                        return $state ?: 'Покупатель';
                    }),
                Tables\Columns\TextColumn::make('content')
                    ->label('Текст')
                    ->wrap()
                    ->limit(180),
                SpatieMediaLibraryImageColumn::make('attachments')
                    ->label('Файлы')
                    ->collection(Message::ATTACHMENTS_COLLECTION)
                    ->circular()
                    ->stacked()
                    ->limit(3),
            ])
            ->defaultSort('created_at', 'asc')
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->label('Написать покупателю')
                    ->modalHeading('Сообщение по заказу')
                    ->mutateFormDataUsing(function (array $data): array {
                        $admin = User::query()->firstWhere('email', 'admin@admin.ru')
                            ?? Filament::auth()->user();

                        $data['user_id'] = $admin?->id;

                        return $data;
                    }),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->emptyStateHeading('Сообщений пока нет')
            ->emptyStateDescription('Напишите трек, ссылку на лекцию или инструкцию. Покупатель увидит это в заказе.');
    }
}
