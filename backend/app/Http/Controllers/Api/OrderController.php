<?php

namespace App\Http\Controllers\Api;

use App\Enums\ItemDecision;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\InvoiceService;
use App\Services\OrderPresenter;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OrderController extends Controller
{
    public function __construct(
        private OrderService $orders,
        private OrderPresenter $presenter,
        private InvoiceService $invoices,
    ) {}

    public function show(string $token): JsonResponse
    {
        return response()->json($this->presenter->present($this->find($token)));
    }

    public function decision(Request $request, string $token, int $itemId): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::enum(ItemDecision::class)],
        ]);
        $order = $this->find($token);
        $item = $order->items()->whereKey($itemId)->firstOrFail();
        $order = $this->orders->decide($order, $item, ItemDecision::from($data['decision']));

        return response()->json($this->presenter->present($order));
    }

    public function confirm(string $token): JsonResponse
    {
        $order = $this->orders->confirm($this->find($token));

        return response()->json($this->presenter->present($order));
    }

    public function invoice(string $token): BinaryFileResponse
    {
        $order = $this->find($token);
        $invoice = $order->actualInvoice;
        abort_if($invoice === null, 404, 'Счёт пока недоступен.');

        return response()->download($this->invoices->pdfPath($invoice), $invoice->filename(), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function find(string $token): Order
    {
        // Токен — единственный ключ доступа; длина и алфавит проверяются в маршруте.
        return Order::where('public_token', $token)->firstOrFail();
    }
}
