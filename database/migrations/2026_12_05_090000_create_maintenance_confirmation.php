<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Konfirmasi pelapor (serah terima digital) setelah perbaikan selesai.
 *
 * Status request tetap "completed" seperti sebelumnya (alur & API mobile tidak berubah);
 * konfirmasi dicatat di kolom terpisah. Fitur paket `maintenance_confirmation`
 * (Enterprise) dan tetap harus diaktifkan per perusahaan (bawaan OFF).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('maintenance_requires_confirmation')->default(false);
            $table->unsignedTinyInteger('maintenance_confirm_days')->default(3);
        });

        Schema::table('maintenance_requests', function (Blueprint $table) {
            // pending | confirmed | auto_confirmed | rejected (null = tidak perlu konfirmasi)
            $table->string('confirmation_status', 20)->nullable()->after('completed_at');
            $table->timestamp('confirmation_due_at')->nullable()->after('confirmation_status');
            $table->timestamp('confirmed_at')->nullable()->after('confirmation_due_at');
            $table->foreignId('confirmed_by')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
            $table->string('confirmation_note', 1000)->nullable()->after('confirmed_by');
            // Request lanjutan bila pelapor menyatakan belum beres.
            $table->foreignId('follow_up_of_id')->nullable()->after('confirmation_note')->constrained('maintenance_requests')->nullOnDelete();

            $table->index(['confirmation_status', 'confirmation_due_at'], 'mr_confirmation_idx');
        });

        DB::table('plans')->where('plan_code', 'ENTERPRISE')->get(['id', 'features'])->each(function ($plan) {
            $features = (array) json_decode((string) $plan->features, true);
            if (!in_array('maintenance_confirmation', $features, true)) {
                $features[] = 'maintenance_confirmation';
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode(array_values($features)), 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->dropIndex('mr_confirmation_idx');
            $table->dropConstrainedForeignId('follow_up_of_id');
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn(['confirmation_status', 'confirmation_due_at', 'confirmed_at', 'confirmation_note']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['maintenance_requires_confirmation', 'maintenance_confirm_days']);
        });

        DB::table('plans')->get(['id', 'features'])->each(function ($plan) {
            $features = array_values(array_diff((array) json_decode((string) $plan->features, true), ['maintenance_confirmation']));
            DB::table('plans')->where('id', $plan->id)->update(['features' => $features ? json_encode($features) : null]);
        });
    }
};
