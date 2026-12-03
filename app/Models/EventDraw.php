<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasil undian doorprize event. Satu pendaftar hanya bisa diundi sekali per event
 * (pemenang yang dihanguskan juga tidak ikut lagi).
 */
class EventDraw extends Model
{
    protected $fillable = ['event_id', 'event_registration_id', 'prize', 'status', 'pool_size', 'drawn_by'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(EventRegistration::class, 'event_registration_id');
    }

    public function drawnBy(): BelongsTo
    {
        return $this->belongsTo(BackofficeAdmin::class, 'drawn_by');
    }
}
