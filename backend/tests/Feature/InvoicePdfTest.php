<?php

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
