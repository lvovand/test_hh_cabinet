<?php

use App\Models\Order;

it('отдаёт учебную заявку: 9 из 10, итог 131 786 ₽, предварительно', function () {
    $r = $this->getJson('/api/orders/'.token(2))->assertOk();

    $r->assertJsonPath('number', '853933')
        ->assertJsonPath('processing.code', 'matching')
        ->assertJsonPath('processing.step', 2)
        ->assertJsonPath('payment.code', 'not_required')
        ->assertJsonPath('totals.pricedKopecks', 13178600)
        ->assertJsonPath('totals.pricedCount', 9)
        ->assertJsonPath('totals.pendingCount', 1)
        ->assertJsonPath('totals.totalCount', 10)
        ->assertJsonPath('totals.isPreliminary', true)
        ->assertJsonPath('totals.longestEta', '5–7 рабочих дней после оплаты')
        ->assertJsonPath('payer.inn', '0000000000')
        ->assertJsonPath('invoice.available', true)
        ->assertJsonPath('invoice.number', 'DEMO-853933')
        ->assertJsonPath('invoice.isPreliminary', true)
        ->assertJsonPath('canConfirm', false)
        ->assertJsonPath('nextStep.actor', 'manager');

    $items = collect($r->json('items'));
    expect($items)->toHaveCount(10);
    $items->where('status', 'matched')->each(
        fn ($i) => expect($i['lineTotalKopecks'])->toBe($i['unitPriceKopecks'] * $i['quantity'])
    );
    $pending = $items->firstWhere('position', 10);
    expect($pending['status'])->toBe('pending')
        ->and($pending['unitPriceKopecks'])->toBeNull()
        ->and($pending['lineTotalKopecks'])->toBeNull()
        ->and($pending['supplier'])->toBeNull()
        ->and($pending['allowedDecisions'])->toBe(['exclude']);
});

it('возвращает 404 с понятным текстом на неверный токен', function () {
    $this->getJson('/api/orders/'.str_repeat('a', 32))
        ->assertNotFound()
        ->assertJsonPath('message', 'Заявка не найдена: проверьте ссылку из письма или напишите менеджеру.');
    $this->getJson('/api/orders/short')->assertNotFound();
});

it('«не ждать»: позиция 10 убрана, итог тот же, можно подтверждать', function () {
    $item = Order::where('public_token', token(2))->first()->items()->where('position', 10)->first();

    $this->postJson('/api/orders/'.token(2)."/items/{$item->id}/decision", ['decision' => 'exclude'])
        ->assertOk()
        ->assertJsonPath('processing.code', 'offer_ready')
        ->assertJsonPath('totals.pricedKopecks', 13178600)
        ->assertJsonPath('totals.excludedCount', 1)
        ->assertJsonPath('canConfirm', true)
        ->assertJsonPath('invoice.version', 2);
});

it('вернуть убранную позицию', function () {
    $order = Order::where('public_token', token(2))->first();
    $item = $order->items()->where('position', 10)->first();
    $url = '/api/orders/'.token(2)."/items/{$item->id}/decision";

    $this->postJson($url, ['decision' => 'exclude'])->assertOk();
    $this->postJson($url, ['decision' => 'restore'])
        ->assertOk()
        ->assertJsonPath('processing.code', 'matching')
        ->assertJsonPath('items.9.status', 'pending');
});

it('согласие на замену: итог 138 346 ₽ и предложение готово', function () {
    $item = Order::where('public_token', token(3))->first()->items()->where('position', 10)->first();

    $this->getJson('/api/orders/'.token(3))
        ->assertJsonPath('processing.code', 'needs_decision')
        ->assertJsonPath('canConfirm', false)
        ->assertJsonPath('items.9.allowedDecisions', ['accept_analog', 'exclude']);

    $this->postJson('/api/orders/'.token(3)."/items/{$item->id}/decision", ['decision' => 'accept_analog'])
        ->assertOk()
        ->assertJsonPath('processing.code', 'offer_ready')
        ->assertJsonPath('totals.pricedKopecks', 13834600);
});

it('отклоняет недопустимое решение', function () {
    $item = Order::where('public_token', token(2))->first()->items()->where('position', 1)->first();

    $this->postJson('/api/orders/'.token(2)."/items/{$item->id}/decision", ['decision' => 'exclude'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Это действие недоступно для позиции 1.');
    $this->postJson('/api/orders/'.token(2)."/items/{$item->id}/decision", ['decision' => 'whatever'])
        ->assertStatus(422);
});

it('не даёт менять состав после подтверждения', function () {
    $item = Order::where('public_token', token(5))->first()->items()->where('position', 10)->first();

    $this->postJson('/api/orders/'.token(5)."/items/{$item->id}/decision", ['decision' => 'exclude'])
        ->assertStatus(422);
});

it('подтверждение: только из «предложение готово»', function () {
    $this->postJson('/api/orders/'.token(2).'/confirm')->assertStatus(422);

    $this->postJson('/api/orders/'.token(4).'/confirm')
        ->assertOk()
        ->assertJsonPath('processing.code', 'confirmed')
        ->assertJsonPath('payment.code', 'awaiting')
        ->assertJsonPath('invoice.isPreliminary', false)
        ->assertJsonPath('totals.isPreliminary', false)
        ->assertJsonPath('nextStep.title', 'Ожидаем оплату');

    $this->postJson('/api/orders/'.token(4).'/confirm')->assertStatus(422);
});

it('у отменённой заявки счёт недоступен', function () {
    $this->getJson('/api/orders/'.token(8))
        ->assertJsonPath('processing.code', 'cancelled')
        ->assertJsonPath('invoice.available', false)
        ->assertJsonPath('invoice.unavailableReason', 'Счёт аннулирован вместе с заявкой.');
    $this->get('/api/orders/'.token(8).'/invoice.pdf')->assertNotFound();
});

it('сброс демо возвращает исходные состояния с теми же токенами', function () {
    $this->postJson('/api/orders/'.token(4).'/confirm')->assertOk();
    $this->postJson('/api/demo/reset')->assertNoContent();

    $this->getJson('/api/orders/'.token(4))->assertJsonPath('processing.code', 'offer_ready');
    $this->getJson('/api/demo/scenarios')->assertOk()->assertJsonCount(8)
        ->assertJsonPath('1.token', token(2));
});
