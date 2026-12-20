<?php

namespace App\Filament\Resources\OrderResource\RelationManagers;

use App\Domain\DomainError;
use App\Enums\ItemStatus;
use App\Enums\ProcessingStatus as S;
use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\OrderService;
use App\Support\Ru;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Позиции';

    protected static ?string $modelLabel = 'позиция';

    public function isReadOnly(): bool
    {
        return false;
    }

    private function editable(): bool
    {
        /** @var Order $order */
        $order = $this->getOwnerRecord();

        return $order->processing_status === S::Received || $order->processing_status->allowsItemDecisions();
    }

    public function form(Form $form): Form
    {
        $offer = fn (Get $get) => in_array($get('status'), [ItemStatus::Matched->value, ItemStatus::AnalogOffered->value], true);

        return $form->columns(2)->schema([
            Forms\Components\Placeholder::make('client')->label('В заявке покупателя')->columnSpanFull()
                ->content(fn (?OrderItem $record) => $record ? "{$record->position}. {$record->client_name} — {$record->quantity} {$record->unit}" : ''),
            Forms\Components\Select::make('status')->label('Статус')->required()->live()
                ->options(ItemStatus::managerOptions())
                ->helperText('«Не удалось подобрать» и «Предлагаем замену» попросят покупателя принять решение.'),
            Forms\Components\Toggle::make('is_analog')->label('Это замена (аналог)')->inline(false)
                ->visible($offer),
            Forms\Components\TextInput::make('supplier_name')->label('Товар поставщика')->columnSpanFull()
                ->maxLength(500)->required($offer)->visible($offer),
            Forms\Components\TextInput::make('supplier_sku')->label('Артикул')->maxLength(64)->visible($offer),
            Forms\Components\TextInput::make('price_rub')->label('Цена за единицу, ₽')->numeric()->minValue(0)->step('0.01')
                ->required($offer)->visible($offer)
                ->formatStateUsing(fn (?OrderItem $record) => $record?->unit_price_kopecks !== null
                    ? number_format($record->unit_price_kopecks / 100, 2, '.', '') : null),
            Forms\Components\TextInput::make('shipping_eta')->label('Срок отгрузки')->maxLength(255)
                ->placeholder('2-3 рабочих дня после оплаты')->visible($offer),
            Forms\Components\Textarea::make('manager_note')->label('Пояснение для покупателя')->columnSpanFull()
                ->rows(2)->maxLength(1000),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('client_name')
            ->defaultSort('position')
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('position')->label('№')->width('3rem'),
                Tables\Columns\TextColumn::make('client_name')->label('В заявке покупателя')->wrap()
                    ->description(fn (OrderItem $r) => $r->quantity.' '.$r->unit),
                Tables\Columns\TextColumn::make('supplier_name')->label('Подобрано')->wrap()->placeholder('—')
                    ->description(fn (OrderItem $r) => trim(($r->supplier_sku ?? '').($r->is_analog ? ' · замена' : ''))),
                Tables\Columns\TextColumn::make('status')->label('Статус')->badge()
                    ->formatStateUsing(fn (ItemStatus $state) => $state->label())
                    ->color(fn (ItemStatus $state) => match ($state) {
                        ItemStatus::Matched => 'success',
                        ItemStatus::Pending => 'info',
                        ItemStatus::Excluded => 'gray',
                        default => 'warning',
                    }),
                Tables\Columns\TextColumn::make('unit_price_kopecks')->label('Цена')->alignEnd()
                    ->formatStateUsing(fn (?int $state) => $state === null ? '—' : Ru::money($state))->placeholder('—'),
                Tables\Columns\TextColumn::make('line_total_kopecks')->label('Сумма')->alignEnd()
                    ->formatStateUsing(fn (?int $state) => $state === null ? '—' : Ru::money($state))->placeholder('—'),
                Tables\Columns\TextColumn::make('shipping_eta')->label('Срок отгрузки')->wrap()->placeholder('—')
                    ->formatStateUsing(fn (?string $state) => Ru::eta($state))->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->label(fn (OrderItem $r) => $r->status === ItemStatus::Matched ? 'Изменить' : 'Подобрать')
                    ->visible(fn (OrderItem $r) => $this->editable() && $r->status !== ItemStatus::Excluded)
                    ->using(fn (Model $record, array $data) => $this->saveItem($record, $data)),
                Tables\Actions\Action::make('reopen')->label('Вернуть на решение')
                    ->icon('heroicon-o-arrow-uturn-left')->color('warning')
                    ->tooltip('Покупатель снова увидит замену и должен будет согласиться или убрать позицию')
                    ->visible(fn (OrderItem $r) => app(OrderService::class)->canReopenAnalog($this->getOwnerRecord(), $r))
                    ->requiresConfirmation()
                    ->modalHeading(fn (OrderItem $r) => "Вернуть замену в позиции {$r->position} на решение покупателя?")
                    ->modalDescription(fn () => in_array($this->getOwnerRecord()->processing_status, [S::Confirmed, S::Assembling], true)
                        ? 'Заказ уже подтверждён: он вернётся на подтверждение, счёт станет предварительным, полученная оплата зачтётся. Позиция снова станет «Предлагаем замену», покупатель решит заново.'
                        : 'Позиция снова станет «Предлагаем замену», заявка — «Нужно решение покупателя», счёт выпустится новой версией.')
                    ->form(fn () => in_array($this->getOwnerRecord()->processing_status, [S::Confirmed, S::Assembling], true) ? [
                        Forms\Components\TextInput::make('reason')->label('Причина — её увидит покупатель')->required()->maxLength(200),
                    ] : [])
                    ->action(function (OrderItem $r, array $data) {
                        try {
                            app(OrderService::class)->reopenAnalog($this->getOwnerRecord(), $r, $data['reason'] ?? null);
                            Notification::make()->title('Замена возвращена на решение покупателя')->success()->send();
                        } catch (DomainError $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                        $this->redirect(OrderResource::getUrl('view', ['record' => $this->getOwnerRecord()]));
                    }),
            ])
            ->headerActions([])
            ->bulkActions([]);
    }

    private function saveItem(OrderItem $item, array $data): OrderItem
    {
        /** @var Order $order */
        $order = $this->getOwnerRecord();
        $service = app(OrderService::class);
        $status = ItemStatus::from($data['status']);
        $hasOffer = in_array($status, [ItemStatus::Matched, ItemStatus::AnalogOffered], true);

        try {
            if ($order->processing_status === S::Received) {
                $order = $service->transition($order, S::Matching);
            }

            $item->fill([
                'status' => $status,
                'is_analog' => $hasOffer ? (bool) ($data['is_analog'] ?? false) || $status === ItemStatus::AnalogOffered : false,
                'supplier_name' => $hasOffer ? $data['supplier_name'] : null,
                'supplier_sku' => $hasOffer ? ($data['supplier_sku'] ?? null) : null,
                'unit_price_kopecks' => $hasOffer ? (int) round(((float) $data['price_rub']) * 100) : null,
                'shipping_eta' => $hasOffer ? ($data['shipping_eta'] ?? null) : null,
                'manager_note' => $data['manager_note'] ?? null,
            ]);
            $changed = $item->isDirty();
            $item->save();

            if ($changed) {
                $note = match ($status) {
                    ItemStatus::Matched => "Подобрали позицию {$item->position}: {$item->supplier_name}",
                    ItemStatus::AnalogOffered => "Для позиции {$item->position} предложили замену: {$item->supplier_name}",
                    ItemStatus::NotFound => "Позицию {$item->position} не удалось найти у поставщиков",
                    ItemStatus::Pending => "Позиция {$item->position} снова в подборе",
                    default => null,
                };
                $service->itemsChanged($order->fresh(), $note);
            }
        } catch (DomainError $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }

        return $item;
    }

    protected function getTableHeading(): ?string
    {
        return $this->editable() ? 'Позиции' : 'Позиции (состав зафиксирован покупателем)';
    }
}
