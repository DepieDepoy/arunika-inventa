<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetAssignment extends Model
{
    use \App\Models\Concerns\Auditable;
    use \App\Models\Concerns\ScopedByAssetBranch;

    protected string $auditModule = 'asset_assignment';

    public function auditCompanyId(): ?int
    {
        return $this->asset?->company_id;
    }

    public function auditLabel(): ?string
    {
        return $this->asset?->asset_name;
    }

    /** BAST otomatis (fitur paket handover_document) dari jalur serah terima mana pun. */
    protected static function booted(): void
    {
        static::created(fn (AssetAssignment $assignment) => app(\App\Services\Asset\HandoverService::class)->fromAssignment($assignment));
    }

    protected $fillable = [
        'asset_id',
        'user_id',
        'start_at',
        'end_at',
        'assignment_type',
        'reason',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
    ];

    /**
     * Asset
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * User yang memegang aset
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * User/Admin yang melakukan assignment
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Apakah assignment ini masih aktif?
     */
    public function isActive(): bool
    {
        return is_null($this->end_at);
    }
}