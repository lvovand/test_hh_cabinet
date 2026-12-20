<?php

namespace App\Enums;

enum ItemStatus: string
{
    case Pending = 'pending';
    case Matched = 'matched';
    case NotFound = 'not_found';
    case AnalogOffered = 'analog_offered';
    case Excluded = 'excluded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Ищем у поставщиков',
            self::Matched => 'Подобрано',
            self::NotFound => 'Не удалось подобрать',
            self::AnalogOffered => 'Предлагаем замену',
            self::Excluded => 'Убрано покупателем',
        };
    }

    /** Требует обязательного решения покупателя. */
    public function needsDecision(): bool
    {
        return $this === self::NotFound || $this === self::AnalogOffered;
    }

    /** Статусы, которые может выставить менеджер. */
    public static function managerOptions(): array
    {
        return collect([self::Pending, self::Matched, self::NotFound, self::AnalogOffered])
            ->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
