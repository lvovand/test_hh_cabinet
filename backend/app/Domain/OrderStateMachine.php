<?php

namespace App\Domain;

use App\Enums\ProcessingStatus as S;

/**
 * Единственное место, где описаны допустимые переходы статуса обработки.
 */
final class OrderStateMachine
{
    /** @var array<string, list<S>> */
    private const MAP = [
        'received' => [S::Matching, S::Cancelled],
        'matching' => [S::NeedsDecision, S::OfferReady, S::Cancelled],
        'needs_decision' => [S::Matching, S::OfferReady, S::Cancelled],
        'offer_ready' => [S::Confirmed, S::Matching, S::NeedsDecision, S::Cancelled],
        'confirmed' => [S::Assembling, S::OfferReady, S::Cancelled], // OfferReady — откат менеджером
        'assembling' => [S::Shipped, S::OfferReady, S::Cancelled],
        'shipped' => [S::Completed],
        'completed' => [],
        'cancelled' => [],
    ];

    public static function can(S $from, S $to): bool
    {
        return $from === $to || in_array($to, self::MAP[$from->value], true);
    }

    public static function assert(S $from, S $to): void
    {
        if (! self::can($from, $to)) {
            throw new DomainError(sprintf(
                'Нельзя перевести заявку из статуса «%s» в «%s».', $from->label(), $to->label()
            ));
        }
    }

    /** @return list<S> */
    public static function next(S $from): array
    {
        return self::MAP[$from->value];
    }
}
