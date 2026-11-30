<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Event pameran (mis. HR Expo 2026) & pendaftar dari form publik /event.
 * Berbeda dengan calendar_events (kalender milik pelanggan di dashboard).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('venue', 200)->nullable();
            $table->string('booth', 100)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            // Hanya satu event yang boleh terbuka; itulah yang tampil di /event.
            $table->boolean('is_open')->default(false)->index();
            $table->foreignId('created_by')->nullable()->constrained('backoffice_admins')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('event_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('company_name', 150);
            $table->string('position', 100);
            $table->string('name', 120);
            $table->string('address', 500);
            $table->string('email', 191);
            $table->string('phone', 30);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            // Satu email hanya boleh mendaftar sekali di event yang sama.
            $table->unique(['event_id', 'email']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_registrations');
        Schema::dropIfExists('events');
    }
};
