<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\Asset;
use App\Models\SparePartRequest;
use App\Models\VendorRequest;
use App\Models\Vendor;
use App\Services\RepairService;
use Illuminate\Http\Request;

/**
 * RepairTicketController
 * 
 * Controller untuk mengelola alur perbaikan barang.
 * 
 * Endpoints:
 * - Pegawai: Create tiket, close tiket
 * - Admin Layanan: Assign tiket, approve sparepart/vendor, verify
 * - Teknisi: Update diagnosa, request sparepart/vendor, complete repair
 */
class RepairTicketController extends Controller
{
    protected $repairService;

    public function __construct(RepairService $repairService)
    {
        $this->repairService = $repairService;
    }

    /**
     * Pegawai: Buat tiket perbaikan barang.
     */
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'asset_id' => 'required|uuid|exists:assets,id',
            'problem_category' => 'required|in:hardware,software,lainnya',
            'severity' => 'required|in:low,normal,high,critical',
            'location' => 'nullable|string',
        ]);

        try {
            $asset = Asset::findOrFail($request->input('asset_id'));
            
            $ticket = $this->repairService->createRepairTicket(
                auth()->user(),
                $request->input('title'),
                $request->input('description'),
                $asset,
                $request->input('problem_category'),
                $request->input('severity'),
                $request->input('location')
            );

            // Auto assign ke teknisi
            $this->repairService->assignToTechnician($ticket);

            return response()->json([
                'success' => true,
                'message' => 'Tiket perbaikan berhasil dibuat',
                'ticket' => $ticket->load('asset', 'assignedTo', 'user'),
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Lihat detail tiket perbaikan.
     */
    public function show($id)
    {
        $ticket = Ticket::with(['asset', 'user', 'assignedTo', 'sparePartRequests', 'vendorRequests', 'timeline'])
            ->findOrFail($id);

        // Authorization
        $user = auth()->user();
        if ($user->id !== $ticket->user_id && $user->id !== $ticket->assigned_to && !$user->isAdminLayanan()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        return response()->json([
            'success' => true,
            'ticket' => $ticket,
        ]);
    }

    /**
     * Teknisi: Update diagnosa masalah.
     */
    public function updateDiagnosis(Request $request, $id)
    {
        $user = auth()->user();
        $ticket = Ticket::findOrFail($id);

        // Authorization: hanya teknisi yang di-assign
        if ($user->id !== $ticket->assigned_to || $ticket->type !== 'perbaikan') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $request->validate([
            'diagnosis_description' => 'required|string',
            'problem_category' => 'required|in:hardware,software,lainnya',
            'repair_method' => 'required|in:direct,sparepart,vendor,unrepairable',
        ]);

        try {
            $ticket = $this->repairService->updateDiagnosis(
                $ticket,
                $request->input('diagnosis_description'),
                $request->input('problem_category'),
                $request->input('repair_method')
            );

            return response()->json([
                'success' => true,
                'message' => 'Diagnosa berhasil diperbarui',
                'ticket' => $ticket,
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Teknisi: Selesaikan perbaikan direct (tanpa sparepart/vendor).
     */
    public function completeDirectRepair(Request $request, $id)
    {
        $user = auth()->user();
        $ticket = Ticket::findOrFail($id);

        if ($user->id !== $ticket->assigned_to) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $request->validate([
            'result_description' => 'required|string',
        ]);

        try {
            $ticket = $this->repairService->completeDirectRepair(
                $ticket,
                $request->input('result_description')
            );

            return response()->json([
                'success' => true,
                'message' => 'Perbaikan berhasil diselesaikan',
                'ticket' => $ticket,
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Teknisi: Request sparepart.
     */
    public function requestSparepart(Request $request, $id)
    {
        $user = auth()->user();
        $ticket = Ticket::findOrFail($id);

        if ($user->id !== $ticket->assigned_to) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $request->validate([
            'items' => 'required|array',
            'items.*.name' => 'required|string',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.unit' => 'required|string',
            'items.*.estimated_price' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        try {
            $sparePartRequest = $this->repairService->requestSparepart(
                $ticket,
                $request->input('items'),
                $request->input('notes')
            );

            return response()->json([
                'success' => true,
                'message' => 'Permintaan sparepart berhasil dibuat',
                'request' => $sparePartRequest,
            ], 201);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Admin: Approve sparepart request.
     */
    public function approveSparepart(Request $request, $id)
    {
        $user = auth()->user();

        if (!$user->isAdminLayanan()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $sparePartRequest = SparePartRequest::findOrFail($id);

        try {
            $sparePartRequest = $this->repairService->approveSparePartRequest($sparePartRequest, $user);

            return response()->json([
                'success' => true,
                'message' => 'Permintaan sparepart berhasil di-approve',
                'request' => $sparePartRequest,
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Teknisi: Terima sparepart yang sudah diadakan.
     */
    public function receiveSparepart(Request $request, $id)
    {
        $user = auth()->user();
        $sparePartRequest = SparePartRequest::with('ticket')->findOrFail($id);

        if ($user->id !== $sparePartRequest->ticket->assigned_to) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $request->validate([
            'actual_prices' => 'nullable|array',
            'actual_prices.*' => 'numeric|min:0',
        ]);

        try {
            $sparePartRequest = $this->repairService->receiveSparepart(
                $sparePartRequest,
                $user,
                $request->input('actual_prices', [])
            );

            return response()->json([
                'success' => true,
                'message' => 'Sparepart berhasil diterima',
                'request' => $sparePartRequest,
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Teknisi: Request vendor.
     */
    public function requestVendor(Request $request, $id)
    {
        $user = auth()->user();
        $ticket = Ticket::findOrFail($id);

        if ($user->id !== $ticket->assigned_to) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $request->validate([
            'vendor_id' => 'required|uuid|exists:vendors,id',
            'problem_description' => 'required|string',
            'scope_of_work' => 'nullable|string',
            'estimated_days' => 'nullable|integer|min:1',
            'estimated_cost' => 'nullable|numeric|min:0',
        ]);

        try {
            $vendorRequest = $this->repairService->requestVendor(
                $ticket,
                $request->input('vendor_id'),
                $request->input('problem_description'),
                $request->input('scope_of_work'),
                $request->input('estimated_days'),
                $request->input('estimated_cost')
            );

            return response()->json([
                'success' => true,
                'message' => 'Permintaan vendor berhasil dibuat',
                'request' => $vendorRequest->load('vendor'),
            ], 201);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Admin: Schedule vendor.
     */
    public function scheduleVendor(Request $request, $id)
    {
        $user = auth()->user();

        if (!$user->isAdminLayanan()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $vendorRequest = VendorRequest::findOrFail($id);

        $request->validate([
            'scheduled_date' => 'required|date_format:Y-m-d',
            'time_start' => 'required|date_format:H:i',
            'time_end' => 'required|date_format:H:i|after:time_start',
        ]);

        try {
            $vendorRequest = $this->repairService->scheduleVendor(
                $vendorRequest,
                $user,
                $request->input('scheduled_date'),
                $request->input('time_start'),
                $request->input('time_end')
            );

            return response()->json([
                'success' => true,
                'message' => 'Vendor berhasil di-schedule',
                'request' => $vendorRequest,
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Admin: Verify hasil perbaikan vendor.
     */
    public function verifyVendorWork(Request $request, $id)
    {
        $user = auth()->user();

        if (!$user->isAdminLayanan()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $vendorRequest = VendorRequest::findOrFail($id);

        $request->validate([
            'result' => 'required|in:repaired,partially_repaired,not_repaired',
            'actual_cost' => 'nullable|numeric|min:0',
            'rating' => 'nullable|integer|min:1|max:5',
            'notes' => 'nullable|string',
        ]);

        try {
            $vendorRequest = $this->repairService->verifyVendorWork(
                $vendorRequest,
                $user,
                $request->input('result'),
                $request->input('actual_cost'),
                $request->input('rating'),
                $request->input('notes')
            );

            return response()->json([
                'success' => true,
                'message' => 'Hasil vendor berhasil diverifikasi',
                'request' => $vendorRequest,
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Teknisi: Tandai barang tidak bisa diperbaiki.
     */
    public function markUnrepairable(Request $request, $id)
    {
        $user = auth()->user();
        $ticket = Ticket::findOrFail($id);

        if ($user->id !== $ticket->assigned_to) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $request->validate([
            'reason' => 'required|string',
        ]);

        try {
            $ticket = $this->repairService->markAsUnrepairable(
                $ticket,
                $request->input('reason')
            );

            return response()->json([
                'success' => true,
                'message' => 'Barang ditandai tidak bisa diperbaiki',
                'ticket' => $ticket,
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Pegawai: Close tiket (confirm).
     */
    public function closeTicket(Request $request, $id)
    {
        $user = auth()->user();
        $ticket = Ticket::findOrFail($id);

        if ($ticket->user_id !== $user->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        try {
            $ticket = $this->repairService->closeTicket($ticket, $user);

            return response()->json([
                'success' => true,
                'message' => 'Tiket berhasil ditutup',
                'ticket' => $ticket,
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * List vendor untuk dropdown.
     */
    public function listVendors()
    {
        $vendors = Vendor::where('is_active', true)
            ->select('id', 'nama_vendor', 'tipe_layanan', 'pic_name', 'pic_phone')
            ->get();

        return response()->json([
            'success' => true,
            'vendors' => $vendors,
        ]);
    }
}
