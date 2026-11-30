<?php

use App\Support\DefaultRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Struktur organisasi + approval berjenjang + fitur per paket.
 *
 * Semua aditif; tanpa data baru perilaku aplikasi sama seperti sebelumnya.
 *
 * - plans.features        : daftar kode fitur premium yang termasuk paket (dicentang di backoffice).
 *                           ENTERPRISE langsung mendapat struktur organisasi & approval berjenjang.
 * - job_levels            : level jabatan per perusahaan, diurutkan dengan `rank` (1 = terendah).
 * - departments           : departemen per perusahaan (induk & kepala departemen opsional).
 * - users.job_title / job_level_id / department_id / superior_id : posisi user di struktur.
 * - companies.approval_flows : aturan tahap approval per proses, mis. {"disposal":{"steps":[3,5]}}.
 * - approval_steps        : tahap approval per pengajuan (penyetuju yang ditentukan saat diajukan).
 * - permission user.organization : mengelola struktur organisasi, otomatis dimiliki Administrator.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->json('features')->nullable()->after('max_storage_bytes');
        });

        DB::table('plans')->where('plan_code', 'ENTERPRISE')->whereNull('features')
            ->update(['features' => json_encode(['org_structure', 'approval_chain']), 'updated_at' => now()]);

        Schema::create('job_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('rank')->default(1);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'rank']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('code', 30)->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('head_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('job_title', 100)->nullable()->after('role_id');
            $table->foreignId('job_level_id')->nullable()->after('job_title')->constrained('job_levels')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->after('job_level_id')->constrained('departments')->nullOnDelete();
            $table->foreignId('superior_id')->nullable()->after('department_id')->constrained('users')->nullOnDelete();
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->json('approval_flows')->nullable()->after('disposal_requires_approval');
        });

        Schema::create('approval_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('approvable_type', 100);
            $table->unsignedBigInteger('approvable_id');
            $table->unsignedTinyInteger('step_no');
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('min_level_id')->nullable()->constrained('job_levels')->nullOnDelete();
            // Snapshot saat diajukan, agar riwayat tetap terbaca walau level / jabatan berubah.
            $table->string('approver_level', 60)->nullable();
            $table->string('reason', 30)->nullable(); // chain | department_head | top_level
            $table->string('status', 20)->default('waiting'); // waiting | pending | approved | rejected | cancelled
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['approvable_type', 'approvable_id']);
            $table->index(['approver_id', 'status']);
        });

        DB::table('permissions')->updateOrInsert(
            ['permission_code' => 'user.organization'],
            [
                'permission_name' => 'Manage Organization Structure',
                'module' => 'user',
                'action' => 'organization',
                'description' => 'Mengelola departemen, level jabatan, atasan, dan aturan approval berjenjang',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $permissionId = DB::table('permissions')->where('permission_code', 'user.organization')->value('id');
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
        $id = DB::table('permissions')->where('permission_code', 'user.organization')->value('id');
        if ($id) {
            DB::table('role_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }

        Schema::dropIfExists('approval_steps');

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('approval_flows');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('superior_id');
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('job_level_id');
            $table->dropColumn('job_title');
        });

        Schema::dropIfExists('departments');
        Schema::dropIfExists('job_levels');

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('features');
        });
    }
};
