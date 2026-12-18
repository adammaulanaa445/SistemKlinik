<?php

return [
    'consultation_fee' => (int) env('CLINIC_CONSULTATION_FEE', 50000),
    'name'    => env('CLINIC_NAME', 'SistemKlinik'),
    'address' => env('CLINIC_ADDRESS', 'Alamat klinik belum diatur'),
    'phone'   => env('CLINIC_PHONE', '-'),
];