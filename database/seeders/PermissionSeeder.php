<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [

            // =====================================================
            // ASSET
            // =====================================================
            [
                'permission_name' => 'View Asset',
                'permission_code' => 'asset.view',
                'module'          => 'asset',
                'action'          => 'view',
                'description'     => 'Melihat data asset',
            ],
            [
                'permission_name' => 'Create Asset',
                'permission_code' => 'asset.create',
                'module'          => 'asset',
                'action'          => 'create',
                'description'     => 'Menambahkan asset',
            ],
            [
                'permission_name' => 'Edit Asset',
                'permission_code' => 'asset.edit',
                'module'          => 'asset',
                'action'          => 'edit',
                'description'     => 'Mengubah data asset',
            ],
            [
                'permission_name' => 'Delete Asset',
                'permission_code' => 'asset.delete',
                'module'          => 'asset',
                'action'          => 'delete',
                'description'     => 'Menghapus asset',
            ],
            [
                'permission_name' => 'Import Asset',
                'permission_code' => 'asset.import',
                'module'          => 'asset',
                'action'          => 'import',
                'description'     => 'Import data asset',
            ],
            [
                'permission_name' => 'Export Asset',
                'permission_code' => 'asset.export',
                'module'          => 'asset',
                'action'          => 'export',
                'description'     => 'Export data asset',
            ],
            [
                'permission_name' => 'Print QR Asset',
                'permission_code' => 'asset.print_qr',
                'module'          => 'asset',
                'action'          => 'print_qr',
                'description'     => 'Mencetak QR asset',
            ],
            [
                'permission_name' => 'My Asset',
                'permission_code' => 'asset.my',
                'module'          => 'asset',
                'action'          => 'my',
                'description'     => 'Melihat aset yang dipegang sendiri & mengajukan maintenance',
            ],
            [
                'permission_name' => 'Move Asset Location',
                'permission_code' => 'asset.move',
                'module'          => 'asset',
                'action'          => 'move',
                'description'     => 'Memindahkan lokasi aset & melihat riwayat lokasi',
            ],
            [
                'permission_name' => 'Dispose Asset',
                'permission_code' => 'asset.dispose',
                'module'          => 'asset',
                'action'          => 'dispose',
                'description'     => 'Menghapuskan aset (rusak, hilang, dijual, dihibahkan) & membatalkannya',
            ],
            [
                'permission_name' => 'Approve Asset Disposal',
                'permission_code' => 'asset.dispose_approve',
                'module'          => 'asset',
                'action'          => 'dispose_approve',
                'description'     => 'Menyetujui / menolak pengajuan penghapusan aset (bila approval diaktifkan)',
            ],
            [
                'permission_name' => 'Request Asset',
                'permission_code' => 'asset.request',
                'module'          => 'asset',
                'action'          => 'request',
                'description'     => 'Mengajukan permintaan aset baru (bila approval aset diaktifkan)',
            ],
            [
                'permission_name' => 'Approve Asset Request',
                'permission_code' => 'asset.request_approve',
                'module'          => 'asset',
                'action'          => 'request_approve',
                'description'     => 'Menyetujui / menolak permintaan aset',
            ],
            [
                'permission_name' => 'Create Asset Directly',
                'permission_code' => 'asset.create_direct',
                'module'          => 'asset',
                'action'          => 'create_direct',
                'description'     => 'Menambah aset langsung tanpa persetujuan walau approval aset aktif (alasan wajib)',
            ],


            // =====================================================
            // CATEGORY
            // =====================================================
            [
                'permission_name' => 'View Category',
                'permission_code' => 'category.view',
                'module'          => 'category',
                'action'          => 'view',
                'description'     => 'Melihat kategori',
            ],
            [
                'permission_name' => 'Create Category',
                'permission_code' => 'category.create',
                'module'          => 'category',
                'action'          => 'create',
                'description'     => 'Menambahkan kategori',
            ],
            [
                'permission_name' => 'Edit Category',
                'permission_code' => 'category.edit',
                'module'          => 'category',
                'action'          => 'edit',
                'description'     => 'Mengubah kategori',
            ],
            [
                'permission_name' => 'Delete Category',
                'permission_code' => 'category.delete',
                'module'          => 'category',
                'action'          => 'delete',
                'description'     => 'Menghapus kategori',
            ],
            [
                'permission_name' => 'Export Category',
                'permission_code' => 'category.export',
                'module'          => 'category',
                'action'          => 'export',
                'description'     => 'Export data category',
            ],


            // =====================================================
            // SUB CATEGORY
            // =====================================================
            [
                'permission_name' => 'View Sub Category',
                'permission_code' => 'subcategory.view',
                'module'          => 'subcategory',
                'action'          => 'view',
                'description'     => 'Melihat sub kategori',
            ],
            [
                'permission_name' => 'Create Sub Category',
                'permission_code' => 'subcategory.create',
                'module'          => 'subcategory',
                'action'          => 'create',
                'description'     => 'Menambahkan sub kategori',
            ],
            [
                'permission_name' => 'Edit Sub Category',
                'permission_code' => 'subcategory.edit',
                'module'          => 'subcategory',
                'action'          => 'edit',
                'description'     => 'Mengubah sub kategori',
            ],
            [
                'permission_name' => 'Delete Sub Category',
                'permission_code' => 'subcategory.delete',
                'module'          => 'subcategory',
                'action'          => 'delete',
                'description'     => 'Menghapus sub kategori',
            ],
            [
                'permission_name' => 'Export Sub Category',
                'permission_code' => 'subcategory.export',
                'module'          => 'subcategory',
                'action'          => 'export',
                'description'     => 'Export data sub category',
            ],


            // =====================================================
            // VENDOR
            // =====================================================
            [
                'permission_name' => 'View Vendor',
                'permission_code' => 'vendor.view',
                'module'          => 'vendor',
                'action'          => 'view',
                'description'     => 'Melihat vendor',
            ],
            [
                'permission_name' => 'Create Vendor',
                'permission_code' => 'vendor.create',
                'module'          => 'vendor',
                'action'          => 'create',
                'description'     => 'Menambahkan vendor',
            ],
            [
                'permission_name' => 'Edit Vendor',
                'permission_code' => 'vendor.edit',
                'module'          => 'vendor',
                'action'          => 'edit',
                'description'     => 'Mengubah vendor',
            ],
            [
                'permission_name' => 'Delete Vendor',
                'permission_code' => 'vendor.delete',
                'module'          => 'vendor',
                'action'          => 'delete',
                'description'     => 'Menghapus vendor',
            ],
            [
                'permission_name' => 'Export Vendor',
                'permission_code' => 'vendor.export',
                'module'          => 'vendor',
                'action'          => 'export',
                'description'     => 'Export data vendor',
            ],


            // =====================================================
            // USER
            // =====================================================
            [
                'permission_name' => 'View User',
                'permission_code' => 'user.view',
                'module'          => 'user',
                'action'          => 'view',
                'description'     => 'Melihat user',
            ],
            [
                'permission_name' => 'Create User',
                'permission_code' => 'user.create',
                'module'          => 'user',
                'action'          => 'create',
                'description'     => 'Menambahkan user',
            ],
            [
                'permission_name' => 'Edit User',
                'permission_code' => 'user.edit',
                'module'          => 'user',
                'action'          => 'edit',
                'description'     => 'Mengubah user',
            ],
            [
                'permission_name' => 'Delete User',
                'permission_code' => 'user.delete',
                'module'          => 'user',
                'action'          => 'delete',
                'description'     => 'Menghapus user',
            ],
            [
                'permission_name' => 'Export User',
                'permission_code' => 'user.export',
                'module'          => 'user',
                'action'          => 'export',
                'description'     => 'Export data user',
            ],
            [
                'permission_name' => 'Import User',
                'permission_code' => 'user.import',
                'module'          => 'user',
                'action'          => 'import',
                'description'     => 'Import data user',
            ],
            [
                'permission_name' => 'Manage Organization Structure',
                'permission_code' => 'user.organization',
                'module'          => 'user',
                'action'          => 'organization',
                'description'     => 'Mengelola departemen, level jabatan, atasan, dan aturan approval berjenjang',
            ],


            // =====================================================
            // ROLE
            // =====================================================
            [
                'permission_name' => 'View Role',
                'permission_code' => 'role.view',
                'module'          => 'role',
                'action'          => 'view',
                'description'     => 'Melihat role',
            ],
            [
                'permission_name' => 'Create Role',
                'permission_code' => 'role.create',
                'module'          => 'role',
                'action'          => 'create',
                'description'     => 'Menambahkan role',
            ],
            [
                'permission_name' => 'Edit Role',
                'permission_code' => 'role.edit',
                'module'          => 'role',
                'action'          => 'edit',
                'description'     => 'Mengubah role',
            ],
            [
                'permission_name' => 'Delete Role',
                'permission_code' => 'role.delete',
                'module'          => 'role',
                'action'          => 'delete',
                'description'     => 'Menghapus role',
            ],
            [
                'permission_name' => 'Manage Role Permission',
                'permission_code' => 'role.permission',
                'module'          => 'role',
                'action'          => 'permission',
                'description'     => 'Mengatur permission role',
            ],


            // =====================================================
            // HISTORY
            // =====================================================
            [
                'permission_name' => 'View History',
                'permission_code' => 'history.view',
                'module'          => 'history',
                'action'          => 'view',
                'description'     => 'Melihat riwayat import',
            ],


            // =====================================================
            // MAINTENANCE
            // =====================================================
            [
                'permission_name' => 'View Maintenance',
                'permission_code' => 'maintenance.view',
                'module'          => 'maintenance',
                'action'          => 'view',
                'description'     => 'Melihat daftar permintaan maintenance',
            ],
            [
                'permission_name' => 'Create Maintenance',
                'permission_code' => 'maintenance.create',
                'module'          => 'maintenance',
                'action'          => 'create',
                'description'     => 'Membuat permintaan maintenance dari asset yang menjadi tanggung jawabnya',
            ],
            [
                'permission_name' => 'Edit Maintenance',
                'permission_code' => 'maintenance.edit',
                'module'          => 'maintenance',
                'action'          => 'edit',
                'description'     => 'Mengambil, mengerjakan, menambahkan progres, dan menyelesaikan maintenance',
            ],
            [
                'permission_name' => 'Delete Maintenance',
                'permission_code' => 'maintenance.delete',
                'module'          => 'maintenance',
                'action'          => 'delete',
                'description'     => 'Menghapus permintaan maintenance',
            ],
            [
                'permission_name' => 'View Maintenance History',
                'permission_code' => 'maintenance.history',
                'module'          => 'maintenance',
                'action'          => 'history',
                'description'     => 'Melihat riwayat maintenance yang telah selesai',
            ],
            [
                'permission_name' => 'Manage Maintenance Checklist',
                'permission_code' => 'maintenance.checklist',
                'module'          => 'maintenance',
                'action'          => 'checklist',
                'description'     => 'Mengelola template checklist maintenance per kategori / subkategori',
            ],


            // =====================================================
            // SUBSCRIPTION
            // =====================================================
            [
                'permission_name' => 'View Subscription',
                'permission_code' => 'subscription.view',
                'module'          => 'subscription',
                'action'          => 'view',
                'description'     => 'Melihat informasi subscription',
            ],
            [
                'permission_name' => 'Subscribe',
                'permission_code' => 'subscription.create',
                'module'          => 'subscription',
                'action'          => 'create',
                'description'     => 'Melakukan subscribe atau perpanjangan subscription',
            ],
            [
                'permission_name' => 'View Subscription History',
                'permission_code' => 'subscription.history',
                'module'          => 'subscription',
                'action'          => 'history',
                'description'     => 'Melihat riwayat subscription',
            ],
            [
                'permission_name' => 'View Subscription Usage & Limits',
                'permission_code' => 'subscription.usage',
                'module'          => 'subscription',
                'action'          => 'usage',
                'description'     => 'Melihat penggunaan resource dan batas paket subscription company',
            ],

            /*
            | LAPORAN
            */
            [
                'permission_name' => 'View Report',
                'permission_code' => 'report.view',
                'module'          => 'report',
                'action'          => 'view',
                'description'     => 'Melihat & mencetak laporan aset mingguan / bulanan / tahunan',
            ],
            [
                'permission_name' => 'Export Report',
                'permission_code' => 'report.export',
                'module'          => 'report',
                'action'          => 'export',
                'description'     => 'Mengunduh laporan dalam Excel dan PowerPoint',
            ],

            /*
            | CABANG & MUTASI ASET
            */
            ['permission_name' => 'View Branch', 'permission_code' => 'branch.view', 'module' => 'branch', 'action' => 'view', 'description' => 'Melihat daftar cabang'],
            ['permission_name' => 'Create Branch', 'permission_code' => 'branch.create', 'module' => 'branch', 'action' => 'create', 'description' => 'Menambah cabang (mengikuti batas paket)'],
            ['permission_name' => 'Edit Branch', 'permission_code' => 'branch.edit', 'module' => 'branch', 'action' => 'edit', 'description' => 'Mengubah data cabang'],
            ['permission_name' => 'Delete Branch', 'permission_code' => 'branch.delete', 'module' => 'branch', 'action' => 'delete', 'description' => 'Menghapus cabang yang sudah kosong'],
            ['permission_name' => 'Transfer Asset', 'permission_code' => 'branch.transfer', 'module' => 'branch', 'action' => 'transfer', 'description' => 'Membuat & membatalkan mutasi aset antar-cabang'],
            ['permission_name' => 'Receive Transfer', 'permission_code' => 'branch.receive', 'module' => 'branch', 'action' => 'receive', 'description' => 'Menerima mutasi aset di cabang tujuan'],

            /*
            | AUDIT FISIK ASET
            */
            ['permission_name' => 'View Asset Audit', 'permission_code' => 'asset_audit.view', 'module' => 'asset_audit', 'action' => 'view', 'description' => 'Melihat sesi & laporan audit fisik aset'],
            ['permission_name' => 'Manage Asset Audit', 'permission_code' => 'asset_audit.create', 'module' => 'asset_audit', 'action' => 'create', 'description' => 'Membuat, menyelesaikan, dan membatalkan sesi audit fisik'],
            ['permission_name' => 'Scan Asset Audit', 'permission_code' => 'asset_audit.scan', 'module' => 'asset_audit', 'action' => 'scan', 'description' => 'Scan QR / mencentang aset saat audit fisik'],

            // QR Keluhan (fitur Enterprise public_complaint).
            ['permission_name' => 'View Complaints', 'permission_code' => 'complaint.view', 'module' => 'complaint', 'action' => 'view', 'description' => 'Melihat & menindaklanjuti laporan keluhan / kondisi tidak aman dari QR publik'],
            ['permission_name' => 'Manage Complaint QR', 'permission_code' => 'complaint.manage', 'module' => 'complaint', 'action' => 'manage', 'description' => 'Membuat, mencetak, dan menonaktifkan titik QR keluhan'],

        ];

        foreach ($permissions as $permission) {

            DB::table('permissions')->updateOrInsert(
                [
                    'permission_code' => $permission['permission_code'],
                ],
                [
                    'permission_name' => $permission['permission_name'],
                    'module'          => $permission['module'],
                    'action'          => $permission['action'],
                    'description'     => $permission['description'],
                    'updated_at'      => now(),
                    'created_at'      => now(),
                ]
            );

        }
    }
}