<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * BAST — Berita Acara Serah Terima. Isi dokumen adalah salinan saat dibuat.
 */
class HandoverDocument extends Model
{
    use \App\Models\Concerns\Auditable;

    protected string $auditModule = 'handover';

    public const TYPES = [
        'assign' => 'Serah terima aset',
        'transfer' => 'Pengalihan aset',
        'return' => 'Pengembalian aset',
        'branch_transfer' => 'Mutasi antar-cabang',
    ];

    protected $fillable = [
        'company_id', 'branch_id', 'document_no', 'type', 'asset_assignment_id', 'branch_transfer_id',
        'entity_name', 'branch_name', 'first_party_id', 'first_party_name', 'first_party_title',
        'second_party_id', 'second_party_name', 'second_party_title', 'items', 'notes', 'handed_at',
        'status', 'confirmed_at', 'confirmed_by', 'confirm_note',
    ];

    protected $casts = [
        'items' => 'array',
        'handed_at' => 'datetime',
        'confirmed_at' => 'datetime',
    ];

    public function auditLabel(): ?string
    {
        return $this->document_no;
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }
}
