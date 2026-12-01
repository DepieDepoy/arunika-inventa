<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MaintenanceRequest extends Model
{
    use \App\Models\Concerns\Auditable;
    use \App\Models\Concerns\ScopedByAssetBranch;

    protected string $auditModule = 'maintenance_request';

    public function auditLabel(): ?string
    {
        return trim($this->request_type . ' #' . $this->getKey() . ' - ' . ($this->asset?->asset_name ?? ''), ' -');
    }

    use HasFactory;

    protected $fillable = [
        'company_id',
        'asset_id',
        'requested_by',
        'handled_by',
        'request_type',
        'description',
        'status',
        'handled_at',
        'completed_at',
        'confirmation_status',
        'confirmation_due_at',
        'confirmed_at',
        'confirmed_by',
        'confirmation_note',
        'follow_up_of_id',
    ];

    protected $casts = [
        'handled_at'   => 'datetime',
        'completed_at' => 'datetime',
        'confirmation_due_at' => 'datetime',
        'confirmed_at' => 'datetime',
    ];

    /** Label status konfirmasi pelapor (diterjemahkan lewat __()). */
    public const CONFIRMATION_LABELS = [
        'pending' => 'Menunggu konfirmasi pelapor',
        'confirmed' => 'Dikonfirmasi pelapor',
        'auto_confirmed' => 'Dikonfirmasi otomatis',
        'rejected' => 'Dikomplain pelapor',
    ];

    public function confirmer()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** Request asal (bila request ini lanjutan dari komplain pelapor). */
    public function followUpOf()
    {
        return $this->belongsTo(self::class, 'follow_up_of_id');
    }

    /** Request lanjutan yang dibuat dari komplain atas request ini. */
    public function followUps()
    {
        return $this->hasMany(self::class, 'follow_up_of_id');
    }

    public function awaitingConfirmation(): bool
    {
        return $this->status === 'completed' && $this->confirmation_status === 'pending';
    }


    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIPS
    |--------------------------------------------------------------------------
    */

    /**
     * Company pemilik request.
     */
    public function company()
    {
        return $this->belongsTo(
            Company::class,
            'company_id'
        );
    }


    /**
     * Asset yang diminta untuk maintenance / repair.
     */
    public function asset()
    {
        return $this->belongsTo(
            Asset::class,
            'asset_id'
        );
    }


    /**
     * User yang membuat request.
     */
    public function requester()
    {
        return $this->belongsTo(
            User::class,
            'requested_by'
        );
    }


    /**
     * User dari tim maintenance yang menangani request.
     */
    public function handler()
    {
        return $this->belongsTo(
            User::class,
            'handled_by'
        );
    }


    /**
     * Hasil maintenance yang dibuat ketika
     * request ini diselesaikan.
     *
     * Relasi:
     *
     * maintenance_requests.id
     *          ↓
     * maintenances.maintenance_request_id
     */
    public function maintenance()
    {
        return $this->hasOne(
            Maintenance::class,
            'maintenance_request_id'
        );
    }


    /**
     * Progress / activity log dari request.
     *
     * Setiap progress dapat memiliki beberapa foto.
     */
    public function logs()
    {
        return $this->hasMany(
            MaintenanceRequestLog::class,
            'maintenance_request_id'
        )
        ->with([
            'user',
            'photos',
        ])
        ->latest();
    }


    /*
    |--------------------------------------------------------------------------
    | STATUS HELPERS
    |--------------------------------------------------------------------------
    */

    /**
     * Status yang dianggap masih aktif.
     *
     * pending
     * in_progress
     *
     * approved sudah tidak digunakan.
     */
    public function isActive(): bool
    {
        return in_array(
            $this->status,
            [
                'pending',
                'in_progress',
            ],
            true
        );
    }


    /**
     * Apakah request masih bisa diedit?
     *
     * Hanya request pending.
     */
    public function isEditable(): bool
    {
        return $this->status === 'pending';
    }


    /**
     * Apakah request sudah selesai?
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }


    /**
     * Apakah request sedang dikerjakan?
     */
    public function isInProgress(): bool
    {
        return $this->status === 'in_progress';
    }


    /**
     * Apakah request masih menunggu teknisi?
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
