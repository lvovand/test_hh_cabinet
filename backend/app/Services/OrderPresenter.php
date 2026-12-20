<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Support\Ru;

/**
 * Представление заявки для кабинета покупателя (контракт API, см. TZ.md, п. 5).
 */
class OrderPresenter
{
    public function __construct(
        private OrderService $orders,
        private NextStepResolver $nextStep,
        private InvoiceService $invoices,
    ) {}

    public function present(Order $order): array
    {
        $order->loadMissing(['items', 'payer', 'events', 'actualInvoice']);
        $items = $order->items;
        $matched = $items->where('status', ItemStatus::Matched);
        $invoice = $order->actualInvoice;
        $reason = $this->orders->confirmBlockedReason($order);

        return [
            'number' => $order->number,
            'createdAt' => $order->created_at->toIso8601String(),
            'processing' => [
                'code' => $order->processing_status->value,
                'label' => $order->processing_status->label(),
                'step' => $order->processing_status->step(),
                'stepsTotal' => 5,
            ],
            'payment' => [
                'code' => $order->payment_status->value,
                'label' => $order->payment_status->label(),
                'paidKopecks' => $order->paid_kopecks,
            ],
            'nextStep' => $this->nextStep->resolve($order),
            'totals' => [
                'pricedKopecks' => $order->pricedTotalKopecks(),
                'pricedCount' => $matched->count(),
                'pendingCount' => $order->countByStatus(ItemStatus::Pending),
                'decisionCount' => $order->decisionCount(),
                'excludedCount' => $order->countByStatus(ItemStatus::Excluded),
                'totalCount' => $items->count(),
                'isPreliminary' => ! $order->processing_status->isConfirmed(),
                'longestEta' => $this->invoices->longestEta($matched->map(fn ($i) => ['eta' => $i->shipping_eta])->all()),
            ],
            'payer' => [
                'name' => $order->payer->name,
                'inn' => $order->payer->inn,
                'kpp' => $order->payer->kpp,
                'address' => $order->payer->address,
                'email' => $order->payer->email,
                'isFictional' => $order->payer->is_fictional,
                'note' => $order->payer->note,
            ],
            'manager' => [
                'name' => $order->manager_name,
                'phone' => $order->manager_phone,
                'email' => $order->manager_email,
            ],
            'items' => $items->map(fn (OrderItem $i) => $this->item($order, $i))->values(),
            'invoice' => [
                'available' => $invoice !== null,
                'number' => $invoice?->number,
                'version' => $invoice?->version,
                'issuedAt' => $invoice?->created_at->toIso8601String(),
                'isPreliminary' => $invoice?->is_preliminary,
                'totalKopecks' => $invoice?->total_kopecks,
                'url' => $invoice ? url("/api/orders/{$order->public_token}/invoice.pdf") : null,
                'unavailableReason' => $invoice ? null : match (true) {
                    $order->processing_status->value === 'cancelled' => 'Счёт аннулирован вместе с заявкой.',
                    default => 'Счёт появится, когда подберём товары.',
                },
            ],
            'events' => $order->events->map(fn (OrderEvent $e) => [
                'at' => $e->created_at->toIso8601String(),
                'actor' => $e->actor,
                'title' => $e->title,
                'body' => $e->body,
            ])->values(),
            'cancelReason' => $order->cancel_reason,
            'shippedAt' => $order->shipped_at?->toIso8601String(),
            'canConfirm' => $reason === null,
            'confirmBlockedReason' => $reason,
            'demo' => [
                'isDemo' => $order->demo_scenario !== null,
                'scenario' => $order->demo_scenario,
            ],
        ];
    }

    private function item(Order $order, OrderItem $i): array
    {
        $showOffer = $i->status === ItemStatus::Matched || $i->status === ItemStatus::AnalogOffered
            || ($i->status === ItemStatus::Excluded && $i->previous_status === ItemStatus::AnalogOffered);

        return [
            'id' => $i->id,
            'position' => $i->position,
            'clientName' => $i->client_name,
            'quantity' => $i->quantity,
            'unit' => $i->unit,
            'status' => $i->status->value,
            'statusLabel' => $i->status->label(),
            'isAnalog' => $i->is_analog,
            'supplier' => $showOffer && $i->supplier_name ? ['name' => $i->supplier_name, 'sku' => $i->supplier_sku] : null,
            'unitPriceKopecks' => $showOffer ? $i->unit_price_kopecks : null,
            'lineTotalKopecks' => $showOffer ? $i->line_total_kopecks : null,
            'shippingEta' => $showOffer ? Ru::eta($i->shipping_eta) : null,
            'managerNote' => $i->manager_note,
            'allowedDecisions' => array_map(fn ($d) => $d->value, $this->orders->allowedDecisions($order, $i)),
        ];
    }
}
