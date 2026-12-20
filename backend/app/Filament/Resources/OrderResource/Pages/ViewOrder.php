<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Domain\DomainError;
use App\Domain\OrderStateMachine;
use App\Enums\PaymentStatus;
use App\Enums\ProcessingStatus as S;
use App\Filament\Actions\ResetDemoAction;
use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use App\Support\Ru;
use Database\Seeders\DemoSeeder;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string
    {
        return 'Заявка №'.$this->record->number;
    }

    public function getSubheading(): ?string
    {
        $n = $this->record->demo_scenario;

        return $n ? 'Демо-сценарий '.$n.': '.(DemoSeeder::titles()[$n] ?? '') : null;
    }

    protected function getHeaderActions(): array
    {
        /** @var Order $order */
        $order = $this->record;
        $actions = [];

        // Переходы, которые менеджер делает вручную. Остальные статусы
        // (нужно решение, предложение готово, подтверждено) выставляются по позициям и действиям покупателя.
        $manual = [
            S::Matching->value => ['Начать подбор', 'heroicon-o-magnifying-glass'],
            S::Assembling->value => ['Начать сборку', 'heroicon-o-cube'],
            S::Shipped->value => ['Отметить отгрузку', 'heroicon-o-truck'],
            S::Completed->value => ['Закрыть заявку', 'heroicon-o-check-badge'],
        ];
        foreach (OrderStateMachine::next($order->processing_status) as $to) {
            if (! isset($manual[$to->value])) {
                continue;
            }
            if ($to === S::Matching && $order->processing_status !== S::Received) {
                continue;
            }
            [$label, $icon] = $manual[$to->value];
            $actions[] = Actions\Action::make('to_'.$to->value)->label($label)->icon($icon)
                ->requiresConfirmation()
                ->action(fn () => $this->run(fn (OrderService $s) => $s->transition($order, $to), 'Статус обновлён'));
        }

        if ($order->processing_status->isConfirmed() && $order->payment_status !== PaymentStatus::Refunded) {
            $actions[] = Actions\Action::make('payment')->label('Отметить оплату')->icon('heroicon-o-banknotes')
                ->color('success')
                ->form([
                    Forms\Components\TextInput::make('paid')->label('Получено всего, ₽')->required()
                        ->numeric()->minValue(0)->step('0.01')
                        ->default(fn () => number_format($order->paid_kopecks / 100, 2, '.', ''))
                        ->helperText('Итог к оплате: '.Ru::money($order->pricedTotalKopecks())),
                ])
                ->action(fn (array $data) => $this->run(
                    fn (OrderService $s) => $s->setPaid($order, (int) round(((float) $data['paid']) * 100)),
                    'Оплата отмечена'
                ));
        }

        if (in_array($order->processing_status, [S::Confirmed, S::Assembling], true)) {
            $blocked = app(OrderService::class)->rollbackBlockedReason($order);
            $actions[] = Actions\Action::make('rollback')->label('Вернуть на подтверждение')
                ->icon('heroicon-o-arrow-uturn-left')->color('warning')
                ->disabled($blocked !== null)
                ->tooltip($blocked)
                ->modalHeading('Вернуть заказ на подтверждение?')
                ->modalDescription('Состав снова можно будет менять, счёт станет предварительным (новая версия). Покупатель подтвердит заказ заново; уже полученная оплата зачтётся в новый счёт.')
                ->form([
                    Forms\Components\TextInput::make('reason')->label('Причина — её увидит покупатель')->required()->maxLength(200),
                ])
                ->action(fn (array $data) => $this->run(
                    fn (OrderService $s) => $s->rollbackToOffer($order, $data['reason']),
                    'Заказ возвращён на подтверждение'
                ));
        }

        $more = [];
        if (OrderStateMachine::can($order->processing_status, S::Cancelled) && $order->processing_status !== S::Cancelled) {
            $more[] = Actions\Action::make('cancel')->label('Отменить заявку')->icon('heroicon-o-x-circle')
                ->color('danger')
                ->form([
                    Forms\Components\TextInput::make('reason')->label('Причина — её увидит покупатель')->required()->maxLength(200),
                ])
                ->action(fn (array $data) => $this->run(
                    fn (OrderService $s) => $s->transition($order, S::Cancelled, $data['reason']),
                    'Заявка отменена'
                ));
        }

        if ($order->processing_status === S::Cancelled) {
            $back = $order->status_before_cancel ?? S::Matching;
            $actions[] = Actions\Action::make('restore')->label('Восстановить заявку')->icon('heroicon-o-arrow-uturn-left')
                ->requiresConfirmation()
                ->modalHeading('Восстановить заявку?')
                ->modalDescription("Заявка вернётся в статус «{$back->label()}». Покупатель увидит это в истории.")
                ->action(fn () => $this->run(fn (OrderService $s) => $s->restore($order), 'Заявка восстановлена'));
        }

        // Второстепенное — в меню «Ещё», чтобы шапка не переполнялась.
        $more[] = Actions\EditAction::make()->label('Контакты менеджера')->icon('heroicon-o-user')->color('gray');
        $more[] = Actions\Action::make('buyer')->label('Кабинет покупателя')->color('gray')
            ->icon('heroicon-o-arrow-top-right-on-square')->url($order->buyerUrl(), true);
        $more[] = ResetDemoAction::make();

        $actions[] = Actions\ActionGroup::make($more)
            ->label('Ещё')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray');

        return $actions;
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $fn(app(OrderService::class));
            Notification::make()->title($ok)->success()->send();
        } catch (DomainError $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
        $this->redirect($this->getResource()::getUrl('view', ['record' => $this->record]));
    }
}
