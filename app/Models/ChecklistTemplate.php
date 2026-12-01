<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Template checklist maintenance per kategori / subkategori aset. */
class ChecklistTemplate extends Model
{
    use \App\Models\Concerns\Auditable;

    protected string $auditModule = 'maintenance_checklist';

    protected $fillable = ['company_id', 'name', 'description', 'is_active', 'created_by'];

    protected $casts = ['is_active' => 'boolean'];

    public function auditLabel(): ?string
    {
        return $this->name;
    }

    public function items(): HasMany
    {
        return $this->hasMany(ChecklistTemplateItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(ChecklistTemplateTarget::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(MaintenanceChecklist::class);
    }
}
