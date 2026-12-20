<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class DemoController extends Controller
{
    public function scenarios(): JsonResponse
    {
        $titles = DemoSeeder::titles();

        return response()->json(
            Order::whereNotNull('demo_scenario')->orderBy('demo_scenario')->get()
                ->map(fn (Order $o) => [
                    'id' => $o->demo_scenario,
                    'title' => $titles[$o->demo_scenario] ?? $o->processing_status->label(),
                    'token' => $o->public_token,
                    'status' => $o->processing_status->label(),
                ])
        );
    }

    public function reset(): Response
    {
        app(DemoSeeder::class)->run();

        return response()->noContent();
    }
}
