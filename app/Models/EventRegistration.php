<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Pendaftar event dari form publik /event (scan QR di booth / perangkat booth).
 * Setelah daftar, pengunjung mendapat tiket QR; tim Vasetra memindainya untuk check-in.
 */
class EventRegistration extends Model
{
    public const LEADS = [
        'hot' => ['label' => 'Hot', 'icon' => '🔥', 'color' => '#dc2626'],
        'warm' => ['label' => 'Warm', 'icon' => '☀️', 'color' => '#f59e0b'],
        'cold' => ['label' => 'Cold', 'icon' => '❄️', 'color' => '#0ea5e9'],
    ];

    protected $fillable = [
        'event_id', 'company_name', 'position', 'name', 'address', 'email', 'phone', 'ip_address', 'user_agent',
    ];

    protected $casts = [
        'checked_in_at' => 'datetime',
        'lead_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $r) {
            $r->ticket_code ??= self::newTicketCode();
            $r->ticket_token ??= Str::random(32);
        });
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(BackofficeAdmin::class, 'checked_in_by');
    }

    public function leadBy(): BelongsTo
    {
        return $this->belongsTo(BackofficeAdmin::class, 'lead_by');
    }

    /** Hasil undian doorprize (paling banyak satu per event). */
    public function draw(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(EventDraw::class, 'event_registration_id');
    }

    /** Kode pendek tanpa huruf/angka yang mirip (O/0, I/1). */
    public static function newTicketCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = 'EV-';
            for ($i = 0; $i < 5; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (self::query()->where('ticket_code', $code)->exists());

        return $code;
    }

    public function ticketUrl(?string $locale = null): string
    {
        return route($locale === 'en' ? 'event.ticket.en' : 'event.ticket', $this->ticket_token);
    }

    /**
     * Cari tiket dari hasil scan: URL tiket, token, atau kode pendek (EV-XXXXX / XXXXX).
     */
    public static function findByScan(string $raw): ?self
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        if (preg_match('~/event/(?:tiket|ticket)/([A-Za-z0-9]{20,40})~', $raw, $m)) {
            return self::query()->where('ticket_token', $m[1])->first();
        }

        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw));
        if (str_starts_with($code, 'EV') && strlen($code) === 7) {
            $code = substr($code, 2);
        }
        if (strlen($code) === 5) {
            return self::query()->where('ticket_code', 'EV-' . $code)->first();
        }

        return preg_match('/^[A-Za-z0-9]{32}$/', $raw) ? self::query()->where('ticket_token', $raw)->first() : null;
    }
}
