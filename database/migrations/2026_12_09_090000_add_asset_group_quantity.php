<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aset kelompok (fitur paket `asset_group`, Enterprise): satu kode aset untuk beberapa
 * unit sejenis (mis. 8 lampu ruang meeting). Harga perolehan = total seluruh unit.
 * Penghapusan bisa sebagian: unit yang dihapus dipecah menjadi aset tersendiri lalu
 * dihapuskan, sisa unit tetap aktif dengan nilai proporsional.
 *
 * Bawaan quantity = 1 sehingga aset lama tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->default(1)->after('asset_name');
            $table->string('unit', 20)->nullable()->after('quantity');
            // Aset hasil pecahan penghapusan sebagian → aset asal.
            $table->unsignedBigInteger('split_from_id')->nullable()->after('unit');
        });

        Schema::table('asset_disposal_requests', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->nullable()->after('disposal_type');
        });

        Schema::table('asset_disposals', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->nullable()->after('disposal_type');
        });

        DB::table('plans')->where('plan_code', 'ENTERPRISE')->get(['id', 'features'])->each(function ($plan) {
            $features = (array) json_decode((string) $plan->features, true);
            if (!in_array('asset_group', $features, true)) {
                $features[] = 'asset_group';
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode(array_values($features)), 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn(['quantity', 'unit', 'split_from_id']);
        });
        Schema::table('asset_disposal_requests', function (Blueprint $table) {
            $table->dropColumn('quantity');
        });
        Schema::table('asset_disposals', function (Blueprint $table) {
            $table->dropColumn('quantity');
        });

        DB::table('plans')->get(['id', 'features'])->each(function ($plan) {
            $features = array_values(array_diff((array) json_decode((string) $plan->features, true), ['asset_group']));
            DB::table('plans')->where('id', $plan->id)->update(['features' => $features ? json_encode($features) : null]);
        });
    }
};
