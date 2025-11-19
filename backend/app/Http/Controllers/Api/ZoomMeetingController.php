<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\ZoomMeeting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * ZoomMeetingController
 * 
 * Controller untuk mengelola:
 * 1. Kalender zoom (cek ketersediaan) - untuk user dan admin
 * 2. Membuat meeting zoom di akun Zoom Pro BPS - teknisi zoom
 * 3. Menampilkan data meeting zoom untuk user
 */
class ZoomMeetingController extends Controller
{
    /**
     * Kalender zoom - tampilkan semua meeting yang sudah di-approve.
     * Digunakan untuk:
     * 1. Pegawai melihat ketersediaan zoom sebelum membuat tiket
     * 2. Admin melihat jadwal zoom yang sudah dibuat
     */
    public function calendar(Request $request)
    {
        $month = $request->query('month', now()->month);
        $year = $request->query('year', now()->year);

        // Query meeting zoom dalam bulan tertentu
        $meetings = ZoomMeeting::whereYear('meeting_date', $year)
            ->whereMonth('meeting_date', $month)
            ->where('status', '!=', 'cancelled')
            ->orderBy('meeting_date')
            ->orderBy('start_time')
            ->get()
            ->map(function ($meeting) {
                return $meeting->getCalendarDisplayAttribute();
            });

        return response()->json([
            'success' => true,
            'month' => $month,
            'year' => $year,
            'meetings' => $meetings,
        ]);
    }

    /**
     * Cek ketersediaan zoom pada tanggal dan jam tertentu.
     * Gunakan endpoint ini sebelum membuat tiket untuk memastikan jadwal tidak bentrok.
     */
    public function checkAvailability(Request $request)
    {
        $request->validate([
            'meeting_date' => 'required|date_format:Y-m-d',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
        ]);

        $date = $request->input('meeting_date');
        $startTime = $request->input('start_time');
        $endTime = $request->input('end_time');

        // Cek apakah ada meeting yang bentrok
        $conflict = ZoomMeeting::where('meeting_date', $date)
            ->where('status', '!=', 'cancelled')
            ->where(function ($query) use ($startTime, $endTime) {
                // Logic: (Start A < End B) AND (End A > Start B)
                $query->where('start_time', '<', $endTime)
                      ->where('end_time', '>', $startTime);
            })
            ->first();

        return response()->json([
            'success' => true,
            'available' => is_null($conflict),
            'conflicting_meeting' => $conflict ? [
                'title' => $conflict->meeting_title,
                'start_time' => $conflict->start_time->format('H:i'),
                'end_time' => $conflict->end_time->format('H:i'),
                'requester' => $conflict->requestedBy->name,
            ] : null,
        ]);
    }

    /**
     * Tampilkan detail meeting zoom untuk user/pegawai.
     * User bisa melihat link, passcode, dan host key di sini.
     */
    public function show($id)
    {
        $meeting = ZoomMeeting::findOrFail($id);

        // Authorization: hanya user yang membuat tiket atau admin yang bisa lihat
        $user = auth()->user();
        if ($user->id !== $meeting->user_id && !$user->isAdminLayanan()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        return response()->json([
            'success' => true,
            'meeting' => [
                'id' => $meeting->id,
                'title' => $meeting->meeting_title,
                'topic' => $meeting->meeting_topic,
                'date' => $meeting->meeting_date->format('Y-m-d'),
                'start_time' => $meeting->start_time->format('H:i'),
                'end_time' => $meeting->end_time->format('H:i'),
                'meeting_id' => $meeting->meeting_id,
                'meeting_link' => $meeting->meeting_link,
                'passcode' => $meeting->passcode,
                'host_key' => $meeting->host_key,
                'status' => $meeting->status,
            ],
        ]);
    }

    /**
     * Admin Layanan: Buat meeting zoom di akun Zoom Pro BPS.
     * 
     * Endpoint ini dipanggil oleh admin layanan setelah approve tiket zoom.
     * Admin layanan yang mengelola zoom harus sudah dikonfigurasi dengan
     * email akun Zoom Pro BPS di field zoom_account_email.
     * 
     * Proses:
     * 1. Validasi tiket dan ketersediaan
     * 2. Integrasi dengan Zoom API untuk create meeting
     * 3. Simpan meeting data ke database
     * 4. Update tiket dengan data meeting
     */
    public function createZoomMeeting(Request $request)
    {
        $user = auth()->user();

        // Authorization: hanya admin layanan yang sudah configure zoom
        if (!$user->isZoomAdministrator()) {
            return response()->json([
                'error' => 'Anda bukan admin layanan atau belum dikonfigurasi untuk mengelola zoom.'
            ], 403);
        }

        $request->validate([
            'ticket_id' => 'required|uuid|exists:tickets,id',
            'meeting_topic' => 'required|string|max:255',
            'max_participants' => 'nullable|integer|min:2',
            'co_hosts' => 'nullable|array',
            'co_hosts.*.name' => 'required_with:co_hosts|string',
            'co_hosts.*.email' => 'required_with:co_hosts|email',
        ]);

        $ticket = Ticket::findOrFail($request->input('ticket_id'));

        // Validasi: tiket harus tipe zoom_meeting dan status approved
        if ($ticket->type !== 'zoom_meeting') {
            return response()->json(['error' => 'Tiket bukan tipe zoom_meeting'], 400);
        }

        if ($ticket->status !== 'approved') {
            return response()->json(['error' => 'Tiket belum di-approve'], 400);
        }

        // Cek ketersediaan
        $conflict = ZoomMeeting::where('meeting_date', $ticket->zoom_date)
            ->where('status', '!=', 'cancelled')
            ->where(function ($query) use ($ticket) {
                $query->where('start_time', '<', $ticket->zoom_end_time)
                      ->where('end_time', '>', $ticket->zoom_start_time);
            })
            ->first();

        if ($conflict) {
            return response()->json([
                'error' => 'Jadwal bentrok dengan meeting yang sudah ada',
                'conflicting_meeting' => $conflict->meeting_title,
            ], 409);
        }

        try {
            // TODO: Integrasi dengan Zoom API untuk create meeting
            // Untuk sekarang, generate data dummy
            $meetingData = $this->createZoomMeetingViaAPI(
                $user,
                $ticket,
                $request->input('meeting_topic'),
                $request->input('co_hosts', []),
                $request->input('max_participants')
            );

            // Simpan meeting ke database
            $meeting = ZoomMeeting::create([
                'ticket_id' => $ticket->id,
                'user_id' => $ticket->user_id,
                'created_by' => $user->id,
                'meeting_title' => $ticket->title,
                'meeting_topic' => $request->input('meeting_topic'),
                'meeting_date' => $ticket->zoom_date,
                'start_time' => $ticket->zoom_start_time,
                'end_time' => $ticket->zoom_end_time,
                'meeting_id' => $meetingData['meeting_id'],
                'meeting_link' => $meetingData['meeting_link'],
                'passcode' => $meetingData['passcode'],
                'host_key' => $meetingData['host_key'],
                'max_participants' => $request->input('max_participants'),
                'co_hosts' => $request->input('co_hosts'),
                'requester_name' => $ticket->user_name_snapshot,
                'requester_email' => $ticket->user_email_snapshot,
                'requester_unit' => $ticket->unit_kerja_snapshot,
                'status' => 'scheduled',
            ]);

            // Update tiket dengan data meeting
            $ticket->update([
                'status' => 'resolved',
                'meeting_link' => $meetingData['meeting_link'],
                'meeting_id' => $meetingData['meeting_id'],
                'passcode' => $meetingData['passcode'],
                'host_key' => $meetingData['host_key'],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Meeting zoom berhasil dibuat',
                'meeting' => $meeting,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Gagal membuat meeting zoom: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * TODO: Integrasi dengan Zoom API.
     * Untuk sekarang, generate data dummy untuk testing.
     */
    private function createZoomMeetingViaAPI($user, $ticket, $topic, $coHosts = [], $maxParticipants = null)
    {
        // Placeholder: Integrasi dengan Zoom API
        // URL: https://marketplace.zoom.us/docs/api-reference/zoom-api/meetings/meetingcreate

        return [
            'meeting_id' => Str::random(9) . rand(10000000, 99999999),
            'meeting_link' => 'https://us02web.zoom.us/j/' . Str::random(9) . rand(10000000, 99999999),
            'passcode' => str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT),
            'host_key' => Str::random(6),
        ];
    }

    /**
     * Update status meeting zoom (e.g., completed, cancelled).
     * Hanya admin yang bisa update.
     */
    public function updateStatus(Request $request, $id)
    {
        $user = auth()->user();

        if (!$user->isAdminLayanan()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $request->validate([
            'status' => 'required|in:scheduled,in_progress,completed,cancelled',
            'cancellation_reason' => 'required_if:status,cancelled|string|max:500',
        ]);

        $meeting = ZoomMeeting::findOrFail($id);
        $meeting->update([
            'status' => $request->input('status'),
            'cancellation_reason' => $request->input('cancellation_reason'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Status meeting berhasil diperbarui',
            'meeting' => $meeting,
        ]);
    }
}
