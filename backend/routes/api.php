<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DoctorController;
use App\Http\Controllers\Api\PolyclinicController;
use App\Http\Controllers\Api\VisitController;
use App\Http\Controllers\Api\QueueController;
use App\Http\Controllers\Api\MedicalRecordController;
use App\Http\Controllers\Api\MedicineController;
use App\Http\Controllers\Api\PrescriptionController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\DoctorScheduleController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\PetugasController;
use App\Http\Controllers\Api\ReferralController;
use App\Http\Controllers\Api\AdminMessageController;
use App\Http\Controllers\Api\StaffScheduleController;
use App\Http\Controllers\Api\FollowupController;

//routes publik
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::get('/polyclinics', [PolyclinicController::class, 'index']);
Route::get('/polyclinics/{id}', [PolyclinicController::class, 'show']);

Route::get('/doctors', [DoctorController::class, 'index']);
Route::get('/doctors/{id}', [DoctorController::class, 'show']);
Route::get('/schedules/today', [DoctorScheduleController::class, 'today']);


//routes proteksi (harus login)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::post('/visits', [VisitController::class, 'store']);
    Route::get('/visits/my', [VisitController::class, 'myVisits']);
    Route::get('/visits/{id}/queue', [VisitController::class, 'queueStatus']);

    Route::get('/appointments/availability', [AppointmentController::class, 'availability']);
    Route::post('/appointments', [AppointmentController::class, 'store']);
    Route::get('/appointments/my', [AppointmentController::class, 'myAppointments']);
    Route::get('/appointments/today', [AppointmentController::class, 'today'])
        ->middleware('role:dokter,petugas,admin');
    Route::patch('/appointments/{id}/check-in', [AppointmentController::class, 'checkIn'])
        ->middleware('role:pasien,petugas,admin');
    Route::patch('/appointments/{id}/cancel', [AppointmentController::class, 'cancel'])
        ->middleware('role:pasien,petugas,admin');

    Route::patch('/patients/{id}', [PatientController::class, 'update'])
        ->middleware('role:pasien,petugas,admin');

    Route::middleware('role:dokter,petugas,admin')->group(function () {
        Route::get('/queues/today', [QueueController::class, 'today']);
        Route::patch('/queues/{id}/call', [QueueController::class, 'call']);
    });

    Route::patch('/queues/{id}/start', [QueueController::class, 'start'])
        ->middleware('role:dokter');

    Route::get('/petugas/queues/today', [PetugasController::class, 'queuesToday'])
        ->middleware('role:petugas,admin');
    Route::post('/petugas/queues/{id}/call', [PetugasController::class, 'call'])
        ->middleware('role:petugas,admin');
    Route::patch('/petugas/queues/{id}/start', [PetugasController::class, 'start'])
        ->middleware('role:petugas,admin');

    Route::post('/medical-records', [MedicalRecordController::class, 'store'])
        ->middleware('role:dokter');

    // Diagnosis lengkap hanya untuk dokter (dan admin); petugas tidak melihat diagnosis
    Route::get('/patients/{id}/medical-records', [MedicalRecordController::class, 'history'])
        ->middleware('role:dokter,admin');

    Route::get('/medicines', [MedicineController::class, 'index'])
        ->middleware('role:dokter,farmasi,petugas,admin');
    Route::patch('/medicines/{id}/stock', [MedicineController::class, 'updateStock'])
        ->middleware('role:farmasi,admin');

    Route::get('/patients', [PatientController::class, 'index'])
        ->middleware('role:dokter,petugas,admin');
    Route::get('/patients/{id}', [PatientController::class, 'show'])
        ->middleware('role:dokter,petugas,admin');

    Route::get('/petugas/pasien', [PetugasController::class, 'index'])
        ->middleware('role:petugas,admin');
    Route::get('/petugas/pasien/{id}', [PetugasController::class, 'show'])
        ->middleware('role:petugas,admin');
    Route::patch('/petugas/pasien/{id}/allergies', [PetugasController::class, 'updateAllergies'])
        ->middleware('role:petugas,admin');

    Route::middleware('role:farmasi,admin')->group(function () {
        Route::get('/prescriptions', [PrescriptionController::class, 'index']);
        Route::get('/prescriptions/{id}', [PrescriptionController::class, 'show']);
        Route::patch('/prescriptions/{id}/process', [PrescriptionController::class, 'process']);
        Route::patch('/prescriptions/{id}/hold', [PrescriptionController::class, 'hold']);
        Route::patch('/prescriptions/{id}/complete', [PrescriptionController::class, 'complete']);
    });

    Route::middleware('role:petugas,admin')->group(function () {
        Route::get('/payments', [PaymentController::class, 'index']);
        Route::post('/payments', [PaymentController::class, 'store']);
        Route::patch('/payments/{id}/pay', [PaymentController::class, 'pay']);
        Route::get('/petugas/payments/{id}', [PetugasController::class, 'showPayment']);
        Route::post('/payments/{id}/snap-token', [PaymentController::class, 'createSnapToken']);
        Route::patch('/payments/{id}/midtrans-confirm', [PaymentController::class, 'confirmMidtrans']);
    });

    Route::get('/payments/{id}', [PaymentController::class, 'show'])
        ->middleware('role:pasien,petugas,admin');

    Route::middleware('role:admin')->group(function () {
        Route::post('/polyclinics', [PolyclinicController::class, 'store']);
        Route::put('/polyclinics/{id}', [PolyclinicController::class, 'update']);
        Route::delete('/polyclinics/{id}', [PolyclinicController::class, 'destroy']);

        Route::post('/doctors', [DoctorController::class, 'store']);
        Route::put('/doctors/{id}', [DoctorController::class, 'update']);
        Route::delete('/doctors/{id}', [DoctorController::class, 'destroy']);

        Route::get('/schedules', [DoctorScheduleController::class, 'index']);
        Route::post('/schedules', [DoctorScheduleController::class, 'store']);
        Route::put('/schedules/{id}', [DoctorScheduleController::class, 'update']);
        Route::delete('/schedules/{id}', [DoctorScheduleController::class, 'destroy']);

        Route::post('/staff-schedules', [StaffScheduleController::class, 'store']);
        Route::put('/staff-schedules/{id}', [StaffScheduleController::class, 'update']);
        Route::delete('/staff-schedules/{id}', [StaffScheduleController::class, 'destroy']);

        Route::apiResource('users', UserController::class)->except(['show']);
        Route::get('/audit-logs', [AuditLogController::class, 'index']);

        Route::get('/admin-messages', [AdminMessageController::class, 'index']);
        Route::patch('/admin-messages/{id}/read', [AdminMessageController::class, 'markAsRead']);
        Route::delete('/admin-messages/{id}', [AdminMessageController::class, 'destroy']);
    });

    Route::get('/staff-schedules', [StaffScheduleController::class, 'index'])
        ->middleware('role:admin,petugas,farmasi');

    Route::post('/admin-messages', [AdminMessageController::class, 'store'])
        ->middleware('role:petugas,farmasi,dokter,admin');

    Route::middleware('role:admin,farmasi')->group(function () {
        Route::patch('/medicines/{id}/activate', [MedicineController::class, 'activate']);
        Route::apiResource('medicines', MedicineController::class)->except(['index']);
    });

    Route::get('/dashboard/doctor', [DashboardController::class, 'doctor'])
        ->middleware('role:dokter');
    Route::get('/dashboard/pharmacy', [DashboardController::class, 'pharmacy'])
        ->middleware('role:farmasi,admin');
    Route::get('/dashboard/admin', [DashboardController::class, 'admin'])
        ->middleware('role:admin');

    // Rujukan: pasien hanya membaca miliknya; ubah/hapus hanya dokter pemilik atau admin
    Route::get('/referrals', [ReferralController::class, 'index'])
        ->middleware('role:pasien,dokter,admin');
    Route::get('/referrals/{id}', [ReferralController::class, 'show'])
        ->middleware('role:pasien,dokter,admin');
    Route::post('/referrals', [ReferralController::class, 'store'])
        ->middleware('role:dokter');
    Route::patch('/referrals/{id}', [ReferralController::class, 'update'])
        ->middleware('role:dokter,admin');
    Route::delete('/referrals/{id}', [ReferralController::class, 'destroy'])
        ->middleware('role:dokter,admin');
    Route::get('/referrals/{id}/history', [ReferralController::class, 'history'])
        ->middleware('role:pasien,dokter,admin');
    Route::get('/referrals/{id}/letter', [FollowupController::class, 'letter'])
        ->middleware('role:pasien,dokter,petugas,admin');

    // Tindak lanjut keputusan dokter (petugas)
    Route::get('/petugas/referrals', [PetugasController::class, 'referrals'])
        ->middleware('role:petugas,admin');
    Route::get('/petugas/followups', [FollowupController::class, 'index'])
        ->middleware('role:petugas,admin');
    Route::patch('/petugas/referrals/{id}/issue', [FollowupController::class, 'issueReferral'])
        ->middleware('role:petugas');
    Route::patch('/petugas/inpatients/{id}/confirm', [FollowupController::class, 'confirmInpatient'])
        ->middleware('role:petugas');

    Route::get('/reports', [ReportController::class, 'index'])
        ->middleware('role:admin');
});