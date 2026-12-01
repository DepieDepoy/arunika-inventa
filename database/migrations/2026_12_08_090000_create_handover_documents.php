<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BAST — Berita Acara Serah Terima (fitur paket `handover_document`, Enterprise).
 *
 * Dibuat otomatis saat aset diserahkan / dialihkan / dikembalikan (asset_assignments)
 * dan saat mutasi antar-cabang diterima. Isi (pihak, nama PT, daftar aset) disimpan
 * sebagai salinan agar dokumen tidak berubah walau data aset / user berubah kemudian.
 * Konfirmasi penerima lewat login = pengganti tanda tangan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('handover_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('document_no', 30);
            $table->string('type', 20); // assign | transfer | return | branch_transfer
            $table->foreignId('asset_assignment_id')->nullable()->constrained('asset_assignments')->nullOnDelete();
            $table->foreignId('branch_transfer_id')->nullable()->constrained('branch_transfers')->nullOnDelete();
            $table->string('entity_name', 200)->nullable();
            $table->string('branch_name', 150)->nullable();
            $table->foreignId('first_party_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('first_party_name', 150)->nullable();
            $table->string('first_party_title', 150)->nullable();
            $table->foreignId('second_party_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('second_party_name', 150)->nullable();
            $table->string('second_party_title', 150)->nullable();
            $table->json('items');
            $table->text('notes')->nullable();
            $table->timestamp('handed_at');
            $table->string('status', 20)->default('pending'); // pending | confirmed
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('confirm_note', 500)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'document_no']);
            $table->index(['company_id', 'status']);
            $table->index(['second_party_id', 'status']);
        });

        DB::table('plans')->where('plan_code', 'ENTERPRISE')->get(['id', 'features'])->each(function ($plan) {
            $features = (array) json_decode((string) $plan->features, true);
            if (!in_array('handover_document', $features, true)) {
                $features[] = 'handover_document';
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode(array_values($features)), 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('handover_documents');

        DB::table('plans')->get(['id', 'features'])->each(function ($plan) {
            $features = array_values(array_diff((array) json_decode((string) $plan->features, true), ['handover_document']));
            DB::table('plans')->where('id', $plan->id)->update(['features' => $features ? json_encode($features) : null]);
        });
    }
};
