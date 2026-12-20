<?php

use App\Domain\DomainError;
use App\Enums\ProcessingStatus;
use App\Models\Order;
use App\Services\OrderService;

function scenario(int $n): Order
{
    return Order::where('public_token', token($n))->with('items')->first();
}

it('восстанавливает отменённую заявку в прежний статус', function () {
    $order = app(OrderService::class)->restore(scenario(8));

    expect($order->processing_status->value)->toBe('matching')
        ->and($order->payment_status->value)->toBe('not_required')
        ->and($order->cancel_reason)->toBeNull()
        ->and($order->events->last()->title)->toBe('Заявка восстановлена: подбираем товары');

    $this->getJson('/api/orders/'.token(8))
        ->assertJsonPath('processing.code', 'matching')
        ->assertJsonPath('invoice.available', true)
        ->assertJsonPath('totals.pricedKopecks', 13178600);
});

it('отмена после оплаты и восстановление возвращают оплату', function () {
    $s = app(OrderService::class);
    $order = $s->transition(scenario(6), ProcessingStatus::Cancelled, 'тест');
    expect($order->payment_status->value)->toBe('refunded');

    $order = $s->restore($order);
    expect($order->processing_status->value)->toBe('assembling')
        ->and($order->payment_status->value)->toBe('paid');
});

it('не восстанавливает неотменённую заявку', function () {
    app(OrderService::class)->restore(scenario(2));
})->throws(DomainError::class);

it('возвращает принятую замену на решение покупателя', function () {
    $order = scenario(4);
    $item = $order->items->firstWhere('position', 10);

    $order = app(OrderService::class)->reopenAnalog($order, $item);

    expect($order->processing_status->value)->toBe('needs_decision')
        ->and($order->items->firstWhere('position', 10)->status->value)->toBe('analog_offered')
        ->and($order->pricedTotalKopecks())->toBe(13178600)
        ->and($order->actualInvoice->version)->toBe(3);

    $this->getJson('/api/orders/'.token(4))
        ->assertJsonPath('canConfirm', false)
        ->assertJsonPath('items.9.allowedDecisions', ['accept_analog', 'exclude']);
});

it('после подтверждения заказа замену вернуть нельзя', function () {
    $order = scenario(5);
    $item = $order->items->firstWhere('position', 10);

    expect(app(OrderService::class)->canReopenAnalog($order, $item))->toBeFalse();
    app(OrderService::class)->reopenAnalog($order, $item);
})->throws(DomainError::class);
