<?php

use App\Models\Order;
use App\Services\OrderService;
use Smalot\PdfParser\Parser;

it('формирует PDF-счёт по учебной заявке', function () {
    $r = $this->get('/api/orders/'.token(2).'/invoice.pdf')->assertOk();

    expect($r->headers->get('content-type'))->toBe('application/pdf')
        ->and($r->headers->get('content-disposition'))->toContain('invoice-DEMO-853933-v1.pdf');

    $content = $r->streamedContent();
    expect(substr($content, 0, 5))->toBe('%PDF-');

    $text = (new Parser)->parseContent($content)->getText();
    $flat = preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $text));
    expect($flat)->toContain('DEMO-853933')
        ->toContain('131 786,00')
        ->toContain('Предварительный')
        ->toContain('Сто тридцать одна тысяча семьсот восемьдесят шесть рублей')
        ->toContain('Позиция 10');
});

it('окончательный счёт после подтверждения', function () {
    $this->postJson('/api/orders/'.token(4).'/confirm')->assertOk();
    $content = $this->get('/api/orders/'.token(4).'/invoice.pdf')->assertOk()->streamedContent();
    $flat = preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', (new Parser)->parseContent($content)->getText()));

    expect($flat)->toContain('Итого к оплате')->toContain('138 346,00')->not->toContain('Предварительный');
});

function pdfText(string $token): string
{
    $content = test()->get('/api/orders/'.$token.'/invoice.pdf')->assertOk()->streamedContent();

    return preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', (new Parser)->parseContent($content)->getText()));
}

it('строка оплаты в PDF следует за оплатой и откатом', function () {
    $s = app(OrderService::class);
    $order = Order::where('public_token', token(5))->first();

    expect(pdfText(token(5)))->toContain('Статус оплаты: не оплачено');

    $order = $s->setPaid($order, 5000000);
    expect(pdfText(token(5)))->toContain('оплачено 50 000,00 ₽, осталось 88 346,00 ₽');

    $s->rollbackToOffer($order, 'проверка');
    expect(pdfText(token(5)))->toContain('Предварительный')
        ->toContain('получено 50 000,00 ₽, будет зачтено в окончательный счёт');
});
