<?php

use App\Domain\DomainError;
use App\Domain\OrderStateMachine;
use App\Enums\ProcessingStatus as S;

it('разрешает основной путь заявки', function () {
    $path = [S::Received, S::Matching, S::OfferReady, S::Confirmed, S::Assembling, S::Shipped, S::Completed];
    for ($i = 1; $i < count($path); $i++) {
        expect(OrderStateMachine::can($path[$i - 1], $path[$i]))->toBeTrue();
    }
});

it('запрещает перескоки и возвраты', function (S $from, S $to) {
    expect(OrderStateMachine::can($from, $to))->toBeFalse();
    expect(fn () => OrderStateMachine::assert($from, $to))->toThrow(DomainError::class);
})->with([
    [S::Received, S::Confirmed],
    [S::Matching, S::Shipped],
    [S::Confirmed, S::Matching],
    [S::Shipped, S::Cancelled],
    [S::Cancelled, S::Matching],
    [S::Completed, S::Received],
]);

it('отменить можно до отгрузки', function (S $from) {
    expect(OrderStateMachine::can($from, S::Cancelled))->toBeTrue();
})->with([S::Received, S::Matching, S::NeedsDecision, S::OfferReady, S::Confirmed, S::Assembling]);
