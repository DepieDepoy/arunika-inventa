<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Tiket QR pendaftar event + check-in di booth + catatan sales (lead).
 *  - ticket_code  : kode pendek untuk diketik manual (EV-7K3P9)
 *  - ticket_token : token acak di URL tiket /event/tiket/{token} (isi QR)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_registrations', function (Blueprint $table) {
            if (!Schema::hasColumn('event_registrations', 'ticket_code')) {
                $table->string('ticket_code', 12)->nullable()->unique()->after('event_id');
                $table->string('ticket_token', 40)->nullable()->unique()->after('ticket_code');
                $table->timestamp('checked_in_at')->nullable()->after('user_agent')->index();
                $table->foreignId('checked_in_by')->nullable()->after('checked_in_at')->constrained('backoffice_admins')->nullOnDelete();
                $table->string('lead_status', 10)->nullable()->after('checked_in_by'); // hot | warm | cold
                $table->text('sales_note')->nullable()->after('lead_status');
                $table->foreignId('lead_by')->nullable()->after('sales_note')->constrained('backoffice_admins')->nullOnDelete();
                $table->timestamp('lead_at')->nullable()->after('lead_by');
            }
        });

        // Pendaftar lama ikut mendapat tiket.
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        foreach (DB::table('event_registrations')->whereNull('ticket_code')->pluck('id') as $id) {
            do {
                $code = 'EV-';
                for ($i = 0; $i < 5; $i++) {
                    $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                }
            } while (DB::table('event_registrations')->where('ticket_code', $code)->exists());

            DB::table('event_registrations')->where('id', $id)->update([
                'ticket_code' => $code,
                'ticket_token' => Str::random(32),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('event_registrations', function (Blueprint $table) {
            if (Schema::hasColumn('event_registrations', 'ticket_code')) {
                $table->dropForeign(['checked_in_by']);
                $table->dropForeign(['lead_by']);
                $table->dropUnique(['ticket_code']);
                $table->dropUnique(['ticket_token']);
                $table->dropIndex(['checked_in_at']);
                $table->dropColumn(['ticket_code', 'ticket_token', 'checked_in_at', 'checked_in_by', 'lead_status', 'sales_note', 'lead_by', 'lead_at']);
            }
        });
    }
};
