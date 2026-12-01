<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Titik QR keluhan yang ditempel di cabang / lokasi. URL publik: /lapor/{token}.
 */
class ComplaintPoint extends Model
{
    use \App\Models\Concerns\Auditable;

    protected string $auditModule = 'complaint';

    protected $fillable = ['company_id', 'branch_id', 'location_id', 'name', 'token', 'is_active', 'created_by'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(function (ComplaintPoint $point) {
            $point->token ??= Str::lower(Str::random(32));
        });
    }

    public function auditLabel(): ?string
    {
        return $this->name;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function publicUrl(): string
    {
        return route('complaints.public.show', $this->token);
    }
}
