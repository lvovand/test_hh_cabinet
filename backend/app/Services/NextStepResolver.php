<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProcessingStatus as S;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Ru;

/**
 * «Что сейчас происходит и что нужно от покупателя» — одно место для текстов главного блока.
 */
class NextStepResolver
{
    public function __construct(private InvoiceService $invoices) {}

    /**
     * @return array{actor:string,title:string,body:string,later:?string,action:?array}
     */
    public function resolve(Order $order): array
    {
        $items = $order->items;
        $matched = $items->where('status', ItemStatus::Matched);
        $pending = $items->where('status', ItemStatus::Pending)->values();
        $total = Ru::money($order->pricedTotalKopecks());
        $count = $items->where('status', '!=', ItemStatus::Excluded)->count();
        $eta = $this->invoices->longestEta($matched->map(fn ($i) => ['eta' => $i->shipping_eta])->all());

        return match ($order->processing_status) {
            S::Received => [
                'actor' => 'manager',
                'title' => 'Заявку получили',
                'body' => "В заявке {$count} ".Ru::plural($count, 'позиция', 'позиции', 'позиций').'. Менеджер начнёт подбор в ближайшие рабочие часы — здесь появятся товары и цены.',
                'later' => 'Дальше: подберём товары у поставщиков и покажем цены и сроки по каждой позиции.',
                'action' => null,
            ],
            S::Matching => $this->matching($order, $pending, $matched->count()),
            S::NeedsDecision => $this->needsDecision($order),
            S::OfferReady => [
                'actor' => 'buyer',
                'title' => 'Проверьте и подтвердите заказ',
                'body' => "Все позиции с ценой, итог {$total}. После подтверждения состав и сумма фиксируются, счёт станет окончательным."
                    .($order->paid_kopecks > 0 ? ' Уже полученные '.Ru::money($order->paid_kopecks).' зачтём в новый счёт.' : ''),
                'later' => 'Дальше: оплата по счёту, затем сборка и отгрузка'.($eta ? " — {$eta}." : '.'),
                'action' => ['type' => 'confirm', 'label' => 'Подтвердить заказ'],
            ],
            S::Confirmed => $this->confirmed($order, $eta),
            S::Assembling => [
                'actor' => 'manager',
                'title' => 'Оплата получена, собираем заказ',
                'body' => 'Комплектуем позиции на складе'.($eta ? ". Срок отгрузки — {$eta}." : '.'),
                'later' => 'Дальше: сообщим, когда заказ будет отгружен.',
                'action' => null,
            ],
            S::Shipped => [
                'actor' => 'none',
                'title' => 'Заказ отгружен',
                'body' => 'Отгрузили '.($order->shipped_at?->translatedFormat('j F') ?? '').'. Если что-то не так с поставкой — напишите менеджеру.',
                'later' => 'Дальше: закроем заявку после получения.',
                'action' => null,
            ],
            S::Completed => [
                'actor' => 'none',
                'title' => 'Заказ выполнен',
                'body' => 'Спасибо! Документы по заказу остаются доступны на этой странице.',
                'later' => null,
                'action' => null,
            ],
            S::Cancelled => [
                'actor' => 'none',
                'title' => 'Заявка отменена',
                'body' => 'Причина: '.($order->cancel_reason ?: 'не указана').'. Если это ошибка — напишите менеджеру.',
                'later' => null,
                'action' => ['type' => 'contact_manager', 'label' => 'Написать менеджеру'],
            ],
        };
    }

    private function matching(Order $order, $pending, int $matchedCount): array
    {
        $total = $order->items->where('status', '!=', ItemStatus::Excluded)->count();
        if ($pending->isEmpty()) {
            return [
                'actor' => 'manager',
                'title' => 'Подбираем товары',
                'body' => 'Менеджер проверяет подбор.',
                'later' => null,
                'action' => null,
            ];
        }
        /** @var OrderItem $first */
        $first = $pending->first();
        if ($pending->count() === 1) {
            return [
                'actor' => 'manager',
                'title' => 'Подбираем последнюю позицию',
                'body' => "{$matchedCount} из {$total} позиций уже с ценой. {$first->client_name} ищем у поставщиков. Можно подождать или оформить заказ без этой позиции.",
                'later' => 'Дальше: когда найдём товар, пришлём уведомление и попросим подтвердить заказ.',
                'action' => ['type' => 'scroll_to_item', 'itemId' => $first->id, 'label' => "К позиции {$first->position}"],
            ];
        }

        return [
            'actor' => 'manager',
            'title' => 'Подбираем товары',
            'body' => "{$matchedCount} из {$total} позиций уже с ценой, ещё {$pending->count()} ищем у поставщиков.",
            'later' => 'Дальше: когда подберём всё, попросим подтвердить заказ.',
            'action' => null,
        ];
    }

    private function needsDecision(Order $order): array
    {
        $item = $order->items->first(fn (OrderItem $i) => $i->status->needsDecision());
        $analog = $item->status === ItemStatus::AnalogOffered;

        return [
            'actor' => 'buyer',
            'title' => "Нужно ваше решение по позиции {$item->position}",
            'body' => $analog
                ? "Точного товара «{$item->client_name}» у поставщиков нет — предлагаем замену. Согласитесь на неё или уберите позицию, после этого можно подтвердить заказ."
                : "Товар «{$item->client_name}» не удалось найти у поставщиков. Уберите позицию из заявки, чтобы оформить остальное.",
            'later' => 'Дальше: подтверждение заказа и окончательный счёт.',
            'action' => ['type' => 'scroll_to_item', 'itemId' => $item->id, 'label' => $analog ? 'Посмотреть замену' : "К позиции {$item->position}"],
        ];
    }

    private function confirmed(Order $order, ?string $eta): array
    {
        $total = $order->pricedTotalKopecks();
        $number = $order->actualInvoice?->number ?? 'DEMO-'.$order->number;
        if ($order->payment_status === PaymentStatus::Partial) {
            return [
                'actor' => 'buyer',
                'title' => 'Оплачено частично',
                'body' => 'Получили '.Ru::money($order->paid_kopecks).', осталось оплатить '.Ru::money($total - $order->paid_kopecks).'.',
                'later' => 'Дальше: после полной оплаты начнём сборку.',
                'action' => ['type' => 'download_invoice', 'label' => 'Скачать счёт PDF'],
            ];
        }

        return [
            'actor' => 'buyer',
            'title' => 'Ожидаем оплату',
            'body' => "Оплатите счёт {$number} на ".Ru::money($total).'.'.($eta ? " Отгрузка — {$eta}." : ''),
            'later' => 'Дальше: как только оплата поступит, начнём собирать заказ.',
            'action' => ['type' => 'download_invoice', 'label' => 'Скачать счёт PDF'],
        ];
    }
}
