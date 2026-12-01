<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('medical_record_id')->nullable()->constrained('medical_records')->nullOnDelete();
            $table->foreignId('source_poli_id')->constrained('polyclinics')->cascadeOnDelete();
            $table->foreignId('destination_poli_id')->constrained('polyclinics')->cascadeOnDelete();
            $table->text('reason')->nullable(false)->comment('Alasan rujukan');
            $table->text('notes')->nullable()->comment('Catatan tambahan');
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->timestamps();
        });

        Schema::create('referral_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referral_id')->constrained('referrals')->cascadeOnDelete();
            $table->enum('from_status', ['pending', 'approved', 'rejected', 'cancelled', 'initial'])->nullable(false)->comment('Status sebelum diganti');
            $table->enum('to_status', ['pending', 'approved', 'rejected', 'cancelled'])->nullable(false)->comment('Status setelah diganti');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable()->comment('Alasan perubahan');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('referral_status_history');
        Schema::dropIfExists('referrals');
    }
};
