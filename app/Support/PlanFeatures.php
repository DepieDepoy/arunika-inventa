<?php

namespace App\Support;

use App\Services\Subscription\SubscriptionService;

/**
 * Fitur premium yang dibuka per paket (dicentang di Backoffice → Paket & Harga).
 *
 * Fitur mengikuti paket yang berlaku hari ini. Bila paket turun / habis, menu fitur
 * disembunyikan lagi; data yang sudah diisi tetap tersimpan dan muncul kembali saat
 * paket dinaikkan.
 */
class PlanFeatures
{
    public const ORG_STRUCTURE = 'org_structure';
    public const APPROVAL_CHAIN = 'approval_chain';
    public const MAINTENANCE_CHECKLIST = 'maintenance_checklist';
    public const MAINTENANCE_CONFIRMATION = 'maintenance_confirmation';
    public const MULTI_ENTITY = 'multi_entity';
    public const PUBLIC_COMPLAINT = 'public_complaint';
    public const HANDOVER_DOCUMENT = 'handover_document';
    public const ASSET_GROUP = 'asset_group';

    /** Kode => [label, keterangan] untuk backoffice. */
    public const CATALOG = [
        self::ORG_STRUCTURE => [
            'Struktur organisasi',
            'Departemen, level jabatan yang bisa diatur sendiri, atasan langsung, import struktur dari Excel/HRIS.',
        ],
        self::APPROVAL_CHAIN => [
            'Approval berjenjang',
            'Approval mengikuti rantai atasan dengan syarat minimal level per tahap (butuh Struktur organisasi).',
        ],
        self::MAINTENANCE_CHECKLIST => [
            'Checklist maintenance',
            'Template checklist per kategori/subkategori (AC, kendaraan, genset, dll) yang wajib diisi teknisi. Bawaan: Enterprise.',
        ],
        self::MAINTENANCE_CONFIRMATION => [
            'Konfirmasi pelapor',
            'Setelah perbaikan selesai, pelapor mengonfirmasi hasil (sesuai / belum beres = request lanjutan otomatis). Diaktifkan per perusahaan di Profil Perusahaan. Bawaan: Enterprise.',
        ],
        self::MULTI_ENTITY => [
            'Multi-PT (grup perusahaan)',
            'Banyak PT / anak perusahaan dalam satu akun: cabang dikelompokkan per PT, Administrator di kantor induk PT melihat semua cabang PT-nya, holding melihat semuanya. Bawaan: Enterprise.',
        ],
        self::PUBLIC_COMPLAINT => [
            'QR Keluhan',
            'QR yang ditempel per cabang / lokasi: siapa pun bisa melapor keluhan atau kondisi tidak aman tanpa login; laporan masuk ke cabang & PT pemilik QR. Bawaan: Enterprise.',
        ],
        self::HANDOVER_DOCUMENT => [
            'BAST (berita acara serah terima)',
            'Berita acara otomatis saat aset diserahkan, dialihkan, dikembalikan, atau dimutasi antar-cabang; penerima mengonfirmasi lewat login (pengganti tanda tangan), siap cetak dengan kop PT. Bawaan: Enterprise.',
        ],
        self::ASSET_GROUP => [
            'Aset kelompok',
            'Satu kode aset untuk beberapa unit sejenis (mis. 8 lampu ruang meeting) dengan penghapusan sebagian. Bawaan: Enterprise.',
        ],
    ];

    /** Teks singkat untuk kartu paket (landing & halaman Langganan), diterjemahkan lewat __(). */
    public const PUBLIC_LABELS = [
        self::ORG_STRUCTURE => 'Struktur organisasi: departemen, level jabatan & atasan',
        self::APPROVAL_CHAIN => 'Approval berjenjang mengikuti atasan',
        self::MAINTENANCE_CHECKLIST => 'Checklist maintenance seragam per jenis aset',
        self::MAINTENANCE_CONFIRMATION => 'Konfirmasi hasil perbaikan oleh pelapor',
        self::MULTI_ENTITY => 'Multi-PT: banyak anak perusahaan dalam satu akun',
        self::PUBLIC_COMPLAINT => 'QR keluhan & laporan kondisi tidak aman',
        self::HANDOVER_DOCUMENT => 'BAST otomatis + konfirmasi penerima',
        self::ASSET_GROUP => 'Aset kelompok (jumlah unit) & penghapusan sebagian',
    ];

    /**
     * Label fitur premium sebuah paket, urut sesuai katalog.
     *
     * @return array<int, string>
     */
    public static function labels(?array $features): array
    {
        $features = (array) $features;

        return array_values(array_map(
            fn ($code) => __(self::PUBLIC_LABELS[$code]),
            array_filter(array_keys(self::PUBLIC_LABELS), fn ($code) => in_array($code, $features, true)
                && ($code !== self::APPROVAL_CHAIN || in_array(self::ORG_STRUCTURE, $features, true)))
        ));
    }

    /** @var array<int, array<int, string>> */
    protected static array $cache = [];

    public static function has(?int $companyId, string $feature): bool
    {
        if (!$companyId) {
            return false;
        }

        if (!array_key_exists($companyId, static::$cache)) {
            $plan = app(SubscriptionService::class)->current($companyId)?->plan;
            static::$cache[$companyId] = array_values((array) ($plan?->features ?? []));
        }

        $features = static::$cache[$companyId];

        // Approval berjenjang selalu butuh struktur organisasi.
        if ($feature === self::APPROVAL_CHAIN && !in_array(self::ORG_STRUCTURE, $features, true)) {
            return false;
        }

        return in_array($feature, $features, true);
    }

    /** Dipakai setelah paket berubah dalam request yang sama (dan di tes). */
    public static function flush(): void
    {
        static::$cache = [];
    }
}
