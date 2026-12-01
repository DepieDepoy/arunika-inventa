<?php

use App\Support\DefaultRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Template checklist maintenance per kategori / subkategori aset, supaya semua teknisi
 * mengisi butir yang sama. Hasil pengisian disimpan sebagai salinan (label, tipe, batas)
 * sehingga riwayat tidak berubah walau template diedit kemudian.
 *
 * Fitur paket `maintenance_checklist` (Professional & Enterprise).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'is_active']);
        });

        Schema::create('checklist_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_template_id')->constrained('checklist_templates')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('label', 200);
            $table->string('type', 20); // ok | yesno | number | text | photo
            $table->string('unit', 20)->nullable();
            $table->decimal('min_value', 14, 3)->nullable();
            $table->decimal('max_value', 14, 3)->nullable();
            $table->boolean('required')->default(true);
            $table->string('help', 255)->nullable();
            $table->timestamps();
        });

        // Berlaku untuk kategori (semua subkategorinya) atau subkategori tertentu.
        Schema::create('checklist_template_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_template_id')->constrained('checklist_templates')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->cascadeOnDelete();
            $table->foreignId('sub_category_id')->nullable()->constrained('sub_categories')->cascadeOnDelete();
        });

        Schema::create('maintenance_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('maintenance_id')->nullable()->constrained('maintenances')->cascadeOnDelete();
            $table->foreignId('maintenance_request_id')->nullable()->constrained('maintenance_requests')->nullOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->foreignId('checklist_template_id')->nullable()->constrained('checklist_templates')->nullOnDelete();
            $table->string('template_name', 120);
            $table->unsignedSmallInteger('issues_count')->default(0); // butir Tidak OK / di luar batas
            $table->foreignId('filled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'asset_id']);
        });

        Schema::create('maintenance_checklist_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maintenance_checklist_id')->constrained('maintenance_checklists')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('label', 200);
            $table->string('type', 20);
            $table->string('unit', 20)->nullable();
            $table->decimal('min_value', 14, 3)->nullable();
            $table->decimal('max_value', 14, 3)->nullable();
            $table->string('value', 500)->nullable();    // ok/not_ok, yes/no, angka, teks
            $table->decimal('number_value', 14, 3)->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->boolean('is_issue')->default(false); // Tidak OK / di luar batas
            $table->timestamps();
        });

        DB::table('plans')->whereIn('plan_code', ['PROFESSIONAL', 'ENTERPRISE'])->get(['id', 'features'])->each(function ($plan) {
            $features = (array) json_decode((string) $plan->features, true);
            if (!in_array('maintenance_checklist', $features, true)) {
                $features[] = 'maintenance_checklist';
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode(array_values($features)), 'updated_at' => now()]);
            }
        });

        $now = now();
        DB::table('permissions')->updateOrInsert(
            ['permission_code' => 'maintenance.checklist'],
            ['permission_name' => 'Manage Maintenance Checklist', 'module' => 'maintenance', 'action' => 'checklist',
                'description' => 'Mengelola template checklist maintenance per kategori / subkategori', 'created_at' => $now, 'updated_at' => $now]
        );
        $permissionId = DB::table('permissions')->where('permission_code', 'maintenance.checklist')->value('id');
        foreach (DB::table('roles')->where('role_code', DefaultRoles::ADMINISTRATOR)->whereNull('deleted_at')->pluck('id') as $roleId) {
            if (!DB::table('role_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
                DB::table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        $id = DB::table('permissions')->where('permission_code', 'maintenance.checklist')->value('id');
        if ($id) {
            DB::table('role_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }

        DB::table('plans')->get(['id', 'features'])->each(function ($plan) {
            $features = array_values(array_diff((array) json_decode((string) $plan->features, true), ['maintenance_checklist']));
            DB::table('plans')->where('id', $plan->id)->update(['features' => $features ? json_encode($features) : null]);
        });

        Schema::dropIfExists('maintenance_checklist_answers');
        Schema::dropIfExists('maintenance_checklists');
        Schema::dropIfExists('checklist_template_targets');
        Schema::dropIfExists('checklist_template_items');
        Schema::dropIfExists('checklist_templates');
    }
};
