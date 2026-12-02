<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StaffSchedule;
use App\Models\User;
use Illuminate\Http\Request;

class StaffScheduleController extends Controller
{
    // GET /api/staff-schedules (admin bisa lihat semua/filter role, petugas & farmasi lihat miliknya)
    public function index(Request $request)
    {
        $user = $request->user();
        $query = StaffSchedule::with('user:id,name,email,role')
            ->orderByRaw("FIELD(day_of_week, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu')")
            ->orderBy('start_time');

        if ($user->role === 'admin') {
            if ($request->filled('role') && in_array(strtolower($request->role), ['petugas', 'farmasi'])) {
                $query->where('role', strtolower($request->role));
            }
        } else {
            $query->where('user_id', $user->id);
        }

        $items = $query->get()->map(function ($s) {
            return [
                'id' => $s->id,
                'user_id' => $s->user_id,
                'staff_name' => $s->user->name ?? '-',
                'staff_email' => $s->user->email ?? '-',
                'role' => $s->role,
                'shift_name' => $s->shift_name,
                'day_of_week' => $s->day_of_week,
                'start_time' => $s->start_time,
                'end_time' => $s->end_time,
                'notes' => $s->notes ?? '',
            ];
        });

        // Daftar user petugas & farmasi untuk dropdown di Data Master Admin
        $staffOptions = [];
        if ($user->role === 'admin') {
            $staffOptions = User::whereIn('role', ['petugas', 'farmasi'])
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role']);
        }

        return response()->json([
            'data' => $items,
            'staff_options' => $staffOptions,
        ]);
    }

    // POST /api/staff-schedules (admin)
    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'shift_name' => 'nullable|string|max:50',
            'day_of_week' => 'required|string|max:20',
            'start_time' => 'required|string|max:10',
            'end_time' => 'required|string|max:10',
            'notes' => 'nullable|string|max:255',
        ]);

        $staffUser = User::findOrFail($validated['user_id']);
        if (! in_array($staffUser->role, ['petugas', 'farmasi'])) {
            return response()->json(['message' => 'Pengguna harus ber-role petugas atau farmasi.'], 422);
        }

        $schedule = StaffSchedule::create([
            'user_id' => $staffUser->id,
            'role' => $staffUser->role,
            'shift_name' => trim($validated['shift_name'] ?? '') ?: 'Shift Reguler',
            'day_of_week' => $validated['day_of_week'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'notes' => trim($validated['notes'] ?? ''),
        ]);

        return response()->json([
            'message' => 'Jadwal staf berhasil ditambahkan.',
            'data' => $schedule,
        ], 201);
    }

    // PUT /api/staff-schedules/{id} (admin)
    public function update(Request $request, $id)
    {
        $schedule = StaffSchedule::findOrFail($id);

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'shift_name' => 'nullable|string|max:50',
            'day_of_week' => 'required|string|max:20',
            'start_time' => 'required|string|max:10',
            'end_time' => 'required|string|max:10',
            'notes' => 'nullable|string|max:255',
        ]);

        $staffUser = User::findOrFail($validated['user_id']);
        if (! in_array($staffUser->role, ['petugas', 'farmasi'])) {
            return response()->json(['message' => 'Pengguna harus ber-role petugas atau farmasi.'], 422);
        }

        $schedule->update([
            'user_id' => $staffUser->id,
            'role' => $staffUser->role,
            'shift_name' => trim($validated['shift_name'] ?? '') ?: 'Shift Reguler',
            'day_of_week' => $validated['day_of_week'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'notes' => trim($validated['notes'] ?? ''),
        ]);

        return response()->json([
            'message' => 'Jadwal staf berhasil diperbarui.',
            'data' => $schedule,
        ]);
    }

    // DELETE /api/staff-schedules/{id} (admin)
    public function destroy($id)
    {
        $schedule = StaffSchedule::findOrFail($id);
        $schedule->delete();

        return response()->json(['message' => 'Jadwal staf berhasil dihapus.']);
    }
}