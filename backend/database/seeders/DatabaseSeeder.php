<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Asset;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Super Admin (Untuk kelola user)
        User::create([
            'name' => 'Super Admin',
            'email' => 'admin@bps.go.id',
            'password' => Hash::make('password'), // Password default
            'nip' => '19900001',
            'unit_kerja' => 'Bagian Umum',
            'roles' => ['super_admin', 'admin_layanan'], // bisa multi-role
            'jabatan' => 'Kepala Subbagian Umum',
        ]);

        // 2. Teknisi (Untuk menerima tiket)
        User::create([
            'name' => 'Budi Teknisi',
            'email' => 'teknisi@bps.go.id',
            'password' => Hash::make('password'),
            'nip' => '19900002',
            'unit_kerja' => 'IPDS',
            'roles' => ['teknisi'],
            'jabatan' => 'Pranata Komputer',
        ]);

        // 3. Pegawai Biasa (Untuk buat tiket)
        User::create([
            'name' => 'Siti Kusmini',
            'email' => 'sitikusmini@bps.go.id',
            'password' => Hash::make('password'),
            'nip' => '19900003',
            'unit_kerja' => 'Statistik Ekonomi',
            'roles' => ['user'],
            'jabatan' => 'Pegawai',
        ]);

        // 4. Admin Layanan (kelola jenis layanan, monitoring tiket, dll.)
        User::create([
            'name' => 'Admin Layanan',
            'email' => 'adminlayanan@bps.go.id',
            'password' => Hash::make('password'),
            'nip' => '19900004',
            'unit_kerja' => 'Bagian Umum',
            'roles' => ['admin_layanan'],
            'jabatan' => 'Pengelola Layanan',
        ]);

        // 5. Admin Penyedia (kelola vendor/penyedia)
        User::create([
            'name' => 'Admin Penyedia',
            'email' => 'adminpenyedia@bps.go.id',
            'password' => Hash::make('password'),
            'nip' => '19900005',
            'unit_kerja' => 'Bagian Umum',
            'roles' => ['admin_penyedia'],
            'jabatan' => 'Pengelola Penyedia Jasa',
        ]);

        /**
         * ASSETS (BMN) DUMMY
         */

        Asset::create([
            'kode_barang' => '3100101007',
            'nama_barang' => 'PC Workstation Dell',
            'nup' => '1',
            'kondisi' => 'Baik',
            'tgl_perolehan' => '2023-01-01',
            'tgl_awal_pakai' => '2023-01-05',
            'nilai_perolehan' => 15000000,
            'pengguna' => 'Siti Pegawai',
        ]);

        Asset::create([
            'kode_barang' => '3100202001',
            'nama_barang' => 'Laptop Lenovo ThinkPad',
            'nup' => '2',
            'kondisi' => 'Baik',
            'tgl_perolehan' => '2022-07-10',
            'tgl_awal_pakai' => '2022-07-15',
            'nilai_perolehan' => 18500000,
            'pengguna' => 'Budi Teknisi',
        ]);

        Asset::create([
            'kode_barang' => '3200503002',
            'nama_barang' => 'Printer Canon G3020',
            'nup' => '3',
            'kondisi' => 'Rusak Ringan',
            'tgl_perolehan' => '2021-05-20',
            'tgl_awal_pakai' => '2021-05-25',
            'nilai_perolehan' => 3200000,
            'pengguna' => 'Bagian Umum',
        ]);

        Asset::create([
            'kode_barang' => '3500105001',
            'nama_barang' => 'AC Split Daikin 1.5 PK',
            'nup' => '4',
            'kondisi' => 'Baik',
            'tgl_perolehan' => '2020-03-12',
            'tgl_awal_pakai' => '2020-03-20',
            'nilai_perolehan' => 6000000,
            'pengguna' => 'Ruang Rapat',
        ]);

        Asset::create([
            'kode_barang' => '3300302004',
            'nama_barang' => 'Router Mikrotik RB450Gx4',
            'nup' => '5',
            'kondisi' => 'Baik',
            'tgl_perolehan' => '2023-08-01',
            'tgl_awal_pakai' => '2023-08-02',
            'nilai_perolehan' => 2500000,
            'pengguna' => 'IPDS',
        ]);
    }
}