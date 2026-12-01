<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceChecklistAnswer extends Model
{
    protected $fillable = ['maintenance_checklist_id', 'sort_order', 'label', 'type', 'unit', 'min_value', 'max_value', 'value', 'number_value', 'photo_path', 'is_issue'];

    protected $casts = [
        'is_issue' => 'boolean',
        'min_value' => 'float',
        'max_value' => 'float',
        'number_value' => 'float',
    ];

    public static function formatNumber(?float $v): string
    {
        if ($v === null) {
            return '';
        }

        $text = rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ',');

        return $text === '' || $text === '-' ? '0' : $text;
    }

    /** Teks jawaban untuk ditampilkan. */
    public function display(): string
    {
        return match ($this->type) {
            'ok' => $this->value === 'ok' ? __('OK') : ($this->value === 'not_ok' ? __('Tidak OK') : '—'),
            'yesno' => $this->value === 'yes' ? __('Ya') : ($this->value === 'no' ? __('Tidak') : '—'),
            'number' => $this->number_value !== null ? self::formatNumber($this->number_value) . ($this->unit ? ' ' . $this->unit : '') : '—',
            'photo' => $this->photo_path ? __('Foto terlampir') : '—',
            default => (string) ($this->value ?? '—'),
        };
    }

    /** Batas normal, mis. "60–80 psi". */
    public function rangeLabel(): ?string
    {
        if ($this->type !== 'number' || ($this->min_value === null && $this->max_value === null)) {
            return null;
        }

        return trim(($this->min_value !== null ? self::formatNumber($this->min_value) : '…') . '–'
            . ($this->max_value !== null ? self::formatNumber($this->max_value) : '…') . ' ' . ($this->unit ?? ''));
    }
}
