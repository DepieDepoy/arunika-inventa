<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Satu tahap approval berjenjang. Penyetuju ditentukan saat pengajuan dibuat
 * (lihat App\Services\Approval\ApprovalChain), status:
 *  waiting  : menunggu tahap sebelumnya
 *  pending  : giliran penyetuju ini
 *  approved / rejected : sudah diputuskan
 *  cancelled: pengajuan ditarik / ditolak di tahap lain
 */
class ApprovalStep extends Model
{
    public const WAITING = 'waiting';
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'company_id', 'approvable_type', 'approvable_id', 'step_no', 'approver_id', 'min_level_id',
        'approver_level', 'reason', 'status', 'decided_by', 'decided_at', 'note',
    ];

    protected $casts = [
        'step_no' => 'integer',
        'decided_at' => 'datetime',
    ];

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function minLevel(): BelongsTo
    {
        return $this->belongsTo(JobLevel::class, 'min_level_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function reasonLabel(): string
    {
        return match ($this->reason) {
            'department_head' => __('kepala departemen'),
            'top_level' => __('level tertinggi'),
            default => __('atasan'),
        };
    }
}
