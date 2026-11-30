<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pendaftar event dari form publik /event (diisi pengunjung di booth).
 */
class EventRegistration extends Model
{
    protected $fillable = [
        'event_id', 'company_name', 'position', 'name', 'address', 'email', 'phone', 'ip_address', 'user_agent',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }
}
