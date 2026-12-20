<?php

namespace App\Enums;

/**
 * Этапы обработки заявки. Покупатель видит их сгруппированными в 5 шагов шкалы.
 */
enum ProcessingStatus: string
{
    case Received = 'received';
    case Matching = 'matching';
    case NeedsDecision = 'needs_decision';
    case OfferReady = 'offer_ready';
    case Confirmed = 'confirmed';
    case Assembling = 'assembling';
    case Shipped = 'shipped';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Заявка получена',
            self::Matching => 'Подбираем товары',
            self::NeedsDecision => 'Нужно решение покупателя',
            self::OfferReady => 'Предложение готово',
            self::Confirmed => 'Подтверждено, счёт выставлен',
            self::Assembling => 'Собираем заказ',
            self::Shipped => 'Отгружено',
            self::Completed => 'Выполнено',
            self::Cancelled => 'Отменено',
        };
    }

    /** Номер шага на шкале покупателя (1..5), 0 — вне шкалы. */
    public function step(): int
    {
        return match ($this) {
            self::Received => 1,
            self::Matching, self::NeedsDecision => 2,
            self::OfferReady => 3,
            self::Confirmed, self::Assembling => 4,
            self::Shipped, self::Completed => 5,
            self::Cancelled => 0,
        };
    }

    /** Пока заявка в этих статусах, покупатель может принимать решения по позициям. */
    public function allowsItemDecisions(): bool
    {
        return in_array($this, [self::Matching, self::NeedsDecision, self::OfferReady], true);
    }

    /** Состав заявки зафиксирован покупателем. */
    public function isConfirmed(): bool
    {
        return in_array($this, [self::Confirmed, self::Assembling, self::Shipped, self::Completed], true);
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
