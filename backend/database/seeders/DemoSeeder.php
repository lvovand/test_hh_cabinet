<?php

namespace Database\Seeders;

use App\Enums\ItemDecision;
use App\Enums\ItemStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProcessingStatus as S;
use App\Models\Order;
use App\Models\Payer;
use App\Services\OrderService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Демо-заявки. Каждый сценарий получается «проигрыванием» действий менеджера и покупателя
 * через OrderService со сдвигом времени — история, версии счёта и статусы согласованы.
 *
 * Данные позиций — из materials/order.json без изменений. Вымышленные дополнения
 * (менеджер, замена для позиции 10) описаны в README.
 */
class DemoSeeder extends Seeder
{
    /** Постоянные токены: ссылки из README не ломаются после сброса демо. */
    public const TOKENS = [
        1 => 'S82Usm5OscLyuSlQwToMR19VWXIgeVwW',
        2 => 'flzzKpWCVqgdK5bZY7Be6TrE70DekNgC',
        3 => 'C3w9Ca3X46IWRfGUkxOCTmV1Tl3jkMGQ',
        4 => 'sBoKFxmSrxTqjYPrjp4LpNWC2MBaL77z',
        5 => 'jggUwcc5PznQJMV0JbReceR2lopT6af7',
        6 => 'm54R8raAhWcsRlshVhh068Ax9p6yPo36',
        7 => 'dgHs7t8fc0JrVJ2VTcC4oRvT0BjTTgnc',
        8 => '3ZVc9ahbZfSi5W1mdDcNHhZNGYnSjqXt',
    ];

    /** Замена для позиции 10 (вымышленная, для сценариев 3–7). */
    public const ANALOG = [
        'supplier_name' => 'Тройник ПВХ для наружной канализации DN160/110, 45°',
        'supplier_sku' => 'DEMO-010',
        'unit_price_kopecks' => 164000,
        'shipping_eta' => '5-7 рабочих дней после оплаты',
        'manager_note' => 'Тройника нужной модели нет у поставщиков. Предлагаем аналог другого производителя: те же диаметры DN160/110 и угол 45°, подходит к трубам из заявки.',
    ];

    public static function titles(): array
    {
        return [
            1 => 'Заявка получена',
            2 => 'Подбор: 9 из 10 (учебные данные)',
            3 => 'Нужно решение по замене',
            4 => 'Предложение готово',
            5 => 'Ждём оплату',
            6 => 'Оплачено, собираем',
            7 => 'Отгружено',
            8 => 'Отменено',
        ];
    }

    public function __construct(private OrderService $orders) {}

    public function run(): void
    {
        $source = $this->source();

        DB::transaction(function () use ($source) {
            Order::whereNotNull('demo_scenario')->get()->each->delete();

            $payer = Payer::updateOrCreate(['inn' => $source['payer']['inn'], 'name' => $source['payer']['name']], [
                'kpp' => $source['payer']['kpp'],
                'address' => $source['payer']['address'],
                'email' => $source['payer']['email'],
                'is_fictional' => $source['payer']['isFictional'],
                'note' => $source['payer']['note'],
            ]);

            foreach (array_keys(self::TOKENS) as $scenario) {
                $this->scenario($scenario, $source, $payer);
            }
        });

        Carbon::setTestNow();
    }

    private function scenario(int $n, array $src, Payer $payer): void
    {
        // Более «поздние» сценарии начинаются раньше, чтобы все события были в прошлом.
        $base = CarbonImmutable::parse(match ($n) {
            6 => '2026-12-15 10:14',
            7 => '2026-12-11 10:14',
            default => '2026-12-19 10:14',
        }, 'Europe/Moscow');
        $at = fn (string $shift) => Carbon::setTestNow($base->modify($shift));

        // 1. Заявка поступила из учётной системы.
        $at('+0 minutes');
        $order = Order::create([
            'number' => $src['number'],
            'public_token' => self::TOKENS[$n],
            'demo_scenario' => $n,
            'processing_status' => S::Received,
            'payment_status' => PaymentStatus::NotRequired,
            'payer_id' => $payer->id,
            'manager_name' => 'Анна Соколова',
            'manager_phone' => '+7 000 000-00-00',
            'manager_email' => 'manager@example.com',
        ]);
        foreach ($src['items'] as $row) {
            $order->items()->create([
                'position' => $row['id'],
                'client_name' => $row['clientName'],
                'quantity' => $row['quantity'],
                'unit' => $row['unit'],
                'status' => ItemStatus::Pending,
            ]);
        }
        $count = count($src['items']);
        $this->orders->log($order, 'received', "Заявка получена: {$count} позиций", 'system');
        if ($n === 1) {
            return;
        }

        // 2. Менеджер подбирает товары: 9 из 10.
        $at('+48 minutes');
        $order = $this->orders->transition($order, S::Matching);
        $at('+5 hours 26 minutes');
        foreach ($src['items'] as $row) {
            if ($row['status'] !== 'matched') {
                continue;
            }
            $order->items()->where('position', $row['id'])->first()->update([
                'status' => ItemStatus::Matched,
                'supplier_name' => $row['supplierName'],
                'supplier_sku' => $row['supplierSku'],
                'unit_price_kopecks' => $row['unitPriceKopecks'],
                'shipping_eta' => $row['shippingEta'],
            ]);
        }
        $matched = collect($src['items'])->where('status', 'matched')->count();
        $order = $this->orders->itemsChanged($order, "Подобрали {$matched} из {$count} позиций");
        $this->assertTotal($order, $src['totalKopecks']);
        if ($n === 2) {
            return;
        }

        if ($n === 8) {
            $at('+23 hours');
            $this->orders->transition($order, S::Cancelled, 'покупатель закупил товары у другого поставщика');

            return;
        }

        // 3. Позицию 10 точно подобрать не удалось — менеджер предлагает замену.
        $at('+23 hours 16 minutes');
        $order->items()->where('position', 10)->first()->update(self::ANALOG + [
            'status' => ItemStatus::AnalogOffered,
            'is_analog' => true,
        ]);
        $order = $this->orders->itemsChanged($order, 'Точный товар для позиции 10 не нашли — предложили замену');
        if ($n === 3) {
            return;
        }

        // 4. Покупатель согласился на замену.
        $at('+23 hours 51 minutes');
        $item = $order->items()->where('position', 10)->first();
        $order = $this->orders->decide($order, $item, ItemDecision::AcceptAnalog);
        if ($n === 4) {
            return;
        }

        // 5. Покупатель подтвердил заказ.
        $at('+24 hours 6 minutes');
        $order = $this->orders->confirm($order);
        if ($n === 5) {
            return;
        }

        // 6. Оплата поступила — сборка.
        $at('+1 day 4 hours 40 minutes');
        $order = $this->orders->setPaid($order, $order->pricedTotalKopecks());
        if ($n === 6) {
            return;
        }

        // 7. Отгрузка.
        $at('+3 days 2 hours');
        $this->orders->transition($order, S::Shipped);
    }

    private function source(): array
    {
        $src = json_decode(file_get_contents(database_path('data/order.json')), true, flags: JSON_THROW_ON_ERROR);
        $sum = 0;
        foreach ($src['items'] as $row) {
            if ($row['unitPriceKopecks'] === null) {
                continue;
            }
            if ($row['lineTotalKopecks'] !== $row['unitPriceKopecks'] * $row['quantity']) {
                throw new RuntimeException("order.json: сумма позиции {$row['id']} не равна цене × количество");
            }
            $sum += $row['lineTotalKopecks'];
        }
        if ($sum !== $src['totalKopecks']) {
            throw new RuntimeException("order.json: итог {$src['totalKopecks']} не равен сумме позиций {$sum}");
        }

        return $src;
    }

    private function assertTotal(Order $order, int $expected): void
    {
        if ($order->pricedTotalKopecks() !== $expected) {
            throw new RuntimeException('Итог демо-заявки не совпадает с order.json');
        }
    }
}
