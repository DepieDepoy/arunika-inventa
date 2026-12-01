<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-PT (fitur paket `multi_entity`, Enterprise).
 *
 * Tetap memakai tabel cabang, ditambah:
 *  - is_entity  : cabang ini kantor induk sebuah PT / anak perusahaan (mis. "PT B – Pusat");
 *  - legal_name : nama resmi PT (kop berita acara, halaman keluhan, laporan);
 *  - parent_id  : cabang ini milik PT mana (mis. "PT B – Depok" → "PT B – Pusat").
 *
 * Administrator di kantor induk PT melihat semua cabang PT tersebut; Administrator
 * Kantor Pusat (holding) tetap melihat semuanya. Tanpa fitur paket, kolom diabaikan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->boolean('is_entity')->default(false)->after('is_head_office');
            $table->string('legal_name', 200)->nullable()->after('is_entity');
            $table->foreignId('parent_id')->nullable()->after('legal_name')->constrained('branches')->nullOnDelete();
        });

        DB::table('plans')->where('plan_code', 'ENTERPRISE')->get(['id', 'features'])->each(function ($plan) {
            $features = (array) json_decode((string) $plan->features, true);
            if (!in_array('multi_entity', $features, true)) {
                $features[] = 'multi_entity';
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode(array_values($features)), 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['is_entity', 'legal_name']);
        });

        DB::table('plans')->get(['id', 'features'])->each(function ($plan) {
            $features = array_values(array_diff((array) json_decode((string) $plan->features, true), ['multi_entity']));
            DB::table('plans')->where('id', $plan->id)->update(['features' => $features ? json_encode($features) : null]);
        });
    }
};
