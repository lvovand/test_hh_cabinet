<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProcessingStatus;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Ru;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;

/**
 * Счёт — снимок подобранных позиций. Меняется состав или цены — выпускается новая версия,
 * прежняя помечается неактуальной. PDF собирается из снимка, а не из «живых» позиций.
 */
class InvoiceService
{
    public const SUPPLIER = 'ООО Учебный поставщик (вымышленная организация)';

    public function syncFor(Order $order, bool $log = true): ?Invoice
    {
        $order->loadMissing('items');
        $current = $order->invoices()->where('is_actual', true)->first();

        $matched = $order->items->where('status', ItemStatus::Matched)->values();
        if ($order->processing_status === ProcessingStatus::Cancelled || $matched->isEmpty()) {
            $current?->update(['is_actual' => false]);

            return null;
        }

        $snapshot = $matched->map(fn (OrderItem $i) => [
            'position' => $i->position,
            'clientName' => $i->client_name,
            'name' => $i->supplier_name,
            'sku' => $i->supplier_sku,
            'quantity' => $i->quantity,
            'unit' => $i->unit,
            'priceKopecks' => $i->unit_price_kopecks,
            'totalKopecks' => $i->line_total_kopecks,
            'eta' => $i->shipping_eta,
            'isAnalog' => $i->is_analog,
        ])->all();

        $excluded = $order->items->where('status', '!=', ItemStatus::Matched)->values()->map(fn (OrderItem $i) => [
            'position' => $i->position,
            'clientName' => $i->client_name,
            'quantity' => $i->quantity,
            'unit' => $i->unit,
            // Для счёта важно только: позиция убрана покупателем или ещё не подобрана.
            'kind' => $i->status === ItemStatus::Excluded ? 'excluded' : 'open',
        ])->all();

        $preliminary = ! $order->processing_status->isConfirmed();

        if ($current
            && $current->items_snapshot == $snapshot
            && $current->excluded_snapshot == $excluded
            && $current->is_preliminary === $preliminary) {
            return $current;
        }

        // Заявку восстановили после отмены и состав не менялся — снова действует прежний счёт.
        $latest = $current ? null : $order->invoices()->orderByDesc('version')->first();
        if ($latest
            && $latest->items_snapshot == $snapshot
            && $latest->excluded_snapshot == $excluded
            && $latest->is_preliminary === $preliminary) {
            $latest->update(['is_actual' => true]);

            return $latest;
        }

        $current?->update(['is_actual' => false]);
        $version = (int) $order->invoices()->max('version') + 1;

        $invoice = $order->invoices()->create([
            'number' => 'DEMO-'.$order->number,
            'version' => $version,
            'total_kopecks' => array_sum(array_column($snapshot, 'totalKopecks')),
            'items_snapshot' => $snapshot,
            'excluded_snapshot' => $excluded,
            'is_preliminary' => $preliminary,
            'is_actual' => true,
        ]);

        if ($log && $preliminary) {
            $order->events()->create([
                'type' => 'invoice',
                'actor' => 'system',
                'title' => $version === 1
                    ? "Выставлен предварительный счёт {$invoice->number}"
                    : "Счёт обновлён: версия {$version}, итог ".Ru::money($invoice->total_kopecks).'. Прежняя версия недействительна',
            ]);
        }

        return $invoice;
    }

    /** Путь к PDF; файл собирается один раз на версию счёта. */
    public function pdfPath(Invoice $invoice): string
    {
        // Строка об оплате в PDF зависит от текущей оплаты, поэтому она входит в ключ кэша.
        $order = $invoice->order;
        $path = sprintf('invoices/%d-v%d-%s-%d.pdf', $invoice->id, $invoice->version, $order->payment_status->value, $order->paid_kopecks);
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            $disk->put($path, $this->render($invoice));
        }

        return $disk->path($path);
    }

    public function render(Invoice $invoice): string
    {
        $order = $invoice->order()->with('payer', 'items')->first();
        $html = view('pdf.invoice', [
            'invoice' => $invoice,
            'order' => $order,
            'payer' => $order->payer,
            'supplier' => self::SUPPLIER,
            'eta' => $this->longestEta($invoice->items_snapshot),
            'paymentLine' => $this->paymentLine($order, $invoice),
        ])->render();

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 16,
            'margin_right' => 16,
            'margin_top' => 16,
            'margin_bottom' => 18,
            'default_font' => 'dejavusans',
            'tempDir' => storage_path('app/mpdf-tmp'),
        ]);
        $mpdf->SetTitle(($invoice->is_preliminary ? 'Предварительный учебный счёт ' : 'Учебный счёт ').$invoice->number);
        $mpdf->SetAuthor('Учебные материалы');
        $mpdf->SetWatermarkText('УЧЕБНЫЙ', 0.06);
        $mpdf->showWatermarkText = true;
        $mpdf->SetHTMLFooter('<table width="100%" style="font-size:7.5pt;color:#7A848A"><tr>'
            .'<td>Учебный документ / Вымышленные реквизиты / Не для реальных платежей</td>'
            .'<td align="right">'.$invoice->number.', версия '.$invoice->version.' — стр. {PAGENO} из {nbpg}</td></tr></table>');
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }

    /** Строка «Статус оплаты» в счёте — с учётом уже полученных и зачтённых денег. */
    public function paymentLine(Order $order, Invoice $invoice): string
    {
        $paid = $order->paid_kopecks;
        $total = $invoice->total_kopecks;

        return match (true) {
            $order->payment_status === PaymentStatus::Refunded => 'возвращено '.Ru::money($paid),
            $invoice->is_preliminary && $paid > 0 => 'получено '.Ru::money($paid).', будет зачтено в окончательный счёт',
            $invoice->is_preliminary => 'оплата не нужна до подтверждения заказа',
            $paid >= $total && $paid > 0 => 'оплачено полностью ('.Ru::money($paid).')',
            $paid > 0 => 'оплачено '.Ru::money($paid).', осталось '.Ru::money($total - $paid),
            default => 'не оплачено',
        };
    }

    public function longestEta(array $items): ?string
    {
        $best = null;
        foreach ($items as $i) {
            if (Ru::etaUpperDays($i['eta'] ?? null) > Ru::etaUpperDays($best)) {
                $best = $i['eta'];
            }
        }

        return Ru::eta($best);
    }
}
