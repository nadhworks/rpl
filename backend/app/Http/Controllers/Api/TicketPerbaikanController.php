<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Asset;
use App\Models\WorkOrder;
use App\Models\KartuKendali;
use App\Models\KartuKendaliEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class TicketPerbaikanController extends Controller
{
    /**
     * GET /my-tickets
     * Menampilkan daftar tiket milik user yang sedang login.
     */
    public function index()
    {
        $tickets = Ticket::where('user_id', Auth::id())
            ->latest()
            ->get();
            
        return response()->json($tickets);
    }

    /**
     * GET /tickets/{id}
     * Menampilkan detail satu tiket.
     */
    public function show($id)
    {
        // Load relasi yang dibutuhkan (timeline, asset, dll)
        $ticket = Ticket::with(['timeline', 'asset', 'workOrders'])
            ->findOrFail($id);

        // Cek otorisasi (opsional: hanya pemilik atau admin yang boleh lihat)
        // if ($ticket->user_id !== Auth::id() && !Auth::user()->hasRole('admin')) { ... }

        return response()->json($ticket);
    }

    /**
     * POST /tickets/perbaikan
     * Pegawai Mengajukan Tiket (Langkah 1)
     */
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string',
            'description' => 'required|string',
            'asset_identifier' => 'required', // Bisa ID atau Kode Barang
            'location' => 'required|string',
            'problem_type' => 'required|in:hardware,software,lainnya',
            // 'attachments' => 'array', // Implementasi upload file nanti
        ]);

        // Cari Asset berdasarkan ID atau Kode
        $asset = Asset::where('id', $request->asset_identifier)
                      ->orWhere('kode_barang', $request->asset_identifier)
                      ->first();

        if (!$asset) {
            return response()->json(['message' => 'Aset tidak ditemukan'], 404);
        }

        $ticket = Ticket::create([
            'ticket_number' => 'T-' . time(), 
            'title' => $request->title,
            'description' => $request->description,
            'type' => 'perbaikan',
            'status' => 'submitted',
            'user_id' => Auth::id(),
            'asset_id' => $asset->id,
            'location' => $request->location,
            'problem_type' => $request->problem_type,
            // Snapshot data user saat ini
            'user_name_snapshot' => Auth::user()->name,
            'unit_kerja_snapshot' => Auth::user()->unit_kerja,
        ]);

        // Log awal
        $this->logTimeline($ticket, 'submitted', Auth::user()->name, 'Tiket berhasil dibuat');

        return response()->json(['message' => 'Tiket berhasil diajukan', 'data' => $ticket], 201);
    }

    /**
     * POST /tickets/{id}/assign
     * Admin Layanan Assign ke Teknisi (Langkah 2)
     */
    public function assignTechnician(Request $request, $id)
    {
        $ticket = Ticket::findOrFail($id);

        // Cari teknisi dengan jumlah tiket aktif paling sedikit
        // Pastikan kolom 'roles' di user berbentuk JSON array ["teknisi"]
        $technician = User::whereJsonContains('roles', 'teknisi')
            ->withCount(['assignedTickets' => function ($query) {
                $query->whereIn('status', ['assigned', 'in_progress']);
            }])
            ->orderBy('assigned_tickets_count', 'asc')
            ->first();

        if (!$technician) {
            return response()->json(['message' => 'Tidak ada teknisi tersedia'], 404);
        }

        $ticket->update([
            'assigned_to' => $technician->id,
            'status' => 'assigned'
        ]);

        // Log ke Timeline
        $this->logTimeline($ticket, 'assigned', Auth::user()->name, "Tiket ditugaskan ke {$technician->name}");

        return response()->json(['message' => "Tiket ditugaskan ke {$technician->name}"]);
    }

    /**
     * POST /tickets/{id}/diagnose
     * Teknisi Diagnosa & Request Sparepart/Vendor (Langkah 3, 5, 6)
     */
    public function diagnose(Request $request, $id)
    {
        $request->validate([
            'problem_type' => 'required|in:hardware,software,lainnya',
            'description' => 'required|string', // Update deskripsi diagnosa
            'action_type' => 'required|in:direct_repair,need_sparepart,need_vendor,unrepairable',
            'items' => 'required_if:action_type,need_sparepart|array', 
            'vendor_info' => 'required_if:action_type,need_vendor|array', 
            'unrepairable_reason' => 'required_if:action_type,unrepairable|string',
        ]);

        $ticket = Ticket::findOrFail($id);
        
        DB::transaction(function () use ($request, $ticket) {
            // Update diagnosa teknisi
            $ticket->update([
                'problem_type' => $request->problem_type,
                'description' => $ticket->description . "\n\n[Diagnosa Teknisi]: " . $request->description,
                'status' => 'in_progress',
            ]);
            
            $this->logTimeline($ticket, 'diagnosed', Auth::user()->name, 'Teknisi melakukan diagnosa: ' . $request->action_type);

            // Cabang Logika Berdasarkan Tindakan
            switch ($request->action_type) {
                case 'direct_repair':
                    // Lanjut perbaikan langsung
                    break;

                case 'need_sparepart': 
                    WorkOrder::create([
                        'ticket_id' => $ticket->id,
                        'type' => 'sparepart',
                        'status' => 'requested',
                        'created_by' => Auth::id(),
                        'items' => $request->items, 
                    ]);
                    $ticket->update(['status' => 'on_hold']); 
                    $this->logTimeline($ticket, 'on_hold', Auth::user()->name, 'Menunggu Sparepart');
                    break;

                case 'need_vendor': 
                    WorkOrder::create([
                        'ticket_id' => $ticket->id,
                        'type' => 'vendor',
                        'status' => 'requested',
                        'created_by' => Auth::id(),
                        'vendor_info' => $request->vendor_info,
                    ]);
                    $ticket->update(['status' => 'on_hold']); 
                    $this->logTimeline($ticket, 'on_hold', Auth::user()->name, 'Menunggu Vendor');
                    break;

                case 'unrepairable': 
                    $this->processCompletion($ticket, 'unrepairable', $request->unrepairable_reason);
                    break;
            }
        });

        return response()->json(['message' => 'Diagnosa berhasil disimpan']);
    }

    /**
     * POST /tickets/{id}/complete
     * Penyelesaian & Pengisian Kartu Kendali
     */
    public function completeRepair(Request $request, $id)
    {
        $request->validate([
            'status_outcome' => 'required|in:resolved,unrepairable', 
            'remarks' => 'nullable|string', 
            'spareparts_used' => 'nullable|array', 
        ]);

        $ticket = Ticket::findOrFail($id);

        DB::transaction(function () use ($request, $ticket) {
            $this->processCompletion(
                $ticket, 
                $request->status_outcome, 
                $request->remarks, 
                $request->spareparts_used
            );
        });

        return response()->json(['message' => 'Perbaikan selesai, Kartu Kendali diperbarui.']);
    }

    // ---------------------------------------------------
    // HELPER FUNCTIONS
    // ---------------------------------------------------

    private function processCompletion($ticket, $outcome, $remarks = null, $spareparts = [])
    {
        $asset = Asset::find($ticket->asset_id);
        
        if (!$asset) {
             throw ValidationException::withMessages(['asset' => 'Aset tidak ditemukan untuk kartu kendali.']);
        }

        // 1. Update Status Tiket
        if ($outcome === 'unrepairable') { 
            $ticket->update([
                'status' => 'closed_unrepairable', 
                'unrepairable_reason' => $remarks
            ]);
            $asset->update(['kondisi' => 'Rusak Berat']);
            
        } else { 
            $ticket->update(['status' => 'resolved']); 
        }

        // 2. LOGIKA KARTU KENDALI
        $kartuKendali = KartuKendali::firstOrCreate(
            ['asset_id' => $asset->id],
            [
                'asset_code_snapshot' => $asset->kode_barang,
                'asset_name_snapshot' => $asset->nama_barang
            ]
        );

        // 3. Buat Entry Baru di Kartu Kendali
        KartuKendaliEntry::create([
            'kartu_kendali_id' => $kartuKendali->id,
            'ticket_id' => $ticket->id,
            'date' => now(),
            'created_by' => Auth::id(),
            'remarks' => ($outcome === 'unrepairable' ? '[RUSAK BERAT] ' : '[PERBAIKAN] ') . $remarks,
            'items_snapshot' => $spareparts,
        ]);

        // 4. Log Timeline
        $this->logTimeline($ticket, 'resolved', Auth::user()->name, "Pekerjaan selesai. Status: " . $outcome);
    }

    private function logTimeline($ticket, $action, $actor, $details)
    {
        $ticket->timeline()->create([
            'action' => $action,
            'actor' => $actor,
            'details' => $details
        ]);
    }
}