@php
    use App\Support\Ru;
    $labels = ['open' => 'ещё не подобрана', 'excluded' => 'убрана по решению покупателя'];
@endphp
<html>
<head>
<style>
    body { font-family: dejavusans; font-size: 9pt; color: #1D2327; }
    h1 { font-size: 16pt; margin: 0 0 2pt 0; }
    .sub { color: #58626A; font-size: 10pt; margin: 0; }
    .warn { margin: 10pt 0 12pt 0; padding: 6pt 8pt; background: #FBEDE5; color: #A9420F; font-weight: bold; font-size: 9pt; }
    .prelim { margin: 0 0 12pt 0; padding: 6pt 8pt; background: #E8EEF4; color: #2C5A85; font-size: 9pt; }
    table.parties td { vertical-align: top; padding: 0 12pt 0 0; font-size: 9pt; }
    .lbl { color: #7A848A; font-size: 8pt; }
    table.items { width: 100%; border-collapse: collapse; margin-top: 14pt; }
    table.items th { text-align: left; font-size: 8pt; color: #58626A; font-weight: normal; border-bottom: 1.2pt solid #1D2327; padding: 4pt 4pt; }
    table.items td { border-bottom: 0.5pt solid #D5D9D7; padding: 5pt 4pt; vertical-align: top; }
    .r { text-align: right; }
    .sku { color: #7A848A; font-size: 7.5pt; }
    .total td { border: 0; padding-top: 8pt; font-size: 11pt; font-weight: bold; }
    .words { margin-top: 2pt; font-size: 9pt; }
    .note { color: #58626A; font-size: 8.5pt; margin-top: 4pt; }
    .out { margin-top: 12pt; padding: 6pt 8pt; border: 0.8pt dashed #7A848A; font-size: 8.5pt; }
</style>
</head>
<body>
    <h1>{{ $invoice->is_preliminary ? 'Предварительный учебный счёт' : 'Учебный счёт' }} {{ $invoice->number }}</h1>
    <p class="sub">к заявке №{{ $order->number }}, версия {{ $invoice->version }} от {{ $invoice->created_at->format('d.m.Y') }}</p>

    <div class="warn">ВЫМЫШЛЕННЫЕ ДАННЫЕ. НЕ ДЛЯ РЕАЛЬНЫХ ПЛАТЕЖЕЙ.</div>
    @if ($invoice->is_preliminary)
        <div class="prelim">Счёт предварительный: состав и сумма могут измениться до подтверждения заказа покупателем.</div>
    @endif

    <table class="parties" width="100%">
        <tr>
            <td width="45%">
                <div class="lbl">Поставщик</div>
                {{ $supplier }}<br>
                <span class="lbl">Банковские реквизиты не указаны: документ учебный.</span>
            </td>
            <td>
                <div class="lbl">Плательщик</div>
                {{ $payer->name }}<br>
                ИНН {{ $payer->inn }} / КПП {{ $payer->kpp }}<br>
                {{ $payer->address }} / {{ $payer->email }}
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th width="5%">№</th>
                <th>Товар поставщика</th>
                <th width="11%" class="r">Кол-во</th>
                <th width="15%" class="r">Цена, руб.</th>
                <th width="17%" class="r">Сумма, руб.</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items_snapshot as $row)
                <tr>
                    <td>{{ $row['position'] }}</td>
                    <td>{{ $row['name'] }}@if (!empty($row['isAnalog'])) (замена)@endif<br><span class="sku">{{ $row['sku'] }} — по заявке: {{ $row['clientName'] }}</span></td>
                    <td class="r">{{ $row['quantity'] }} {{ $row['unit'] }}</td>
                    <td class="r">{{ Ru::money($row['priceKopecks'], false) }}</td>
                    <td class="r">{{ Ru::money($row['totalKopecks'], false) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="4" class="r">{{ $invoice->is_preliminary ? 'Итого (предварительно):' : 'Итого к оплате:' }}</td>
                <td class="r">{{ Ru::money($invoice->total_kopecks, false) }} руб.</td>
            </tr>
        </tbody>
    </table>
    <div class="words">Сумма прописью: {{ Ru::amountInWords($invoice->total_kopecks) }}.</div>
    <div class="note">Учебная сумма; отдельное начисление НДС не предусмотрено.</div>
    @if ($eta)
        <div class="note">Срок отгрузки всего заказа: {{ $eta }}.</div>
    @endif
    <div class="note">Статус оплаты: {{ mb_strtolower($order->payment_status->label()) }}.</div>

    @if (count($invoice->excluded_snapshot))
        <div class="out">
            @foreach ($invoice->excluded_snapshot as $row)
                Позиция {{ $row['position'] }}: {{ $row['clientName'] }}, {{ $row['quantity'] }} {{ $row['unit'] }} — {{ $labels[$row['kind']] }}, в счёт и итог не включена.<br>
            @endforeach
        </div>
    @endif
</body>
</html>
