<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_records', function (Blueprint $table) {
            if (! Schema::hasColumn('medical_records', 'decision')) {
                $table->string('decision', 20)->default('selesai');
            }
            if (! Schema::hasColumn('medical_records', 'inpatient_notes')) {
                $table->text('inpatient_notes')->nullable();
            }
            if (! Schema::hasColumn('medical_records', 'inpatient_status')) {
                $table->string('inpatient_status', 25)->nullable();
            }
            if (! Schema::hasColumn('medical_records', 'inpatient_room_note')) {
                $table->string('inpatient_room_note', 150)->nullable();
            }
            if (! Schema::hasColumn('medical_records', 'inpatient_confirmed_at')) {
                $table->timestamp('inpatient_confirmed_at')->nullable();
            }
            if (! Schema::hasColumn('medical_records', 'inpatient_confirmed_by')) {
                $table->unsignedBigInteger('inpatient_confirmed_by')->nullable();
            }
        });

        Schema::table('referrals', function (Blueprint $table) {
            if (! Schema::hasColumn('referrals', 'suggested_hospital')) {
                $table->string('suggested_hospital', 150)->nullable();
            }
            if (! Schema::hasColumn('referrals', 'destination_hospital')) {
                $table->string('destination_hospital', 150)->nullable();
            }
            if (! Schema::hasColumn('referrals', 'letter_number')) {
                $table->string('letter_number', 40)->nullable();
            }
            if (! Schema::hasColumn('referrals', 'issued_at')) {
                $table->timestamp('issued_at')->nullable();
            }
            if (! Schema::hasColumn('referrals', 'issued_by')) {
                $table->unsignedBigInteger('issued_by')->nullable();
            }
        });

        // Data lama: rawat inap lama dianggap sudah dikonfirmasi, rekam medis yang punya rujukan ditandai 'rujukan'
        DB::table('medical_records')
            ->where('notes', 'like', '%Keputusan: Rawat Inap%')
            ->update(['decision' => 'rawat_inap', 'inpatient_status' => 'dikonfirmasi']);

        $ids = DB::table('referrals')->whereNotNull('medical_record_id')->pluck('medical_record_id');
        if ($ids->isNotEmpty()) {
            DB::table('medical_records')->whereIn('id', $ids)->update(['decision' => 'rujukan']);
        }
    }

    public function down(): void
    {
        Schema::table('medical_records', function (Blueprint $table) {
            foreach (['decision', 'inpatient_notes', 'inpatient_status', 'inpatient_room_note', 'inpatient_confirmed_at', 'inpatient_confirmed_by'] as $col) {
                if (Schema::hasColumn('medical_records', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
        Schema::table('referrals', function (Blueprint $table) {
            foreach (['suggested_hospital', 'destination_hospital', 'letter_number', 'issued_at', 'issued_by'] as $col) {
                if (Schema::hasColumn('referrals', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};