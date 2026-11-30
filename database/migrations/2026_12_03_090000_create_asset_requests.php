<?php

use App\Support\DefaultRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permintaan aset (opsional per perusahaan). Bawaan OFF = tambah aset langsung seperti sebelumnya.
 *
 * - companies.asset_requires_approval : ON = aset baru diajukan & disetujui dulu.
 * - companies.asset_direct_max_price  : aset dengan harga <= nilai ini boleh langsung diinput (NULL = tidak ada).
 * - asset_requests : permintaan, status pending → approved → fulfilled (sudah dicatat jadi aset).
 * - assets.asset_request_id / entry_source / entry_note : asal-usul aset saat approval ON
 *   (request = dari permintaan, direct = input langsung + alasan, import, threshold).
 * - permission asset.request, asset.request_approve, asset.create_direct.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'asset.request' => ['Request Asset', 'request', 'Mengajukan permintaan aset baru (bila approval aset diaktifkan)'],
        'asset.request_approve' => ['Approve Asset Request', 'request_approve', 'Menyetujui / menolak permintaan aset'],
        'asset.create_direct' => ['Create Asset Directly', 'create_direct', 'Menambah aset langsung tanpa persetujuan walau approval aset aktif (alasan wajib)'],
    ];

    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('asset_requires_approval')->default(false)->after('disposal_requires_approval');
            $table->decimal('asset_direct_max_price', 18, 2)->nullable()->after('asset_requires_approval');
        });

        Schema::create('asset_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('request_no', 30);
            $table->string('item_name', 255);
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('estimated_price', 18, 2)->default(0); // per unit
            $table->string('location', 255)->nullable();
            $table->foreignId('for_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('needed_by')->nullable();
            $table->text('reason');
            $table->string('document_path', 255)->nullable();
            $table->string('document_name', 255)->nullable();
            $table->string('status', 20)->default('pending'); // pending | approved | rejected | withdrawn | fulfilled
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->unsignedInteger('fulfilled_quantity')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'request_no']);
            $table->index(['company_id', 'status']);
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('asset_request_id')->nullable()->after('vendor_id')->constrained('asset_requests')->nullOnDelete();
            $table->string('entry_source', 20)->nullable()->after('asset_request_id');
            $table->string('entry_note', 500)->nullable()->after('entry_source');
        });

        $now = now();
        foreach (self::PERMISSIONS as $code => [$name, $action, $description]) {
            DB::table('permissions')->updateOrInsert(
                ['permission_code' => $code],
                ['permission_name' => $name, 'module' => 'asset', 'action' => $action, 'description' => $description, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        // Administrator mendapat semua; Teknisi & Karyawan boleh mengajukan.
        $grant = [
            DefaultRoles::ADMINISTRATOR => array_keys(self::PERMISSIONS),
            DefaultRoles::TECHNICIAN => ['asset.request'],
            DefaultRoles::EMPLOYEE => ['asset.request'],
        ];
        foreach ($grant as $roleCode => $codes) {
            $permissionIds = DB::table('permissions')->whereIn('permission_code', $codes)->pluck('id');
            $roles = DB::table('roles')->where('role_code', $roleCode)->whereNull('deleted_at')->pluck('id');
            foreach ($roles as $roleId) {
                foreach ($permissionIds as $permissionId) {
                    if (!DB::table('role_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
                        DB::table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => $now, 'updated_at' => $now]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('permission_code', array_keys(self::PERMISSIONS))->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        Schema::table('assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('asset_request_id');
            $table->dropColumn(['entry_source', 'entry_note']);
        });

        Schema::dropIfExists('asset_requests');

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['asset_requires_approval', 'asset_direct_max_price']);
        });
    }
};
