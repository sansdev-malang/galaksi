<?php

namespace App\Services\Families;

use App\Models\Event;
use App\Models\Family;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class FamilyImportService
{
    public const VALID_UNITS = ['PAUD', 'SD', 'SMP'];

    /**
     * Import or merge parents (KK) and students across PAUD, SD, and SMP from CSV/TXT/XLSX.
     *
     * @return array{
     *     imported_rows: int,
     *     families_created: int,
     *     families_updated: int,
     *     children_added: int,
     *     skipped_rows: int,
     *     warnings: array<int, string>
     * }
     */
    public function import(Event $event, UploadedFile $file, string $defaultUnit = 'AUTO', int $defaultMaxFreeTickets = 2): array
    {
        $rows = $this->parseFile($file);
        if (count($rows) < 2) {
            throw ValidationException::withMessages([
                'file' => 'File tidak berisi baris data yang valid. Minimal terdapat 1 baris header dan 1 baris data.',
            ]);
        }

        $headerRow = array_map(fn ($h) => $this->normalizeHeader((string) $h), $rows[0]);
        $colMap = $this->resolveColumns($headerRow);

        if ($colMap['kk_number'] === null || $colMap['parent_name'] === null) {
            throw ValidationException::withMessages([
                'file' => 'Header wajib tidak ditemukan. Pastikan terdapat kolom "no_kk" dan "nama_wali". Unduh template CSV untuk contoh format.',
            ]);
        }

        $grouped = [];
        $skipped = 0;
        $warnings = [];
        $importedRows = 0;

        foreach (array_slice($rows, 1) as $index => $row) {
            $lineNo = $index + 2;
            $hasContent = false;
            foreach ($row as $cell) {
                if (trim((string) $cell) !== '') {
                    $hasContent = true;
                    break;
                }
            }
            if (! $hasContent) {
                continue;
            }

            $kk = $this->cleanKkNumber($this->cell($row, $colMap['kk_number']));
            $parentName = trim($this->cell($row, $colMap['parent_name']));

            if ($kk === '' || $parentName === '') {
                $skipped++;
                if (count($warnings) < 10) {
                    $warnings[] = "Baris {$lineNo} dilewati: Nomor KK atau Nama Wali kosong.";
                }

                continue;
            }

            $importedRows++;
            $accessCode = strtoupper(trim($this->cell($row, $colMap['access_code'])));
            $phone = $this->cleanPhone($this->cell($row, $colMap['phone']));
            $studentName = trim($this->cell($row, $colMap['student_name']));
            $nis = $this->cleanKkNumber($this->cell($row, $colMap['nis']));
            $birthDate = $this->normalizeBirthDate($this->cell($row, $colMap['birth_date']));
            $rawUnit = trim($this->cell($row, $colMap['unit']));
            $className = trim($this->cell($row, $colMap['class_name']));
            $quotaRaw = trim($this->cell($row, $colMap['max_free_tickets']));
            $quota = is_numeric($quotaRaw) ? max(1, min(10, (int) $quotaRaw)) : $defaultMaxFreeTickets;

            $resolvedUnit = $this->normalizeUnit($rawUnit !== '' ? $rawUnit : $defaultUnit);

            if (! isset($grouped[$kk])) {
                $grouped[$kk] = [
                    'kk_number' => $kk,
                    'access_code' => $accessCode,
                    'parent_name' => $parentName,
                    'phone' => $phone,
                    'max_free_tickets' => $quota,
                    'children' => [],
                ];
            } else {
                if ($grouped[$kk]['access_code'] === '' && $accessCode !== '') {
                    $grouped[$kk]['access_code'] = $accessCode;
                }
                if ($grouped[$kk]['phone'] === '' && $phone !== '') {
                    $grouped[$kk]['phone'] = $phone;
                }
                if ($quota > $grouped[$kk]['max_free_tickets']) {
                    $grouped[$kk]['max_free_tickets'] = $quota;
                }
            }

            if ($studentName !== '') {
                $childRow = [
                    'name' => $studentName,
                    'unit' => $resolvedUnit,
                    'class_name' => $className !== '' ? $className : '-',
                ];
                if ($nis !== '') {
                    $childRow['nis'] = $nis;
                }
                if ($birthDate !== null) {
                    $childRow['birth_date'] = $birthDate;
                }
                $grouped[$kk]['children'][] = $childRow;
            }
        }

        if (empty($grouped)) {
            throw ValidationException::withMessages([
                'file' => 'Tidak ada data wali murid yang berhasil dibaca dari file.',
            ]);
        }

        $created = 0;
        $updated = 0;
        $childrenAdded = 0;

        DB::transaction(function () use ($event, $grouped, &$created, &$updated, &$childrenAdded) {
            foreach ($grouped as $kk => $payload) {
                /** @var Family|null $existing */
                $existing = Family::where('event_id', $event->id)
                    ->where('kk_number', $kk)
                    ->lockForUpdate()
                    ->first();

                $existingChildren = $existing?->children ?? [];
                $mergedChildren = is_array($existingChildren) ? $existingChildren : [];

                foreach ($payload['children'] as $child) {
                    $duplicate = false;
                    foreach ($mergedChildren as $idx => $cur) {
                        $curName = mb_strtolower(trim((string) ($cur['name'] ?? '')));
                        $curUnit = $this->normalizeUnit((string) ($cur['unit'] ?? ''));
                        if ($curName === mb_strtolower($child['name']) && $curUnit === $child['unit']) {
                            if (($child['class_name'] ?? '-') !== '-' && trim((string) ($cur['class_name'] ?? '')) !== $child['class_name']) {
                                $mergedChildren[$idx]['class_name'] = $child['class_name'];
                            }
                            if (! empty($child['nis'])) {
                                $mergedChildren[$idx]['nis'] = $child['nis'];
                            }
                            if (! empty($child['birth_date'])) {
                                $mergedChildren[$idx]['birth_date'] = $child['birth_date'];
                            }
                            $duplicate = true;
                            break;
                        }
                    }

                    if (! $duplicate) {
                        $mergedChildren[] = $child;
                        $childrenAdded++;
                    }
                }

                if ($existing) {
                    $updates = [
                        'parent_name' => $payload['parent_name'] !== '' ? $payload['parent_name'] : $existing->parent_name,
                        'children' => array_values($mergedChildren),
                        'is_active' => true,
                    ];

                    if ($payload['phone'] !== '') {
                        $updates['phone'] = $payload['phone'];
                    }

                    if ($payload['access_code'] !== '' && $payload['access_code'] !== $existing->access_code) {
                        $conflict = Family::where('event_id', $event->id)
                            ->where('access_code', $payload['access_code'])
                            ->where('id', '!=', $existing->id)
                            ->exists();
                        if (! $conflict) {
                            $updates['access_code'] = $payload['access_code'];
                        }
                    }

                    if ($payload['max_free_tickets'] > (int) $existing->max_free_tickets) {
                        $updates['max_free_tickets'] = $payload['max_free_tickets'];
                    }

                    $existing->update($updates);
                    $updated++;
                } else {
                    $accessCode = $this->ensureUniqueAccessCode($event->id, $payload['access_code']);
                    Family::create([
                        'event_id' => $event->id,
                        'kk_number' => $kk,
                        'access_code' => $accessCode,
                        'parent_name' => $payload['parent_name'],
                        'phone' => $payload['phone'] !== '' ? $payload['phone'] : null,
                        'children' => array_values($mergedChildren),
                        'max_free_tickets' => $payload['max_free_tickets'],
                        'claimed_count' => 0,
                        'is_active' => true,
                    ]);
                    $created++;
                }
            }
        });

        return [
            'imported_rows' => $importedRows,
            'families_created' => $created,
            'families_updated' => $updated,
            'children_added' => $childrenAdded,
            'skipped_rows' => $skipped,
            'warnings' => $warnings,
        ];
    }

    public function normalizeUnit(string $rawUnit): string
    {
        $u = strtoupper(trim($rawUnit));
        if ($u === '' || $u === 'AUTO') {
            return 'PAUD';
        }
        if (str_contains($u, 'SMP') || str_contains($u, 'JUNIOR')) {
            return 'SMP';
        }
        if (preg_match('/^(SD|MI|ELEMENTARY)/', $u) || str_contains($u, 'SEKOLAH DASAR')) {
            return 'SD';
        }
        if (
            str_contains($u, 'PAUD') ||
            str_contains($u, 'TK') ||
            str_contains($u, 'KB') ||
            str_contains($u, 'PG') ||
            str_contains($u, 'TPA') ||
            str_contains($u, 'DAYCARE') ||
            str_contains($u, 'PLAYGROUP')
        ) {
            return 'PAUD';
        }

        return in_array($u, self::VALID_UNITS, true) ? $u : 'PAUD';
    }

    public function templateCsvContent(): string
    {
        $bom = "\xEF\xBB\xBF";
        $lines = [
            ['no_kk', 'kode_akses', 'nama_wali', 'no_wa', 'nis', 'nama_siswa', 'tanggal_lahir', 'unit', 'kelas', 'kuota_tiket'],
            ['3573011205120001', 'KK-SALEH01', 'Bapak Ahmad Fauzi', '081211110001', '20271001', 'Aisyah Humaira', '2021-05-12', 'PAUD', 'TK B - Merpati', '2'],
            ['3573011205120001', 'KK-SALEH01', 'Bapak Ahmad Fauzi', '081211110001', '20241002', 'Zaidan Al-Fatih', '2017-08-19', 'SD', 'SD 3 - Ibnu Sina', '2'],
            ['3573010904110004', 'KK-SALEH04', 'Ibu Ratna Kusumawardani', '081211110004', '20201007', 'Bagas Putra', '2014-07-15', 'SMP', 'SMP 7 - Khalid', '2'],
            ['3573010904110004', 'KK-SALEH04', 'Ibu Ratna Kusumawardani', '081211110004', '20221006', 'Alya Putri', '2015-04-09', 'SD', 'SD 5 - Umar', '2'],
        ];

        $out = fopen('php://temp', 'r+');
        foreach ($lines as $row) {
            fputcsv($out, $row);
        }
        rewind($out);
        $csv = stream_get_contents($out) ?: '';
        fclose($out);

        return $bom.$csv;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function parseFile(UploadedFile $file): array
    {
        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->guessExtension()));
        $path = $file->getRealPath();
        if (! $path || ! is_file($path)) {
            throw ValidationException::withMessages(['file' => 'File unggahan tidak dapat dibaca.']);
        }

        if ($ext === 'xlsx') {
            return $this->parseXlsx($path);
        }

        if (! in_array($ext, ['csv', 'txt'], true)) {
            throw ValidationException::withMessages(['file' => 'Format file harus .csv, .txt, atau .xlsx.']);
        }

        return $this->parseCsv($path);
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function parseCsv(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            return [];
        }

        // Strip UTF-8 BOM if present
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $firstLine = strtok($raw, "\r\n") ?: '';
        $delimiter = ',';
        $semiCount = substr_count($firstLine, ';');
        $commaCount = substr_count($firstLine, ',');
        $tabCount = substr_count($firstLine, "\t");

        if ($tabCount > $commaCount && $tabCount >= $semiCount) {
            $delimiter = "\t";
        } elseif ($semiCount > $commaCount) {
            $delimiter = ';';
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $raw);
        rewind($stream);

        $rows = [];
        while (($data = fgetcsv($stream, 0, $delimiter)) !== false) {
            $rows[] = array_map(fn ($v) => trim((string) $v), $data);
        }
        fclose($stream);

        return $rows;
    }

    /**
     * Minimal zero-dependency XLSX reader using ZipArchive + SimpleXML.
     *
     * @return array<int, array<int, string>>
     */
    private function parseXlsx(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages(['file' => 'Ekstensi ZIP server tidak aktif. Silakan simpan file sebagai CSV terlebih dahulu.']);
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'File XLSX tidak valid atau rusak.']);
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $xml = @simplexml_load_string($sharedXml);
            if ($xml && isset($xml->si)) {
                foreach ($xml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $text = '';
                        foreach ($si->r as $run) {
                            $text .= (string) ($run->t ?? '');
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name && str_starts_with($name, 'xl/worksheets/sheet') && str_ends_with($name, '.xml')) {
                    $sheetXml = $zip->getFromName($name);
                    break;
                }
            }
        }
        $zip->close();

        if ($sheetXml === false) {
            throw ValidationException::withMessages(['file' => 'Worksheet tidak ditemukan di file XLSX.']);
        }

        $xml = @simplexml_load_string($sheetXml);
        if (! $xml || ! isset($xml->sheetData->row)) {
            return [];
        }

        $rows = [];
        foreach ($xml->sheetData->row as $rowNode) {
            $rowArr = [];
            foreach ($rowNode->c as $cell) {
                $ref = (string) ($cell['r'] ?? '');
                $colIndex = $this->columnLettersToIndex($ref);
                $type = (string) ($cell['t'] ?? '');
                $val = '';

                if ($type === 's') {
                    $idx = (int) ($cell->v ?? -1);
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = (string) ($cell->is->t ?? '');
                } else {
                    $val = (string) ($cell->v ?? '');
                }

                if ($colIndex >= 0) {
                    while (count($rowArr) < $colIndex) {
                        $rowArr[] = '';
                    }
                    $rowArr[$colIndex] = trim($val);
                } else {
                    $rowArr[] = trim($val);
                }
            }
            $rows[] = $rowArr;
        }

        return $rows;
    }

    private function columnLettersToIndex(string $cellRef): int
    {
        if (! preg_match('/^([A-Z]+)/i', $cellRef, $m)) {
            return -1;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    private function normalizeHeader(string $header): string
    {
        $h = mb_strtolower(trim($header));
        $h = preg_replace('/[\s\-\.]+/', '_', $h) ?? $h;

        return trim($h, '_');
    }

    /**
     * @param  array<int, string>  $headers
     * @return array<string, int|null>
     */
    private function resolveColumns(array $headers): array
    {
        $aliases = [
            'kk_number' => ['no_kk', 'nomor_kk', 'kk_number', 'kk', 'nik_kk'],
            'access_code' => ['kode_akses', 'access_code', 'kode', 'pin', 'kode_kk'],
            'parent_name' => ['nama_wali', 'nama_orang_tua', 'nama_ortu', 'parent_name', 'wali_murid', 'orang_tua'],
            'phone' => ['no_wa', 'wa', 'phone', 'no_hp', 'hp', 'telepon', 'whatsapp'],
            'nis' => ['nis', 'nisn', 'no_induk', 'nomor_induk', 'student_id'],
            'student_name' => ['nama_siswa', 'nama_anak', 'student_name', 'siswa', 'anak', 'nama_murid'],
            'birth_date' => ['tanggal_lahir', 'tgl_lahir', 'dob', 'birth_date', 'lahir'],
            'unit' => ['unit', 'jenjang', 'satuan_pendidikan'],
            'class_name' => ['kelas', 'class', 'class_name', 'rombel', 'kelompok'],
            'max_free_tickets' => ['kuota_tiket', 'kuota', 'max_free_tickets', 'hak_tiket'],
        ];

        $map = array_fill_keys(array_keys($aliases), null);
        foreach ($headers as $idx => $h) {
            foreach ($aliases as $key => $candidates) {
                if ($map[$key] === null && in_array($h, $candidates, true)) {
                    $map[$key] = $idx;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * @param  array<int, string>  $row
     */
    private function cell(array $row, ?int $index): string
    {
        if ($index === null || ! array_key_exists($index, $row)) {
            return '';
        }

        return (string) $row[$index];
    }

    private function cleanKkNumber(string $raw): string
    {
        $cleaned = trim($raw);
        $cleaned = ltrim($cleaned, "'");

        // Keep alphanumeric KK codes (e.g. 3573... or KK-SALEH01) intact
        return preg_replace('/\s+/', '', $cleaned) ?? $cleaned;
    }

    private function cleanPhone(string $raw): string
    {
        $cleaned = trim(ltrim($raw, "'"));
        if ($cleaned === '') {
            return '';
        }

        // Split multi-number cells like "0812xxx / 0856xxx" and take the first valid segment
        $parts = preg_split('/[\/,;|\n]+/', $cleaned) ?: [$cleaned];
        $first = trim((string) ($parts[0] ?? ''));
        $digits = preg_replace('/\D+/', '', $first) ?? '';

        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '0'.$digits;
        }

        // Handle two concatenated mobile numbers without separator (e.g. 081235752934081235541077)
        if (strlen($digits) >= 16 && preg_match('/^(08\d{8,12})(?:08|628)\d+$/', $digits, $m)) {
            $digits = $m[1];
        }

        return substr($digits, 0, 30);
    }

    public function normalizeBirthDate(string $raw): ?string
    {
        $val = trim(ltrim($raw, "'"));
        if ($val === '') {
            return null;
        }

        // Handle numeric Excel serial date (days since 1899-12-30)
        if (is_numeric($val)) {
            $serial = (float) $val;
            if ($serial >= 15000 && $serial <= 65000) {
                try {
                    return \Carbon\CarbonImmutable::create(1899, 12, 30, 0, 0, 0)
                        ->addDays((int) round($serial))
                        ->format('Y-m-d');
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d'] as $fmt) {
            try {
                $dt = \Carbon\CarbonImmutable::createFromFormat('!'.$fmt, $val);
                if ($dt && $dt->year >= 1995 && $dt->year <= ((int) now()->format('Y') + 1)) {
                    return $dt->format('Y-m-d');
                }
            } catch (\Throwable) {
                // try next format
            }
        }

        try {
            $ts = strtotime($val);
            if ($ts !== false) {
                $dt = \Carbon\CarbonImmutable::createFromTimestamp($ts);
                if ($dt->year >= 1995 && $dt->year <= ((int) now()->format('Y') + 1)) {
                    return $dt->format('Y-m-d');
                }
            }
        } catch (\Throwable) {
            // ignore
        }

        return null;
    }

    private function ensureUniqueAccessCode(int $eventId, string $preferred): string
    {
        if ($preferred !== '') {
            $exists = Family::where('event_id', $eventId)->where('access_code', $preferred)->exists();
            if (! $exists) {
                return $preferred;
            }
        }

        do {
            $candidate = 'KK-'.strtoupper(Str::random(6));
        } while (Family::where('event_id', $eventId)->where('access_code', $candidate)->exists());

        return $candidate;
    }
}
