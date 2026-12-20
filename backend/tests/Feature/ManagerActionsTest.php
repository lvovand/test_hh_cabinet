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

it('откат подтверждённого заказа на подтверждение', function () {
    $order = app(OrderService::class)->rollbackToOffer(scenario(5), 'поставщик изменил цену');

    expect($order->processing_status->value)->toBe('offer_ready')
        ->and($order->payment_status->value)->toBe('not_required')
        ->and($order->actualInvoice->is_preliminary)->toBeTrue()
        ->and($order->actualInvoice->version)->toBe(4)
        ->and($order->events->firstWhere('type', 'status')?->exists)->toBeTrue();

    $this->getJson('/api/orders/'.token(5))
        ->assertJsonPath('processing.code', 'offer_ready')
        ->assertJsonPath('canConfirm', true)
        ->assertJsonPath('invoice.isPreliminary', true);
});

it('откат требует причину и невозможен после отгрузки', function () {
    $s = app(OrderService::class);
    expect(fn () => $s->rollbackToOffer(scenario(5), '  '))->toThrow(DomainError::class, 'Укажите причину');
    expect(fn () => $s->rollbackToOffer(scenario(7), 'тест'))->toThrow(DomainError::class);
});

it('откат оплаченного заказа: оплата зачитывается, повторное подтверждение сразу в сборку', function () {
    $s = app(OrderService::class);
    $order = $s->rollbackToOffer(scenario(6), 'проверка');

    expect($order->processing_status->value)->toBe('offer_ready')
        ->and($order->payment_status->value)->toBe('not_required')
        ->and($order->paid_kopecks)->toBe(13834600);
    $this->getJson('/api/orders/'.token(6))->assertJsonPath('nextStep.body', fn ($b) => str_contains($b, 'зачтём в новый счёт'));

    $this->postJson('/api/orders/'.token(6).'/confirm')
        ->assertOk()
        ->assertJsonPath('processing.code', 'assembling')
        ->assertJsonPath('payment.code', 'paid');
});

it('если после отката итог вырос — оплата частичная', function () {
    $s = app(OrderService::class);
    $order = $s->setPaid(scenario(5), 13178600); // оплатили меньше итога 138 346 ₽
    expect($order->payment_status->value)->toBe('partial');

    $s->rollbackToOffer($order, 'проверка');
    $this->postJson('/api/orders/'.token(5).'/confirm')
        ->assertJsonPath('processing.code', 'confirmed')
        ->assertJsonPath('payment.code', 'partial')
        ->assertJsonPath('nextStep.title', 'Оплачено частично');
});

it('вернуть замену после подтверждения: заказ откатывается, замена снова на решении', function () {
    $order = scenario(5);
    $item = $order->items->firstWhere('position', 10);
    expect(app(OrderService::class)->canReopenAnalog($order, $item))->toBeTrue();

    $order = app(OrderService::class)->reopenAnalog($order, $item, 'поставщик сменил модель');

    expect($order->processing_status->value)->toBe('needs_decision')
        ->and($order->payment_status->value)->toBe('not_required')
        ->and($order->items->firstWhere('position', 10)->status->value)->toBe('analog_offered')
        ->and($order->pricedTotalKopecks())->toBe(13178600)
        ->and($order->events->pluck('title'))->toContain('Менеджер вернул заказ на подтверждение. Причина: поставщик сменил модель');
});

it('после оплаты замену тоже можно вернуть, после отгрузки — нет', function () {
    $s = app(OrderService::class);
    $paid = scenario(6);
    expect($s->canReopenAnalog($paid, $paid->items->firstWhere('position', 10)))->toBeTrue();

    $shipped = scenario(7);
    expect($s->canReopenAnalog($shipped, $shipped->items->firstWhere('position', 10)))->toBeFalse();
});
