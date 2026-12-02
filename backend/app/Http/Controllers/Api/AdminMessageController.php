<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminMessage;
use Illuminate\Http\Request;

class AdminMessageController extends Controller
{
    // GET /api/admin-messages (khusus admin)
    public function index(Request $request)
    {
        $query = AdminMessage::with('sender:id,name,email,role')->latest();

        if ($request->filled('role') && $request->role !== 'all') {
            $query->whereRaw('LOWER(sender_role) = ?', [strtolower($request->role)]);
        }

        $messages = $query->get()->map(function ($item) {
            return [
                'id' => $item->id,
                'sender_name' => $item->sender->name ?? 'Pengguna',
                'sender_role' => $item->sender_role,
                'subject' => $item->subject,
                'message' => $item->message,
                'read' => (bool) $item->is_read,
                'created_at' => $item->created_at?->toISOString(),
            ];
        });

        return response()->json(['data' => $messages]);
    }

    // POST /api/admin-messages (petugas, farmasi, dokter)
    public function store(Request $request)
    {
        $validated = $request->validate([
            'subject' => 'nullable|string|max:120',
            'message' => 'required|string|max:2000',
            'role_name' => 'nullable|string|max:30',
        ]);

        $user = $request->user();
        $roleMap = [
            'petugas' => 'Petugas',
            'farmasi' => 'Farmasi',
            'dokter' => 'Dokter',
        ];
        $roleLabel = $validated['role_name'] ?? ($roleMap[strtolower($user->role ?? '')] ?? ucfirst($user->role ?? 'Staf'));

        $msg = AdminMessage::create([
            'sender_id' => $user->id,
            'sender_role' => $roleLabel,
            'subject' => trim($validated['subject'] ?? '') ?: 'Bantuan Sistem',
            'message' => trim($validated['message']),
            'is_read' => false,
        ]);

        return response()->json([
            'message' => 'Pesan berhasil dikirim ke Admin.',
            'data' => [
                'id' => $msg->id,
                'sender_name' => $user->name,
                'sender_role' => $msg->sender_role,
                'subject' => $msg->subject,
                'message' => $msg->message,
                'read' => false,
                'created_at' => $msg->created_at?->toISOString(),
            ],
        ], 201);
    }

    // PATCH /api/admin-messages/{id}/read (khusus admin)
    public function markAsRead($id)
    {
        $msg = AdminMessage::findOrFail($id);
        $msg->update(['is_read' => true]);

        return response()->json(['message' => 'Pesan ditandai sudah dibaca.']);
    }

    // DELETE /api/admin-messages/{id} (khusus admin)
    public function destroy($id)
    {
        $msg = AdminMessage::findOrFail($id);
        $msg->delete();

        return response()->json(['message' => 'Pesan berhasil dihapus.']);
    }
}