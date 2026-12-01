<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Hasil pengisian checklist pada satu maintenance (salinan butir template saat diisi). */
class MaintenanceChecklist extends Model
{
    protected $fillable = ['company_id', 'maintenance_id', 'maintenance_request_id', 'asset_id', 'checklist_template_id', 'template_name', 'issues_count', 'filled_by'];

    protected $casts = ['issues_count' => 'integer'];

    public function answers(): HasMany
    {
        return $this->hasMany(MaintenanceChecklistAnswer::class)->orderBy('sort_order')->orderBy('id');
    }

    public function filler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'filled_by');
    }
}
