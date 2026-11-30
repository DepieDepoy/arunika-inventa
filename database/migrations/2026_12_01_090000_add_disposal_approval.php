<?php

use App\Support\DefaultRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Approval penghapusan aset (opsional per perusahaan).
 *
 * - companies.disposal_requires_approval : ON = penghapusan diajukan dulu, berlaku setelah disetujui.
 *   Bawaan OFF -> perilaku sama seperti sebelumnya (langsung dihapuskan).
 * - asset_disposal_requests : pengajuan & keputusannya. Setelah disetujui, penghapusan
 *   dicatat di asset_disposals persis seperti penghapusan langsung.
 * - asset_disposals.approved_by/approved_at : siapa yang menyetujui (NULL = tanpa approval).
 * - permission asset.dispose_approve, otomatis dimiliki Administrator.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('disposal_requires_approval')->default(false);
        });

        Schema::create('asset_disposal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->string('request_no', 30);
            $table->string('disposal_type', 30);
            $table->date('disposal_date');
            $table->decimal('proceeds', 18, 2)->default(0);
            // Perkiraan nilai saat diajukan (dihitung ulang ketika disetujui).
            $table->decimal('book_value', 18, 2)->nullable();
            $table->text('notes')->nullable();
            $table->string('document_path')->nullable();
            $table->string('document_name')->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, rejected, withdrawn
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('asset_disposal_id')->nullable()->constrained('asset_disposals')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'request_no']);
            $table->index(['company_id', 'status']);
            $table->index(['asset_id', 'status']);
        });

        Schema::table('asset_disposals', function (Blueprint $table) {
            $table->foreignId('approved_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
        });

        DB::table('permissions')->updateOrInsert(
            ['permission_code' => 'asset.dispose_approve'],
            [
                'permission_name' => 'Approve Asset Disposal',
                'module' => 'asset',
                'action' => 'dispose_approve',
                'description' => 'Menyetujui / menolak pengajuan penghapusan aset (bila approval diaktifkan)',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        // Role Administrator yang sudah ada ikut mendapat permission baru (pola sama dengan migrasi permission sebelumnya).
        $permissionId = DB::table('permissions')->where('permission_code', 'asset.dispose_approve')->value('id');
        $now = now();
        $roles = DB::table('roles')->where('role_code', DefaultRoles::ADMINISTRATOR)->whereNull('deleted_at')->pluck('id');

        foreach ($roles as $roleId) {
            $exists = DB::table('role_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists();
            if (!$exists) {
                DB::table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        $id = DB::table('permissions')->where('permission_code', 'asset.dispose_approve')->value('id');
        if ($id) {
            DB::table('role_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }

        Schema::table('asset_disposals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn('approved_at');
        });

        Schema::dropIfExists('asset_disposal_requests');

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('disposal_requires_approval');
        });
    }
};
