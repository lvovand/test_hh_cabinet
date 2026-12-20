<?php

namespace App\Services;

use App\Domain\DomainError;
use App\Domain\OrderStateMachine;
use App\Enums\ItemDecision;
use App\Enums\ItemStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProcessingStatus as S;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Ru;
use Illuminate\Support\Facades\DB;

/**
 * Все изменения заявки идут через этот сервис: решения покупателя, действия менеджера,
 * автопересчёт статуса и перевыпуск счёта.
 */
class OrderService
{
    public function __construct(private InvoiceService $invoices) {}

    // ---------- Покупатель ----------

    public function decide(Order $order, OrderItem $item, ItemDecision $decision): Order
    {
        return DB::transaction(function () use ($order, $item, $decision) {
            if (! $order->processing_status->allowsItemDecisions()) {
                throw new DomainError('Состав заявки уже зафиксирован — изменить позицию нельзя. Напишите менеджеру.');
            }
            if (! in_array($decision, $this->allowedDecisions($order, $item), true)) {
                throw new DomainError("Это действие недоступно для позиции {$item->position}.");
            }

            $name = $this->shortName($item);
            switch ($decision) {
                case ItemDecision::Exclude:
                    $item->previous_status = $item->status;
                    $item->status = ItemStatus::Excluded;
                    $title = "Вы убрали из заявки позицию {$item->position}: {$name}";
                    break;
                case ItemDecision::AcceptAnalog:
                    $item->status = ItemStatus::Matched;
                    $title = "Вы согласились на замену в позиции {$item->position}: {$item->supplier_name}";
                    break;
                case ItemDecision::Restore:
                    $item->status = $item->previous_status ?? ItemStatus::Pending;
                    $item->previous_status = null;
                    $title = "Вы вернули в заявку позицию {$item->position}: {$name}";
                    break;
            }
            $item->decided_at = now();
            $item->save();

            $this->log($order, 'item_decision', $title, 'buyer');

            return $this->sync($order);
        });
    }

    public function confirm(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order->load('items');
            if ($reason = $this->confirmBlockedReason($order)) {
                throw new DomainError($reason);
            }
            $totalKopecks = $order->pricedTotalKopecks();
            $order->processing_status = S::Confirmed;
            // Оплата, полученная до отката заказа, зачитывается в новый счёт.
            $order->payment_status = match (true) {
                $order->paid_kopecks === 0 => PaymentStatus::Awaiting,
                $order->paid_kopecks < $totalKopecks => PaymentStatus::Partial,
                default => PaymentStatus::Paid,
            };
            $order->save();

            $total = Ru::money($totalKopecks);
            $this->log($order, 'confirmed', "Вы подтвердили заказ на {$total}", 'buyer');
            $order = $this->sync($order);
            $number = $order->actualInvoice->number;

            if ($order->payment_status === PaymentStatus::Paid) {
                $this->log($order, 'invoice', "Выставлен окончательный счёт {$number}; ранее полученная оплата покрывает его полностью", 'system');

                return $this->transition($order, S::Assembling);
            }
            $this->log($order, 'invoice', $order->payment_status === PaymentStatus::Partial
                ? "Выставлен окончательный счёт {$number}; зачтено ".Ru::money($order->paid_kopecks).', осталось '.Ru::money($totalKopecks - $order->paid_kopecks)
                : "Выставлен окончательный счёт {$number}, ждём оплату", 'system');

            return $order->fresh(['items', 'payer', 'events', 'actualInvoice']);
        });
    }

    // ---------- Менеджер ----------

    public function transition(Order $order, S $to, ?string $reason = null): Order
    {
        return DB::transaction(function () use ($order, $to, $reason) {
            OrderStateMachine::assert($order->processing_status, $to);

            if ($to === S::Cancelled) {
                if (! $reason) {
                    throw new DomainError('Укажите причину отмены.');
                }
                $order->cancel_reason = $reason;
                $order->status_before_cancel = $order->processing_status;
                $order->payment_before_cancel = $order->payment_status;
                if ($order->paid_kopecks > 0) {
                    $order->payment_status = PaymentStatus::Refunded;
                } else {
                    $order->payment_status = PaymentStatus::NotRequired;
                }
            }
            if ($to === S::Confirmed && $order->payment_status === PaymentStatus::NotRequired) {
                $order->payment_status = PaymentStatus::Awaiting;
            }
            if ($to === S::Shipped) {
                $order->shipped_at = now();
            }
            $order->processing_status = $to;
            $order->save();

            $title = match ($to) {
                S::Matching => 'Менеджер начал подбор товаров',
                S::Assembling => 'Начали собирать заказ',
                S::Shipped => 'Заказ отгружен',
                S::Completed => 'Заказ выполнен',
                S::Cancelled => "Заявка отменена. Причина: {$reason}",
                default => 'Статус заявки: '.$to->label(),
            };
            $this->log($order, 'status', $title, 'manager');

            return $this->sync($order, recalc: false);
        });
    }

    /** Менеджер восстанавливает отменённую заявку в статус, из которого её отменили. */
    public function restore(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            if ($order->processing_status !== S::Cancelled) {
                throw new DomainError('Восстановить можно только отменённую заявку.');
            }
            $to = $order->status_before_cancel ?? S::Matching;
            $order->processing_status = $to;
            $order->payment_status = $order->payment_before_cancel
                ?? ($to->isConfirmed() ? PaymentStatus::Awaiting : PaymentStatus::NotRequired);
            $order->cancel_reason = null;
            $order->status_before_cancel = null;
            $order->payment_before_cancel = null;
            $order->save();

            $this->log($order, 'status', 'Заявка восстановлена: '.mb_strtolower($to->label()), 'manager');

            return $this->sync($order);
        });
    }

    /**
     * Откат подтверждённого заказа на этап подтверждения: состав снова можно менять,
     * счёт снова предварительный. Только пока оплата не поступила.
     */
    public function rollbackToOffer(Order $order, string $reason): Order
    {
        return DB::transaction(function () use ($order, $reason) {
            $reason = trim($reason);
            if ($reason === '') {
                throw new DomainError('Укажите причину — её увидит покупатель.');
            }
            if ($blocked = $this->rollbackBlockedReason($order)) {
                throw new DomainError($blocked);
            }
            OrderStateMachine::assert($order->processing_status, S::OfferReady);

            $order->processing_status = S::OfferReady;
            $order->payment_status = PaymentStatus::NotRequired; // полученная сумма (paid_kopecks) сохраняется и зачитывается
            $order->save();

            $this->log($order, 'status', "Менеджер вернул заказ на подтверждение. Причина: {$reason}", 'manager');
            if ($order->paid_kopecks > 0) {
                $this->log($order, 'payment', 'Полученная оплата '.Ru::money($order->paid_kopecks).' будет зачтена в новый счёт', 'system');
            }

            return $this->sync($order);
        });
    }

    public function rollbackBlockedReason(Order $order): ?string
    {
        if (! in_array($order->processing_status, [S::Confirmed, S::Assembling], true)) {
            return 'Вернуть на подтверждение можно подтверждённый заказ до отгрузки.';
        }

        return null;
    }

    /**
     * Менеджер возвращает принятую покупателем замену на повторное решение
     * (например, у поставщика изменились условия). Только до подтверждения заказа.
     */
    public function reopenAnalog(Order $order, OrderItem $item, ?string $reason = null): Order
    {
        return DB::transaction(function () use ($order, $item, $reason) {
            if (! $this->canReopenAnalog($order, $item)) {
                throw new DomainError(in_array($order->processing_status, [S::Confirmed, S::Assembling], true)
                    ? ($this->rollbackBlockedReason($order) ?? "Позицию {$item->position} нельзя вернуть на решение.")
                    : "Позицию {$item->position} нельзя вернуть на решение: состав заказа уже зафиксирован или это не принятая замена.");
            }
            if (in_array($order->processing_status, [S::Confirmed, S::Assembling], true)) {
                $order = $this->rollbackToOffer($order, $reason ?: "пересматриваем замену в позиции {$item->position}");
                $item->refresh();
            }
            $item->status = ItemStatus::AnalogOffered;
            $item->decided_at = null;
            $item->save();

            $this->log($order, 'items', "Менеджер вернул замену в позиции {$item->position} на ваше решение", 'manager');

            return $this->sync($order);
        });
    }

    public function canReopenAnalog(Order $order, OrderItem $item): bool
    {
        $stageOk = $order->processing_status->allowsItemDecisions()
            || $this->rollbackBlockedReason($order) === null; // подтверждён, но не оплачен — откатим

        return $stageOk && $item->status === ItemStatus::Matched && $item->is_analog;
    }

    /** Менеджер вносит полученную сумму оплаты (всего). */
    public function setPaid(Order $order, int $paidKopecks): Order
    {
        return DB::transaction(function () use ($order, $paidKopecks) {
            $order->load('items');
            if (! $order->processing_status->isConfirmed()) {
                throw new DomainError('Оплату можно отметить только после подтверждения заказа покупателем.');
            }
            $total = $order->pricedTotalKopecks();
            $order->paid_kopecks = max(0, $paidKopecks);
            $order->payment_status = match (true) {
                $order->paid_kopecks === 0 => PaymentStatus::Awaiting,
                $order->paid_kopecks < $total => PaymentStatus::Partial,
                default => PaymentStatus::Paid,
            };
            $order->save();

            $this->log($order, 'payment', match ($order->payment_status) {
                PaymentStatus::Paid => 'Оплата получена: '.Ru::money($order->paid_kopecks),
                PaymentStatus::Partial => 'Получена частичная оплата: '.Ru::money($order->paid_kopecks)
                    .', осталось '.Ru::money($total - $order->paid_kopecks),
                default => 'Оплата пока не поступила',
            }, 'manager');

            if ($order->payment_status === PaymentStatus::Paid && $order->processing_status === S::Confirmed) {
                return $this->transition($order, S::Assembling);
            }

            return $this->sync($order, recalc: false);
        });
    }

    /** Вызывается после правки позиций менеджером. */
    public function itemsChanged(Order $order, ?string $note = null): Order
    {
        if ($note) {
            $this->log($order, 'items', $note, 'manager');
        }

        return $this->sync($order);
    }

    // ---------- Общее ----------

    /**
     * Пересчитать статус по позициям (если заявка на этапе подбора) и перевыпустить счёт при изменениях.
     */
    public function sync(Order $order, bool $recalc = true): Order
    {
        $order->load('items');

        if ($recalc && $order->processing_status->allowsItemDecisions()) {
            $target = $this->statusFromItems($order);
            if ($target !== $order->processing_status) {
                $order->processing_status = $target;
                $order->save();
                if ($target === S::NeedsDecision) {
                    $positions = $order->items->filter(fn (OrderItem $i) => $i->status->needsDecision())->pluck('position')->implode(', ');
                    $this->log($order, 'status', "Нужно ваше решение по позиции {$positions}", 'system');
                } elseif ($target === S::OfferReady) {
                    $this->log($order, 'status', 'Предложение готово — можно подтверждать заказ', 'system');
                }
                if ($order->items->every(fn (OrderItem $i) => $i->status === ItemStatus::Excluded)) {
                    $this->log($order, 'status', 'Все позиции убраны — свяжитесь с менеджером', 'system');
                }
            }
        }

        $this->invoices->syncFor($order);

        return $order->fresh(['items', 'payer', 'events', 'actualInvoice']);
    }

    public function statusFromItems(Order $order): S
    {
        $items = $order->items;
        if ($items->contains(fn (OrderItem $i) => $i->status->needsDecision())) {
            return S::NeedsDecision;
        }
        if ($items->contains(fn (OrderItem $i) => $i->status === ItemStatus::Pending)) {
            return S::Matching;
        }
        if ($items->contains(fn (OrderItem $i) => $i->status === ItemStatus::Matched)) {
            return S::OfferReady;
        }

        return S::Matching;
    }

    /** @return list<ItemDecision> */
    public function allowedDecisions(Order $order, OrderItem $item): array
    {
        if (! $order->processing_status->allowsItemDecisions()) {
            return [];
        }

        return match ($item->status) {
            ItemStatus::Pending, ItemStatus::NotFound => [ItemDecision::Exclude],
            ItemStatus::AnalogOffered => [ItemDecision::AcceptAnalog, ItemDecision::Exclude],
            ItemStatus::Excluded => [ItemDecision::Restore],
            default => [],
        };
    }

    public function confirmBlockedReason(Order $order): ?string
    {
        $s = $order->processing_status;
        if ($s->isConfirmed()) {
            return 'Заказ уже подтверждён.';
        }
        if ($s === S::Cancelled) {
            return 'Заявка отменена.';
        }
        if ($s === S::Received) {
            return 'Подтвердить можно, когда мы подберём товары.';
        }
        $decision = $order->items->first(fn (OrderItem $i) => $i->status->needsDecision());
        if ($decision) {
            return "Сначала примите решение по позиции {$decision->position}.";
        }
        $pending = $order->items->where('status', ItemStatus::Pending);
        if ($pending->isNotEmpty()) {
            $nums = $pending->pluck('position')->implode(', ');

            return $pending->count() === 1
                ? "Подтвердить можно, когда подберём позицию {$nums} или вы решите оформить заказ без неё."
                : "Подтвердить можно, когда подберём позиции {$nums} или вы решите оформить заказ без них.";
        }
        if ($order->countByStatus(ItemStatus::Matched) === 0) {
            return 'В заявке не осталось позиций с ценой.';
        }

        return null;
    }

    public function log(Order $order, string $type, string $title, string $actor, ?string $body = null): void
    {
        $order->events()->create(compact('type', 'title', 'actor', 'body'));
    }

    private function shortName(OrderItem $item): string
    {
        return $item->client_name.', '.$item->quantity.' '.$item->unit;
    }
}
