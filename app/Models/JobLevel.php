<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Level jabatan per perusahaan. `rank` menentukan urutan (1 = terendah);
 * aturan approval membandingkan rank, bukan nama, sehingga nama bebas diubah.
 */
class JobLevel extends Model
{
    use \App\Models\Concerns\Auditable;

    protected string $auditModule = 'organization';

    protected $fillable = ['company_id', 'name', 'rank'];

    protected $casts = ['rank' => 'integer'];

    /** Template awal yang bisa dipilih lalu diedit. */
    public const TEMPLATES = [
        'simple' => ['Staff', 'Supervisor', 'Manager', 'General Manager', 'Direktur'],
        'detail' => ['Staf', 'Senior Staf', 'Koordinator', 'Supervisor', 'Senior Supervisor', 'Manager', 'General Manager', 'Direktur'],
    ];

    public function auditLabel(): ?string
    {
        return $this->name;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
