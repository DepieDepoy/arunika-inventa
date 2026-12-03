<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Undian doorprize event (Backoffice > Undian). Pemenang diacak server dari pendaftar
 * yang sudah check-in; satu orang hanya bisa menang sekali per event.
 * status: won | void (hangus, mis. pemenang tidak ada di tempat -> undi ulang).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('event_draws')) {
            return;
        }

        Schema::create('event_draws', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('event_registration_id')->constrained('event_registrations')->cascadeOnDelete();
            $table->string('prize', 150);
            $table->string('status', 10)->default('won');
            $table->unsignedInteger('pool_size')->default(0); // jumlah peserta saat diundi (jejak keadilan)
            $table->foreignId('drawn_by')->nullable()->constrained('backoffice_admins')->nullOnDelete();
            $table->timestamps();

            $table->unique(['event_id', 'event_registration_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_draws');
    }
};
