<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
        public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'            => 'required|string|max:255',
            'email'           => 'required|email|unique:users,email',
            'phone'           => 'required|string|max:20',
            'password'        => 'required|string|min:8|confirmed',
            'insurance_type'  => 'nullable|in:bpjs,umum',
            'bpjs_number'     => ['nullable', 'required_if:insurance_type,bpjs', 'digits:13'],
        ], [
            'bpjs_number.required_if' => 'Nomor BPJS wajib diisi untuk pasien BPJS.',
            'bpjs_number.digits'      => 'Nomor BPJS harus 13 digit angka.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $insurance = $request->input('insurance_type', 'umum');

        $result = DB::transaction(function () use ($request, $insurance) {
            $user = User::create([
                'name'     => $request->name,
                'email'    => $request->email,
                'password' => $request->password,
                'role'     => 'pasien',
            ]);

            Patient::create([
                'user_id'        => $user->id,
                'phone'          => $request->phone,
                'insurance_type' => $insurance,
                'bpjs_number'    => $insurance === 'bpjs' ? $request->input('bpjs_number') : null,
            ]);

            $token = $user->createToken('auth_token')->plainTextToken;
            return [$user, $token];
        });

        [$user, $token] = $result;

        return response()->json([
            'message' => 'Registrasi berhasil',
            'user'    => $user,
            'token'   => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Email atau password salah',
            ], 401);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil',
            'user'    => $user,
            'token'   => $token,
        ]);
    }

    public function me(Request $request)
    {
        return response()->json($request->user()->load('patient'));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logout berhasil',
        ]);
    }
}
