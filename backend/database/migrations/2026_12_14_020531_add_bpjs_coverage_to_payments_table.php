<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kolom method semula enum (tunai/transfer/qris); jadikan string agar bisa 'bpjs'
        Schema::table('payments', function (Blueprint $table) {
            $table->string('method', 20)->default('tunai')->change();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('coverage', 10)->default('umum')->after('method');
            $table->decimal('covered_amount', 12, 2)->default(0)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['coverage', 'covered_amount']);
        });
    }
};