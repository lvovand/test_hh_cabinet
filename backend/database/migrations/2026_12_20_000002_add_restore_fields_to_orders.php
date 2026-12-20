<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Запоминаем, откуда отменили заявку, — чтобы менеджер мог её восстановить.
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->string('status_before_cancel', 32)->nullable()->after('cancel_reason');
            $t->string('payment_before_cancel', 32)->nullable()->after('status_before_cancel');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropColumn(['status_before_cancel', 'payment_before_cancel']);
        });
    }
};
