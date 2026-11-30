<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Event pameran Vasetra (mis. HR Expo 2026). Pendaftaran dibuka/ditutup dari backoffice.
 */
class Event extends Model
{
    protected $fillable = ['title', 'venue', 'booth', 'starts_on', 'ends_on', 'is_open', 'created_by'];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_open' => 'boolean',
    ];

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    /** Event yang sedang membuka pendaftaran (paling baru bila ada lebih dari satu). */
    public static function current(): ?self
    {
        return static::query()->where('is_open', true)->latest('id')->first();
    }

    /** Event mendatang yang belum dibuka, untuk ditampilkan di halaman "belum tersedia". */
    public static function upcoming(): ?self
    {
        return static::query()
            ->where('is_open', false)
            ->whereDate('ends_on', '>=', today())
            ->orderBy('starts_on')
            ->first();
    }

    /** Contoh: "9–10 Des 2026", "30 Apr – 2 Mei 2027", "9 Des 2026". */
    public function dateLabel(string $locale = 'id'): ?string
    {
        $s = $this->starts_on?->copy()->locale($locale);
        $e = $this->ends_on?->copy()->locale($locale);

        if (!$s) {
            return $e?->translatedFormat('j M Y');
        }
        if (!$e || $s->isSameDay($e)) {
            return $s->translatedFormat('j M Y');
        }
        if ($s->isSameMonth($e)) {
            return $s->format('j') . '–' . $e->translatedFormat('j M Y');
        }
        if ($s->isSameYear($e)) {
            return $s->translatedFormat('j M') . ' – ' . $e->translatedFormat('j M Y');
        }

        return $s->translatedFormat('j M Y') . ' – ' . $e->translatedFormat('j M Y');
    }
}
