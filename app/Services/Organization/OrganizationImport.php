<?php

namespace App\Services\Organization;

use App\Models\Department;
use App\Models\JobLevel;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Import struktur organisasi dari Excel (hasil export HRIS atau isian manual).
 *
 * Kolom: NIK | Nama | Jabatan | Level | Departemen | NIK Atasan
 *  - Pencocokan karyawan memakai NIK (user harus sudah ada di Vasetra).
 *  - Sel kosong = data tidak diubah.
 *  - Level / departemen yang belum ada dibuat otomatis; urutan level baru
 *    ditaruh di atas level yang ada dan bisa disusun ulang setelahnya.
 */
class OrganizationImport
{
    public const MAX_ROWS = 5000;

    public const HEADERS = ['nik' => 'NIK', 'name' => 'Nama', 'job_title' => 'Jabatan', 'level' => 'Level', 'department' => 'Departemen', 'superior_nik' => 'NIK Atasan'];

    /** Template berisi karyawan saat ini, agar admin cukup melengkapi. */
    public function template(int $companyId): Spreadsheet
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Struktur');
        $sheet->fromArray(array_values(self::HEADERS), null, 'A1');
        $sheet->getStyle('A1:F1')->getFont()->setBold(true);

        $users = User::query()->where('company_id', $companyId)
            ->with(['jobLevel:id,name', 'department:id,name', 'superior:id,nik'])
            ->orderBy('name')
            ->get(['id', 'nik', 'name', 'job_title', 'job_level_id', 'department_id', 'superior_id']);

        $row = 2;
        foreach ($users as $u) {
            $sheet->setCellValueExplicit('A' . $row, (string) $u->nik, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('B' . $row, $u->name);
            $sheet->setCellValue('C' . $row, $u->job_title);
            $sheet->setCellValue('D' . $row, $u->jobLevel?->name);
            $sheet->setCellValue('E' . $row, $u->department?->name);
            $sheet->setCellValueExplicit('F' . $row, (string) ($u->superior?->nik ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $row++;
        }

        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->getStyle('A1:F1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('E8F0FD');
        $sheet->freezePane('A2');

        // Keterangan di judul kolom (muncul saat sel judul disorot).
        $notes = [
            'A1' => 'Wajib. NIK karyawan sama persis dengan data user. Jangan diubah.',
            'B1' => 'Hanya untuk dibaca, tidak ikut diubah.',
            'C1' => 'Nama posisi (teks bebas), mis. HR Manager, Teknisi AC, Staff Accounting.',
            'D1' => 'NAMA level (bukan angka), pilih dari daftar. Lihat sheet "Level".',
            'E1' => 'Nama departemen / bagian. Lihat sheet "Departemen". Nama baru akan dibuat otomatis.',
            'F1' => 'NIK atasan langsung (bukan nama). Kosongkan untuk pimpinan tertinggi.',
        ];
        foreach ($notes as $cell => $text) {
            $sheet->getComment($cell)->getText()->createTextRun($text);
            $sheet->getComment($cell)->setWidth('260pt')->setHeight('60pt');
        }

        // Sheet Level & Departemen (referensi + sumber pilihan dropdown).
        $levelList = JobLevel::query()->where('company_id', $companyId)->orderByDesc('rank')->get();
        $levels = $book->createSheet();
        $levels->setTitle('Level');
        $levels->fromArray(['Level (tertinggi di atas)', 'Urutan'], null, 'A1');
        $levels->getStyle('A1:B1')->getFont()->setBold(true);
        foreach ($levelList as $i => $level) {
            $levels->fromArray([$level->name, $level->rank], null, 'A' . ($i + 2));
        }
        $levels->getColumnDimension('A')->setAutoSize(true);

        $departmentList = Department::query()->where('company_id', $companyId)->orderBy('name')->pluck('name');
        $departments = $book->createSheet();
        $departments->setTitle('Departemen');
        $departments->setCellValue('A1', 'Departemen yang sudah ada');
        $departments->getStyle('A1')->getFont()->setBold(true);
        foreach ($departmentList as $i => $name) {
            $departments->setCellValue('A' . ($i + 2), $name);
        }
        $departments->getColumnDimension('A')->setAutoSize(true);

        // Dropdown Level & Departemen (masih boleh mengetik nama baru: hanya peringatan).
        $lastRow = max($row + 500, 1000);
        $dropdowns = [];
        if ($levelList->isNotEmpty()) {
            $dropdowns['D'] = "'Level'!\$A\$2:\$A\$" . ($levelList->count() + 1);
        }
        if ($departmentList->isNotEmpty()) {
            $dropdowns['E'] = "'Departemen'!\$A\$2:\$A\$" . ($departmentList->count() + 1);
        }
        foreach ($dropdowns as $col => $source) {
            $validation = $sheet->getCell($col . '2')->getDataValidation();
            $validation->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST)
                ->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_INFORMATION)
                ->setAllowBlank(true)
                ->setShowDropDown(true)
                ->setShowErrorMessage(true)
                ->setErrorTitle('Nama baru')
                ->setError('Nama ini belum ada di daftar dan akan dibuat otomatis saat import.')
                ->setFormula1($source);
            $sheet->setDataValidation($col . '2:' . $col . $lastRow, clone $validation);
        }

        // Petunjuk pengisian.
        $guide = $book->createSheet();
        $guide->setTitle('Petunjuk');
        $guide->fromArray([
            ['Cara mengisi template struktur organisasi'],
            [''],
            ['Kolom', 'Isi', 'Contoh'],
            ['NIK', 'Wajib. NIK karyawan, sama persis dengan data user di Vasetra. Jangan diubah.', '220145'],
            ['Nama', 'Hanya untuk memudahkan membaca. Tidak ikut diubah.', 'Budi Santoso'],
            ['Jabatan', 'Nama posisi yang tertulis di SK / kartu nama. Teks bebas, untuk tampilan & dokumen.', 'HR Manager'],
            ['Level', 'Tingkatan untuk approval. Tulis NAMA level (bukan angka), pilih dari dropdown / sheet "Level".', $levelList->first()?->name ?? 'Manager'],
            ['Departemen', 'Nama departemen / bagian. Bila belum ada akan dibuat otomatis.', 'HR & GA'],
            ['NIK Atasan', 'NIK atasan langsung (bukan nama). Kosongkan untuk pimpinan tertinggi.', '210033'],
            [''],
            ['Catatan'],
            ['1. Sel kosong = data tidak diubah. Untuk mengosongkan data, ubah lewat menu Struktur Organisasi.'],
            ['2. Jabatan ≠ Level: "HR Manager" dan "IT Manager" adalah jabatan berbeda tetapi levelnya sama-sama "Manager".'],
            ['3. Level baru yang belum ada akan dibuat di urutan teratas. Setelah import, susun urutannya di tab Level Jabatan.'],
            ['4. Jangan mengubah nama sheet "Struktur" dan baris judul (baris 1).'],
        ]);
        $guide->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $guide->getStyle('A3:C3')->getFont()->setBold(true);
        $guide->getStyle('A11')->getFont()->setBold(true);
        $guide->getColumnDimension('A')->setWidth(16);
        $guide->getColumnDimension('B')->setWidth(90);
        $guide->getColumnDimension('C')->setWidth(18);

        $book->setActiveSheetIndex(0);

        return $book;
    }

    /**
     * Baca & periksa file. Tidak menyimpan apa pun.
     *
     * @return array{rows: array, errors: array, new_levels: array, new_departments: array, changes: int}
     */
    /** Buang spasi biasa & tersembunyi (non-breaking space, zero-width) di awal/akhir. */
    public static function clean(string $value): string
    {
        return (string) preg_replace('/^[\s\x{00A0}\x{2007}\x{202F}\x{200B}\x{FEFF}]+|[\s\x{00A0}\x{2007}\x{202F}\x{200B}\x{FEFF}]+$/u', '', $value);
    }

    public static function nikKey(string $nik): string
    {
        return mb_strtoupper(self::clean($nik));
    }

    /**
     * Cari satu putaran di peta atasan [user_id => superior_id].
     *
     * @return array<int, int> anggota putaran (urut), kosong bila tidak ada
     */
    public static function findCycle(array $superiorOf): array
    {
        $done = [];
        foreach (array_keys($superiorOf) as $start) {
            if (isset($done[$start])) {
                continue;
            }
            $path = [];
            $pos = [];
            $cur = $start;
            while ($cur !== null && !isset($done[$cur])) {
                if (isset($pos[$cur])) {
                    return array_slice($path, $pos[$cur]);
                }
                $pos[$cur] = count($path);
                $path[] = $cur;
                $cur = $superiorOf[$cur] ?? null;
            }
            foreach ($path as $id) {
                $done[$id] = true;
            }
        }

        return [];
    }

    public function preview(int $companyId, UploadedFile $file): array
    {
        $sheet = IOFactory::load($file->getRealPath())->getSheet(0);
        $data = $sheet->toArray(null, true, false, false);

        $header = array_map(fn ($v) => mb_strtolower(trim((string) $v)), (array) array_shift($data));
        $index = [];
        foreach (self::HEADERS as $key => $label) {
            $pos = array_search(mb_strtolower($label), $header, true);
            if ($pos !== false) {
                $index[$key] = $pos;
            }
        }

        if (!isset($index['nik'])) {
            return ['rows' => [], 'errors' => [['row' => 1, 'message' => __('Kolom NIK tidak ditemukan di baris judul.')]], 'new_levels' => [], 'new_departments' => [], 'changes' => 0];
        }

        $data = array_values(array_filter($data, fn ($r) => trim(implode('', array_map('strval', (array) $r))) !== ''));
        if (count($data) > self::MAX_ROWS) {
            return ['rows' => [], 'errors' => [['row' => 1, 'message' => __('Maksimal :p1 baris per file.', ['p1' => self::MAX_ROWS])]], 'new_levels' => [], 'new_departments' => [], 'changes' => 0];
        }

        $users = User::query()->where('company_id', $companyId)->get(['id', 'nik', 'name', 'job_title', 'job_level_id', 'department_id', 'superior_id']);
        // NIK dicocokkan tanpa spasi tersembunyi & tanpa beda huruf besar/kecil.
        $byNik = $users->groupBy(fn ($u) => self::nikKey((string) $u->nik));
        $levels = JobLevel::query()->where('company_id', $companyId)->get()->keyBy(fn ($l) => mb_strtolower($l->name));
        $departments = Department::query()->where('company_id', $companyId)->get()->keyBy(fn ($d) => mb_strtolower($d->name));

        $cell = fn (array $r, string $key) => isset($index[$key]) ? self::clean((string) ($r[$index[$key]] ?? '')) : '';

        $rows = [];
        $errors = [];
        $newLevels = [];
        $newDepartments = [];
        $seen = [];
        $original = $users->pluck('superior_id', 'id')->map(fn ($v) => $v ? (int) $v : null)->all();
        // Atasan akhir per user setelah file diterapkan, untuk cek rantai berputar.
        $superiorOf = $original;
        $names = $users->mapWithKeys(fn ($u) => [$u->id => $u->name . ' (' . $u->nik . ')'])->all();

        foreach ($data as $i => $r) {
            $line = $i + 2;
            $nik = $cell($r, 'nik');
            $matches = $nik === '' ? null : $byNik->get(self::nikKey($nik));

            if (!$matches) {
                $errors[] = ['row' => $line, 'message' => __('NIK ":p1" tidak ditemukan di data user.', ['p1' => $nik])];
                continue;
            }
            if ($matches->count() > 1) {
                $errors[] = ['row' => $line, 'message' => __('NIK ":p1" dipakai lebih dari satu user.', ['p1' => $nik])];
                continue;
            }
            if (isset($seen[self::nikKey($nik)])) {
                $errors[] = ['row' => $line, 'message' => __('NIK ":p1" muncul lebih dari sekali di file.', ['p1' => $nik])];
                continue;
            }
            $seen[self::nikKey($nik)] = true;

            $user = $matches->first();
            $row = ['line' => $line, 'user_id' => $user->id, 'nik' => $nik, 'name' => $user->name, 'changes' => []];

            $title = mb_substr($cell($r, 'job_title'), 0, 100);
            if ($title !== '' && $title !== (string) $user->job_title) {
                $row['changes']['job_title'] = $title;
            }

            // Kolom yang bermasalah dilewati saja; kolom lain di baris yang sama tetap diterapkan.
            $level = mb_substr($cell($r, 'level'), 0, 60);
            // Bila terisi angka urutan (mis. "3"), pakai level dengan urutan itu.
            if ($level !== '' && ctype_digit($level) && !$levels->has(mb_strtolower($level))) {
                $byRank = $levels->first(fn ($l) => (int) $l->rank === (int) $level);
                if (!$byRank) {
                    $errors[] = ['row' => $line, 'message' => __('Level ":p1" tidak dikenal. Tulis nama level, mis. Manager.', ['p1' => $level]) . ' ' . __('Level tidak diubah; data lain tetap diterapkan.')];
                    $level = '';
                } else {
                    $level = $byRank->name;
                }
            }
            if ($level !== '') {
                $existing = $levels->get(mb_strtolower($level));
                if (!$existing) {
                    $newLevels[mb_strtolower($level)] = $level;
                }
                if (!$existing || (int) $existing->id !== (int) $user->job_level_id) {
                    $row['changes']['level'] = $level;
                }
            }

            $department = mb_substr($cell($r, 'department'), 0, 100);
            if ($department !== '') {
                $existing = $departments->get(mb_strtolower($department));
                if (!$existing) {
                    $newDepartments[mb_strtolower($department)] = $department;
                }
                if (!$existing || (int) $existing->id !== (int) $user->department_id) {
                    $row['changes']['department'] = $department;
                }
            }

            $superiorNik = $cell($r, 'superior_nik');
            if ($superiorNik !== '') {
                $sup = $byNik->get(self::nikKey($superiorNik));
                if (!$sup || $sup->count() > 1) {
                    $errors[] = ['row' => $line, 'message' => __('NIK atasan ":p1" tidak ditemukan.', ['p1' => $superiorNik]) . ' ' . __('Atasan tidak diubah; data lain tetap diterapkan.')];
                } elseif ((int) $sup->first()->id === (int) $user->id) {
                    $errors[] = ['row' => $line, 'message' => __('Atasan tidak boleh diri sendiri.') . ' ' . __('Atasan tidak diubah; data lain tetap diterapkan.')];
                } else {
                    $sup = $sup->first();
                    if ((int) $sup->id !== (int) $user->superior_id) {
                        $row['changes']['superior_id'] = $sup->id;
                        $row['superior_name'] = $sup->name;
                    }
                    $superiorOf[$user->id] = (int) $sup->id;
                }
            }

            if ($row['changes']) {
                $rows[$user->id] = $row;
            }
        }

        // Rantai berputar (A atasan B, B atasan A): hanya orang di dalam putaran yang
        // atasannya tidak diubah; bawahan yang rantainya melewati mereka tidak ikut ditolak.
        for ($guard = 0; $guard < 50; $guard++) {
            $cycle = self::findCycle($superiorOf);
            if (!$cycle) {
                break;
            }

            $path = implode(' → ', array_map(fn ($id) => $names[$id] ?? '#' . $id, array_merge($cycle, [$cycle[0]])));
            $fixed = false;
            foreach ($cycle as $id) {
                if (isset($rows[$id]['changes']['superior_id'])) {
                    $errors[] = ['row' => $rows[$id]['line'], 'message' => __('Atasan saling menunjuk: :p1. Perbaiki NIK Atasan salah satunya.', ['p1' => $path]) . ' ' . __('Atasan tidak diubah; data lain tetap diterapkan.')];
                    unset($rows[$id]['changes']['superior_id'], $rows[$id]['superior_name']);
                    $superiorOf[$id] = $original[$id] ?? null;
                    $fixed = true;
                }
            }
            if (!$fixed) {
                break; // putaran sudah ada sebelumnya di data (bukan dari file ini)
            }
        }

        $rows = array_filter($rows, fn ($r) => !empty($r['changes']));
        usort($rows, fn ($a, $b) => $a['line'] <=> $b['line']);
        usort($errors, fn ($a, $b) => $a['row'] <=> $b['row']);

        return [
            'rows' => array_values($rows),
            'errors' => $errors,
            'new_levels' => array_values($newLevels),
            'new_departments' => array_values($newDepartments),
            'changes' => count($rows),
        ];
    }

    /** Terapkan hasil preview. */
    public function apply(int $companyId, array $preview): int
    {
        return DB::transaction(function () use ($companyId, $preview) {
            $maxRank = (int) JobLevel::query()->where('company_id', $companyId)->max('rank');

            foreach ($preview['new_levels'] as $name) {
                JobLevel::query()->firstOrCreate(['company_id' => $companyId, 'name' => $name], ['rank' => ++$maxRank]);
            }
            foreach ($preview['new_departments'] as $name) {
                Department::query()->firstOrCreate(['company_id' => $companyId, 'name' => $name]);
            }

            $levels = JobLevel::query()->where('company_id', $companyId)->get()->keyBy(fn ($l) => mb_strtolower($l->name));
            $departments = Department::query()->where('company_id', $companyId)->get()->keyBy(fn ($d) => mb_strtolower($d->name));

            $count = 0;
            foreach ($preview['rows'] as $row) {
                // Multi-PT: admin PT hanya mengubah karyawan di cakupannya.
                $user = \App\Support\BranchAccess::scopeUsers(User::query()->where('company_id', $companyId))->find($row['user_id']);
                if (!$user) {
                    continue;
                }

                $c = $row['changes'];
                if (isset($c['job_title'])) {
                    $user->job_title = $c['job_title'];
                }
                if (isset($c['level'])) {
                    $user->job_level_id = $levels->get(mb_strtolower($c['level']))?->id;
                }
                if (isset($c['department'])) {
                    $user->department_id = $departments->get(mb_strtolower($c['department']))?->id;
                }
                if (isset($c['superior_id'])) {
                    $user->superior_id = (int) $c['superior_id'];
                }

                if ($user->isDirty()) {
                    $user->save();
                    $count++;
                }
            }

            return $count;
        });
    }
}
