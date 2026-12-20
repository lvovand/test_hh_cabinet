<?php

namespace App\Filament\Resources;

use App\Enums\ItemStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProcessingStatus;
use App\Filament\Resources\OrderResource\Pages;
use App\Filament\Resources\OrderResource\RelationManagers;
use App\Models\Order;
use App\Support\Ru;
use Database\Seeders\DemoSeeder;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $modelLabel = 'заявка';

    protected static ?string $pluralModelLabel = 'Заявки';

    protected static ?string $recordTitleAttribute = 'number';

    public static function processingColor(ProcessingStatus $s): string
    {
        return match ($s) {
            ProcessingStatus::NeedsDecision, ProcessingStatus::OfferReady => 'warning',
            ProcessingStatus::Cancelled => 'gray',
            ProcessingStatus::Shipped, ProcessingStatus::Completed => 'success',
            default => 'info',
        };
    }

    public static function paymentColor(PaymentStatus $s): string
    {
        return match ($s) {
            PaymentStatus::Paid => 'success',
            PaymentStatus::Awaiting, PaymentStatus::Partial => 'warning',
            default => 'gray',
        };
    }

    public static function form(Form $form): Form
    {
        // Статусы здесь не редактируются: только кнопками-действиями через OrderService.
        return $form->schema([
            Forms\Components\Section::make('Менеджер заявки')->columns(3)->schema([
                Forms\Components\TextInput::make('manager_name')->label('Имя')->maxLength(255),
                Forms\Components\TextInput::make('manager_phone')->label('Телефон')->maxLength(255),
                Forms\Components\TextInput::make('manager_email')->label('E-mail')->email()->maxLength(255),
            ]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->columns(4)->schema([
                Infolists\Components\TextEntry::make('processing_status')->label('Обработка')->badge()
                    ->formatStateUsing(fn (ProcessingStatus $state) => $state->label())
                    ->color(fn (ProcessingStatus $state) => self::processingColor($state)),
                Infolists\Components\TextEntry::make('payment_status')->label('Оплата')->badge()
                    ->formatStateUsing(fn (PaymentStatus $state) => $state->label())
                    ->color(fn (PaymentStatus $state) => self::paymentColor($state)),
                Infolists\Components\TextEntry::make('total')->label('Итог по подобранным')
                    ->state(fn (Order $r) => Ru::money($r->pricedTotalKopecks())),
                Infolists\Components\TextEntry::make('paid')->label('Оплачено')
                    ->state(fn (Order $r) => Ru::money($r->paid_kopecks)),
                Infolists\Components\TextEntry::make('payer.name')->label('Плательщик'),
                Infolists\Components\TextEntry::make('payer.inn')->label('ИНН'),
                Infolists\Components\TextEntry::make('cancel_reason')->label('Причина отмены')->placeholder('—'),
                Infolists\Components\TextEntry::make('buyer_link')->label('Кабинет покупателя')
                    ->state(fn (Order $r) => $r->buyerUrl())->url(fn (Order $r) => $r->buyerUrl(), true)
                    ->copyable()->limit(40),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('demo_scenario')
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('№')->searchable(),
                Tables\Columns\TextColumn::make('demo_scenario')->label('Демо-сценарий')
                    ->formatStateUsing(fn (?int $state) => $state ? $state.'. '.(DemoSeeder::titles()[$state] ?? '') : '—'),
                Tables\Columns\TextColumn::make('payer.name')->label('Плательщик')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('processing_status')->label('Обработка')->badge()
                    ->formatStateUsing(fn (ProcessingStatus $state) => $state->label())
                    ->color(fn (ProcessingStatus $state) => self::processingColor($state)),
                Tables\Columns\TextColumn::make('payment_status')->label('Оплата')->badge()
                    ->formatStateUsing(fn (PaymentStatus $state) => $state->label())
                    ->color(fn (PaymentStatus $state) => self::paymentColor($state)),
                Tables\Columns\TextColumn::make('matched')->label('С ценой')
                    ->state(fn (Order $r) => $r->items->where('status', ItemStatus::Matched)->count().' из '.$r->items->count()),
                Tables\Columns\TextColumn::make('total')->label('Итог')->alignEnd()
                    ->state(fn (Order $r) => Ru::money($r->pricedTotalKopecks())),
                Tables\Columns\TextColumn::make('updated_at')->label('Изменена')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('processing_status')->label('Обработка')->options(ProcessingStatus::options()),
                Tables\Filters\SelectFilter::make('payment_status')->label('Оплата')->options(PaymentStatus::options()),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Открыть'),
                Tables\Actions\Action::make('buyer')->label('Кабинет')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Order $r) => $r->buyerUrl(), true),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['items', 'payer']));
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ItemsRelationManager::class,
            RelationManagers\EventsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'view' => Pages\ViewOrder::route('/{record}'),
            'edit' => Pages\EditOrder::route('/{record}/edit'),
        ];
    }

    public static function canCreate(): bool
    {
        // Заявки приходят из учётной системы (в демо — из сидера).
        return false;
    }
}
