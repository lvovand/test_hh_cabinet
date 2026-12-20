<?php

namespace App\Enums;

/**
 * Оплата — отдельное измерение, не этап обработки.
 */
enum PaymentStatus: string
{
    case NotRequired = 'not_required';
    case Awaiting = 'awaiting';
    case Partial = 'partial';
    case Paid = 'paid';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::NotRequired => 'Пока не нужна',
            self::Awaiting => 'Ожидает оплаты',
            self::Partial => 'Оплачено частично',
            self::Paid => 'Оплачено',
            self::Refunded => 'Возвращено',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
