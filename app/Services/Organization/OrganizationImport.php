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

        $levels = $book->createSheet();
        $levels->setTitle('Level');
        $levels->fromArray(['Urutan', 'Level (yang sudah ada)'], null, 'A1');
        $levels->getStyle('A1:B1')->getFont()->setBold(true);
        foreach (JobLevel::query()->where('company_id', $companyId)->orderBy('rank')->get() as $i => $level) {
            $levels->fromArray([$level->rank, $level->name], null, 'A' . ($i + 2));
        }
        $levels->getColumnDimension('B')->setAutoSize(true);

        return $book;
    }

    /**
     * Baca & periksa file. Tidak menyimpan apa pun.
     *
     * @return array{rows: array, errors: array, new_levels: array, new_departments: array, changes: int}
     */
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
        $byNik = $users->groupBy(fn ($u) => trim((string) $u->nik));
        $levels = JobLevel::query()->where('company_id', $companyId)->get()->keyBy(fn ($l) => mb_strtolower($l->name));
        $departments = Department::query()->where('company_id', $companyId)->get()->keyBy(fn ($d) => mb_strtolower($d->name));

        $cell = fn (array $r, string $key) => isset($index[$key]) ? trim((string) ($r[$index[$key]] ?? '')) : '';

        $rows = [];
        $errors = [];
        $newLevels = [];
        $newDepartments = [];
        $seen = [];
        // superior final per user id, untuk cek putaran (A atasan B, B atasan A).
        $superiorOf = $users->pluck('superior_id', 'id')->map(fn ($v) => $v ? (int) $v : null)->all();

        foreach ($data as $i => $r) {
            $line = $i + 2;
            $nik = $cell($r, 'nik');
            $matches = $byNik->get($nik);

            if ($nik === '' || !$matches) {
                $errors[] = ['row' => $line, 'message' => __('NIK ":p1" tidak ditemukan di data user.', ['p1' => $nik])];
                continue;
            }
            if ($matches->count() > 1) {
                $errors[] = ['row' => $line, 'message' => __('NIK ":p1" dipakai lebih dari satu user.', ['p1' => $nik])];
                continue;
            }
            if (isset($seen[$nik])) {
                $errors[] = ['row' => $line, 'message' => __('NIK ":p1" muncul lebih dari sekali di file.', ['p1' => $nik])];
                continue;
            }
            $seen[$nik] = true;

            $user = $matches->first();
            $row = ['line' => $line, 'user_id' => $user->id, 'nik' => $nik, 'name' => $user->name, 'changes' => []];

            $title = mb_substr($cell($r, 'job_title'), 0, 100);
            if ($title !== '' && $title !== (string) $user->job_title) {
                $row['changes']['job_title'] = $title;
            }

            $level = mb_substr($cell($r, 'level'), 0, 60);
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
                $sup = $byNik->get($superiorNik);
                if (!$sup || $sup->count() > 1) {
                    $errors[] = ['row' => $line, 'message' => __('NIK atasan ":p1" tidak ditemukan.', ['p1' => $superiorNik])];
                    continue;
                }
                $sup = $sup->first();
                if ((int) $sup->id === (int) $user->id) {
                    $errors[] = ['row' => $line, 'message' => __('Atasan tidak boleh diri sendiri.')];
                    continue;
                }
                if ((int) $sup->id !== (int) $user->superior_id) {
                    $row['changes']['superior_id'] = $sup->id;
                    $row['superior_name'] = $sup->name;
                }
                $superiorOf[$user->id] = (int) $sup->id;
            }

            if ($row['changes']) {
                $rows[] = $row;
            }
        }

        // Cek putaran atasan setelah semua baris diterapkan.
        foreach ($rows as $k => $row) {
            if (!isset($row['changes']['superior_id'])) {
                continue;
            }
            $seenIds = [$row['user_id'] => true];
            $cur = $superiorOf[$row['user_id']] ?? null;
            $steps = 0;
            while ($cur && $steps++ < 200) {
                if (isset($seenIds[$cur])) {
                    $errors[] = ['row' => $row['line'], 'message' => __('Atasan :p1 membuat rantai berputar (saling menjadi atasan).', ['p1' => $row['nik']])];
                    unset($rows[$k]);
                    break;
                }
                $seenIds[$cur] = true;
                $cur = $superiorOf[$cur] ?? null;
            }
        }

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
                $user = User::query()->where('company_id', $companyId)->find($row['user_id']);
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
