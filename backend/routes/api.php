<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TicketPerbaikanController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// 1. Route Public (Bisa diakses tanpa login)
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// 2. Route Private (Harus Login / Ada Token)
Route::middleware(['auth:sanctum'])->group(function () {
    
    // Auth & Profile
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'me']);

    // === Modul Tiket Perbaikan ===
    // Pegawai: List Tiket Saya
    Route::get('/my-tickets', [TicketPerbaikanController::class, 'index']); 
    
    // Pegawai: Buat Tiket Baru
    Route::post('/tickets/perbaikan', [TicketPerbaikanController::class, 'store']);
    
    // Admin/Teknisi: Detail Tiket
    Route::get('/tickets/{id}', [TicketPerbaikanController::class, 'show']);
    
    // Admin Layanan: Assign Teknisi
    Route::post('/tickets/{id}/assign', [TicketPerbaikanController::class, 'assignTechnician']);
    
    // Teknisi: Diagnosa & Update Status
    Route::post('/tickets/{id}/diagnose', [TicketPerbaikanController::class, 'diagnose']);
    Route::post('/tickets/{id}/complete', [TicketPerbaikanController::class, 'completeRepair']);

    // === Modul Zoom (Coming Soon) ===
    // Nanti tambahkan route zoom di sini...
});