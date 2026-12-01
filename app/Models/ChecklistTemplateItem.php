<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChecklistTemplateItem extends Model
{
    /** Tipe isian => label. */
    public const TYPES = [
        'ok' => 'OK / Tidak OK',
        'yesno' => 'Ya / Tidak',
        'number' => 'Angka (satuan & batas normal)',
        'text' => 'Teks / catatan',
        'photo' => 'Foto',
    ];

    protected $fillable = ['checklist_template_id', 'sort_order', 'label', 'type', 'unit', 'min_value', 'max_value', 'required', 'help'];

    protected $casts = [
        'required' => 'boolean',
        'min_value' => 'float',
        'max_value' => 'float',
        'sort_order' => 'integer',
    ];
}
