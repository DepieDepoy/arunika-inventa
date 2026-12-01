<?php

use App\Support\DefaultRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * QR Keluhan (fitur paket `public_complaint`, Enterprise).
 *
 *  - complaint_points : titik QR yang ditempel (milik cabang, opsional lokasi). Setiap
 *                       titik punya token acak untuk URL publik /lapor/{token}.
 *  - complaints       : laporan dari publik tanpa login (keluhan / kondisi tidak aman),
 *                       otomatis masuk ke cabang pemilik titik QR.
 *
 * Permission: complaint.view (lihat & tindak lanjuti) dan complaint.manage (kelola titik QR).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('name', 150);
            $table->string('token', 40)->unique();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'branch_id']);
        });

        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('complaint_point_id')->nullable()->constrained('complaint_points')->nullOnDelete();
            $table->string('ticket_no', 30);
            // Token cek status untuk pelapor (link pribadi, tanpa login).
            $table->string('tracking_token', 40)->unique();
            $table->string('kind', 20); // complaint | unsafe | other
            $table->text('description');
            $table->string('photo_path', 255)->nullable();
            $table->string('reporter_name', 120)->nullable();
            $table->string('reporter_phone', 30)->nullable();
            $table->string('status', 20)->default('new'); // new | in_progress | resolved | rejected
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'ticket_no']);
            $table->index(['company_id', 'branch_id', 'status']);
        });

        $now = now();
        foreach ([
            ['complaint.view', 'View Complaints', 'view', 'Melihat & menindaklanjuti laporan keluhan / kondisi tidak aman dari QR publik'],
            ['complaint.manage', 'Manage Complaint QR', 'manage', 'Membuat, mencetak, dan menonaktifkan titik QR keluhan'],
        ] as [$code, $name, $action, $description]) {
            DB::table('permissions')->updateOrInsert(
                ['permission_code' => $code],
                ['permission_name' => $name, 'module' => 'complaint', 'action' => $action, 'description' => $description, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        // Administrator: keduanya. Teknisi: melihat & menindaklanjuti.
        $grant = [
            DefaultRoles::ADMINISTRATOR => ['complaint.view', 'complaint.manage'],
            DefaultRoles::TECHNICIAN => ['complaint.view'],
        ];
        foreach ($grant as $roleCode => $codes) {
            $permissionIds = DB::table('permissions')->whereIn('permission_code', $codes)->pluck('id');
            foreach (DB::table('roles')->where('role_code', $roleCode)->whereNull('deleted_at')->pluck('id') as $roleId) {
                foreach ($permissionIds as $permissionId) {
                    if (!DB::table('role_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
                        DB::table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => $now, 'updated_at' => $now]);
                    }
                }
            }
        }

        DB::table('plans')->where('plan_code', 'ENTERPRISE')->get(['id', 'features'])->each(function ($plan) {
            $features = (array) json_decode((string) $plan->features, true);
            if (!in_array('public_complaint', $features, true)) {
                $features[] = 'public_complaint';
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode(array_values($features)), 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('permission_code', ['complaint.view', 'complaint.manage'])->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        Schema::dropIfExists('complaints');
        Schema::dropIfExists('complaint_points');

        DB::table('plans')->get(['id', 'features'])->each(function ($plan) {
            $features = array_values(array_diff((array) json_decode((string) $plan->features, true), ['public_complaint']));
            DB::table('plans')->where('id', $plan->id)->update(['features' => $features ? json_encode($features) : null]);
        });
    }
};
