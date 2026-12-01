<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Cabang perusahaan. Setiap perusahaan selalu punya satu Kantor Pusat
 * (is_head_office) yang tidak bisa dihapus. Jumlah cabang dibatasi paket
 * (plans.max_branches), Kantor Pusat ikut dihitung.
 */
class Branch extends Model
{
    use SoftDeletes;
    use \App\Models\Concerns\Auditable;

    protected string $auditModule = 'branch';

    protected $fillable = [
        'company_id',
        'branch_code',
        'branch_name',
        'address',
        'phone',
        'pic_name',
        'is_head_office',
        // Multi-PT: kantor induk PT, nama resmi PT, dan PT induk cabang ini.
        'is_entity',
        'legal_name',
        'parent_id',
        // Cabang yang teknisinya menangani maintenance cabang ini (NULL = otomatis).
        'service_branch_id',
        'status',
    ];

    protected $casts = [
        'is_head_office' => 'boolean',
        'is_entity' => 'boolean',
        'status' => 'integer',
    ];

    public function auditLabel(): ?string
    {
        return $this->branch_name;
    }

    public function serviceBranch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Branch::class, 'service_branch_id')->withTrashed();
    }

    /** PT induk (kantor induk) cabang ini. */
    public function parent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Branch::class, 'parent_id')->withTrashed();
    }

    public function children(): HasMany
    {
        return $this->hasMany(Branch::class, 'parent_id');
    }

    /**
     * PT tempat cabang ini berada: kantor induk PT terdekat ke atas, atau Kantor
     * Pusat (holding). Dipakai untuk kop berita acara & halaman keluhan.
     */
    public function entity(): Branch
    {
        // Relasi yang dimuat dengan kolom terbatas (mis. branch:id,branch_name): muat lengkap dulu.
        $node = $this;
        if ($this->id && array_diff(['company_id', 'parent_id', 'is_entity', 'is_head_office'], array_keys($this->getAttributes()))) {
            $node = static::query()->withTrashed()->find($this->id) ?? $this;
        }

        if (!$node->company_id) {
            return $node;
        }

        $companyId = (int) $node->company_id;

        $seen = [];

        while ($node && !$node->is_entity && !$node->is_head_office && $node->parent_id && !isset($seen[$node->id])) {
            $seen[$node->id] = true;
            $node = $node->parent;
        }

        if ($node && ($node->is_entity || $node->is_head_office)) {
            return $node;
        }

        // Cabang biasa tanpa PT induk = milik holding (Kantor Pusat).
        return \App\Support\BranchAccess::headOffice($companyId);
    }

    /** Nama PT untuk dokumen: nama resmi bila diisi; holding = nama perusahaan. */
    public function entityName(): string
    {
        return self::nameOfEntity($this->entity());
    }

    public static function nameOfEntity(Branch $entity): string
    {
        return $entity->legal_name
            ?: ($entity->is_head_office ? (string) \App\Models\Company::query()->whereKey($entity->company_id)->value('company_name') : $entity->branch_name);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function label(): string
    {
        return $this->branch_name . ($this->is_head_office ? ' (Pusat)' : '');
    }
}
