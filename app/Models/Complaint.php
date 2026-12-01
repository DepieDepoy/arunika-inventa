<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Laporan publik dari QR keluhan (tanpa login).
 */
class Complaint extends Model
{
    use \App\Models\Concerns\Auditable;

    protected string $auditModule = 'complaint';

    public const KINDS = [
        'complaint' => 'Keluhan',
        'unsafe' => 'Kondisi tidak aman (unsafe)',
        'other' => 'Lainnya',
    ];

    public const STATUSES = [
        'new' => 'Baru',
        'in_progress' => 'Ditindaklanjuti',
        'resolved' => 'Selesai',
        'rejected' => 'Ditolak',
    ];

    protected $fillable = [
        'company_id', 'branch_id', 'complaint_point_id', 'ticket_no', 'tracking_token', 'kind', 'description',
        'photo_path', 'reporter_name', 'reporter_phone', 'status', 'handled_by', 'handled_at',
        'resolution_note', 'resolved_at', 'ip_address', 'user_agent',
    ];

    protected $casts = [
        'handled_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    protected $hidden = ['ip_address', 'user_agent', 'tracking_token'];

    public function auditLabel(): ?string
    {
        return $this->ticket_no;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(ComplaintPoint::class, 'complaint_point_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function kindLabel(): string
    {
        return __(self::KINDS[$this->kind] ?? $this->kind);
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['new', 'in_progress'], true);
    }

    public function trackingUrl(): string
    {
        return route('complaints.public.track', $this->tracking_token);
    }
}
