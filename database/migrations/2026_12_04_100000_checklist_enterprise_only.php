<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Checklist maintenance hanya untuk paket Enterprise (sebelumnya juga Professional).
 * Paket lain bisa dicentang lagi dari Backoffice bila diperlukan.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('plans')->where('plan_code', '!=', 'ENTERPRISE')->get(['id', 'features'])->each(function ($plan) {
            $features = (array) json_decode((string) $plan->features, true);
            if (in_array('maintenance_checklist', $features, true)) {
                $features = array_values(array_diff($features, ['maintenance_checklist']));
                DB::table('plans')->where('id', $plan->id)->update(['features' => $features ? json_encode($features) : null, 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        // Tidak dikembalikan otomatis; atur dari Backoffice → Paket & Harga.
    }
};
