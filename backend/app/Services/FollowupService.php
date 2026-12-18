<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\Visit;
use Illuminate\Support\Carbon;

class FollowupService
{
    private const DECISION_MAP = [
        'selesai'    => 'rawat_jalan',
        'rawat_inap' => 'rawat_inap',
        'rujukan'    => 'rujukan',
    ];

    public static function iso($value): ?string
    {
        return $value ? Carbon::parse($value)->toIso8601String() : null;
    }

    public function forVisit(Visit $visit): ?array
    {
        $visit->loadMissing(['medicalRecord.prescription', 'payment', 'patient']);

        $record = $visit->medicalRecord;
        if (! $record) {
            return null;
        }

        $decision = self::DECISION_MAP[$record->decision ?: 'selesai'] ?? 'rawat_jalan';

        return match ($decision) {
            'rawat_inap' => $this->rawatInap($record),
            'rujukan'    => $this->rujukan($visit, $record),
            default      => $this->rawatJalan($visit, $record),
        };
    }

    private function card(string $decision, string $stage, string $title, string $message, string $tone, bool $open, array $extra = []): array
    {
        return array_merge([
            'decision'  => $decision,
            'stage'     => $stage,
            'title'     => $title,
            'message'   => $message,
            'tone'      => $tone, // info | warning | success
            'open'      => $open, // true = pasien masih perlu bertindak
            'referral'  => null,
            'inpatient' => null,
        ], $extra);
    }

    private function rawatJalan(Visit $visit, $record): array
    {
        $prescription = $record->prescription;
        $payment      = $visit->payment;
        $isBpjs       = optional($visit->patient)->insurance_type === 'bpjs';
        $unpaid       = ! $isBpjs && $payment && $payment->status !== 'lunas';

        if ($prescription && $prescription->status !== 'selesai') {
            return $this->card('rawat_jalan', 'menunggu_farmasi', 'Menunggu Obat di Farmasi',
                'Pemeriksaan selesai (Rawat Jalan). Resep obat Anda sedang disiapkan oleh bagian Farmasi. Silakan tunggu panggilan di loket pengambilan obat & kasir.',
                'info', true);
        }

        if ($unpaid) {
            $message = $prescription
                ? 'Obat Anda siap diambil. Silakan menuju kasir (Petugas) untuk menyelesaikan pembayaran dan menerima obat.'
                : 'Pemeriksaan selesai (Rawat Jalan). Silakan menuju loket administrasi untuk menyelesaikan administrasi kepulangan.';

            return $this->card('rawat_jalan', 'menunggu_pembayaran', 'Menunggu Pembayaran', $message, 'warning', true);
        }

        $message = $isBpjs
            ? 'Pemeriksaan selesai (Rawat Jalan). Layanan ditanggung BPJS, tidak ada biaya yang perlu dibayar.'
            : 'Pemeriksaan selesai (Rawat Jalan). Terima kasih, semoga lekas sembuh.';

        return $this->card('rawat_jalan', 'selesai', 'Pemeriksaan Selesai', $message, 'success', false);
    }

    private function rawatInap($record): array
    {
        $notes     = trim((string) $record->inpatient_notes);
        $confirmed = $record->inpatient_status === 'dikonfirmasi';
        $inpatient = [
            'notes'        => $notes !== '' ? $notes : null,
            'status'       => $record->inpatient_status,
            'room_note'    => $record->inpatient_room_note,
            'confirmed_at' => self::iso($record->inpatient_confirmed_at),
        ];

        if ($confirmed) {
            $room = trim((string) $record->inpatient_room_note);
            $message = 'Masuk rawat inap / observasi Anda sudah dikonfirmasi oleh Petugas.' . ($room !== '' ? " Penempatan: {$room}." : '');

            return $this->card('rawat_inap', 'dikonfirmasi', 'Rawat Inap Dikonfirmasi', $message, 'success', false, ['inpatient' => $inpatient]);
        }

        $rx = ($record->prescription && $record->prescription->status !== 'selesai')
            ? ' Resep obat/infus Anda sedang disiapkan oleh Farmasi.'
            : '';

        $message = 'Dokter merekomendasikan Rawat Inap / Observasi di Klinik.'
            . ($notes !== '' ? " Instruksi dokter: {$notes}." : '')
            . ' Silakan segera menuju meja Petugas untuk proses administrasi dan penempatan ruang perawatan.'
            . $rx;

        return $this->card('rawat_inap', 'menunggu_konfirmasi', 'Rawat Inap / Observasi', $message, 'warning', true, ['inpatient' => $inpatient]);
    }

    private function rujukan(Visit $visit, $record): array
    {
        $referral = Referral::with('destinationPolyclinic')
            ->where('medical_record_id', $record->id)
            ->latest('id')
            ->first();

        if (! $referral) {
            $referral = Referral::with('destinationPolyclinic')
                ->where('patient_id', $visit->patient_id)
                ->whereDate('created_at', $record->created_at->toDateString())
                ->latest('id')
                ->first();
        }

        if (! $referral) {
            return $this->card('rujukan', 'menunggu_surat', 'Menunggu Surat Rujukan',
                'Dokter memutuskan Anda perlu dirujuk. Silakan menuju meja Petugas untuk proses surat rujukan.',
                'warning', true);
        }

        $poli = optional($referral->destinationPolyclinic)->name ?? '-';
        $data = [
            'id'                   => $referral->id,
            'status'               => $referral->status,
            'destination_poli'     => $poli,
            'suggested_hospital'   => $referral->suggested_hospital,
            'destination_hospital' => $referral->destination_hospital,
            'letter_number'        => $referral->letter_number,
            'issued_at'            => self::iso($referral->issued_at),
            'can_download'         => $referral->status === 'approved',
        ];

        if ($referral->status === 'approved') {
            $issuedToday = $referral->issued_at
                && Carbon::parse($referral->issued_at)->toDateString() === now()->toDateString();

            return $this->card('rujukan', 'surat_terbit', 'Surat Rujukan Terbit',
                "Surat Rujukan Anda ke {$referral->destination_hospital} (Poli {$poli}) telah terbit. Silakan unduh surat rujukan di bawah ini atau ambil berkas fisiknya di loket Petugas.",
                'success', (bool) $issuedToday, ['referral' => $data]);
        }

        if (in_array($referral->status, ['rejected', 'cancelled'], true)) {
            return $this->card('rujukan', 'dibatalkan', 'Rujukan Dibatalkan',
                'Rujukan Anda dibatalkan. Silakan hubungi Petugas atau Dokter untuk informasi lebih lanjut.',
                'warning', false, ['referral' => $data]);
        }

        return $this->card('rujukan', 'menunggu_surat', 'Menunggu Surat Rujukan',
            "Dokter memutuskan Anda perlu dirujuk ke Poli {$poli}. Silakan menuju meja Petugas untuk pencetakan Surat Rujukan ke Rumah Sakit.",
            'warning', true, ['referral' => $data]);
    }
}