<?php

namespace App\Services\Community;

use App\Support\Nik;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Smalot\PdfParser\Parser as PdfParser;

class CommunityRosterImportService
{
    /** @var list<string> */
    private const NIK_HEADERS = [
        'nik',
        'n.i.k',
        'n.i.k.',
        'no_nik',
        'no nik',
        'nomor nik',
        'nomor_nik',
        'nomor induk kependudukan',
        'nomor_induk_kependudukan',
        'no induk kependudukan',
        'no. induk kependudukan',
        'no_induk_kependudukan',
        'nik ktp',
        'nik_ktp',
        'id penduduk',
        'id_penduduk',
    ];

    /** @var list<string> */
    private const NAME_HEADERS = [
        'nama',
        'name',
        'nama lengkap',
        'nama_lengkap',
        'nama warga',
        'nama_warga',
    ];

    /** @var list<string> */
    private const PHONE_HEADERS = [
        'phone',
        'hp',
        'no hp',
        'no_hp',
        'nomor hp',
        'nomor_hp',
        'telepon',
        'no telepon',
        'wa',
        'whatsapp',
        'no wa',
        'no_wa',
    ];

    /**
     * @return array<int, array{nik: string, name: ?string, phone: ?string}>
     */
    public function parseFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: '');
        $mime = (string) $file->getMimeType();
        $path = $file->getRealPath();

        if ($path === false) {
            throw new RuntimeException('File tidak dapat dibaca.');
        }

        return match (true) {
            in_array($ext, ['csv', 'txt'], true)
                || str_contains($mime, 'csv')
                || str_contains($mime, 'text/plain') => $this->parseDelimited($path),
            in_array($ext, ['xlsx', 'xls', 'ods'], true)
                || str_contains($mime, 'spreadsheet')
                || str_contains($mime, 'excel')
                || str_contains($mime, 'officedocument.spreadsheet') => $this->parseSpreadsheet($path),
            $ext === 'pdf' || str_contains($mime, 'pdf') => $this->parsePdf($path),
            default => throw new RuntimeException(
                'Format tidak didukung. Unggah CSV, TXT, Excel (.xlsx/.xls), atau PDF.'
            ),
        };
    }

    /**
     * @return array<int, array{nik: string, name: ?string, phone: ?string}>
     */
    private function parseDelimited(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        // Deteksi delimiter umum.
        $firstLine = strtok($raw, "\r\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        if (substr_count($firstLine, "\t") > substr_count($firstLine, $delimiter)) {
            $delimiter = "\t";
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException('Gagal membuka file teks/CSV.');
        }

        $matrix = [];
        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($data === [null]) {
                continue;
            }
            $matrix[] = array_map(fn ($v) => is_string($v) ? trim($v) : (string) $v, $data);
        }
        fclose($handle);

        return $this->rowsFromMatrix($matrix);
    }

    /**
     * @return array<int, array{nik: string, name: ?string, phone: ?string}>
     */
    private function parseSpreadsheet(string $path): array
    {
        try {
            $spreadsheet = IOFactory::load($path);
        } catch (\Throwable $e) {
            throw new RuntimeException('Gagal membaca file Excel: '.$e->getMessage(), 0, $e);
        }

        $matrix = [];
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            foreach ($sheet->toArray(null, true, true, false) as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $cells = array_map(function ($v) {
                    if ($v === null) {
                        return '';
                    }
                    // Excel kadang baca NIK sebagai float scientific.
                    if (is_numeric($v) && ! is_string($v)) {
                        $asString = sprintf('%.0f', (float) $v);

                        return $asString;
                    }

                    return trim((string) $v);
                }, $row);

                if ($this->rowIsEmpty($cells)) {
                    continue;
                }
                $matrix[] = $cells;
            }
        }

        return $this->rowsFromMatrix($matrix);
    }

    /**
     * PDF: ekstrak semua pola 16 digit (NIK-only). Metadata nama jarang andal dari PDF.
     *
     * @return array<int, array{nik: string, name: ?string, phone: ?string}>
     */
    private function parsePdf(string $path): array
    {
        try {
            $pdf = (new PdfParser)->parseFile($path);
            $text = $pdf->getText();
        } catch (\Throwable $e) {
            throw new RuntimeException('Gagal membaca PDF: '.$e->getMessage(), 0, $e);
        }

        return $this->extractNikOnlyFromText($text);
    }

    /**
     * @return array<int, array{nik: string, name: ?string, phone: ?string}>
     */
    public function extractNikOnlyFromText(string $text): array
    {
        // Hilangkan pemisah umum di tengah NIK: spasi, titik, strip.
        $normalized = preg_replace('/(\d)[\s.\-](?=\d)/', '$1', $text) ?? $text;

        preg_match_all('/(?<!\d)\d{16}(?!\d)/', $normalized, $matches);
        $niks = array_values(array_unique($matches[0] ?? []));

        return array_map(
            fn (string $nik) => ['nik' => $nik, 'name' => null, 'phone' => null],
            $niks
        );
    }

    /**
     * @param  array<int, array<int, string>>  $matrix
     * @return array<int, array{nik: string, name: ?string, phone: ?string}>
     */
    private function rowsFromMatrix(array $matrix): array
    {
        if ($matrix === []) {
            return [];
        }

        $headerMap = $this->detectHeaderMap($matrix[0]);
        $start = 0;

        if ($headerMap !== null) {
            $start = 1;
        }

        $out = [];
        $seen = [];

        for ($i = $start; $i < count($matrix); $i++) {
            $cells = $matrix[$i];
            if ($this->rowIsEmpty($cells)) {
                continue;
            }

            if ($headerMap !== null) {
                $nikRaw = $cells[$headerMap['nik']] ?? null;
                $name = isset($headerMap['name']) ? ($cells[$headerMap['name']] ?? null) : null;
                $phone = isset($headerMap['phone']) ? ($cells[$headerMap['phone']] ?? null) : null;
            } else {
                // Tanpa header: cari sel yang mirip NIK; sisanya opsional name/phone.
                [$nikRaw, $name, $phone] = $this->guessColumnsWithoutHeader($cells);
            }

            $nik = Nik::normalize(is_string($nikRaw) || is_numeric($nikRaw) ? (string) $nikRaw : null);
            if ($nik === null || strlen($nik) !== 16) {
                // Fallback: scan seluruh baris untuk 16 digit.
                $fromRow = $this->extractNikOnlyFromText(implode(' ', $cells));
                foreach ($fromRow as $item) {
                    if (! isset($seen[$item['nik']])) {
                        $seen[$item['nik']] = true;
                        $out[] = $item;
                    }
                }
                continue;
            }

            if (isset($seen[$nik])) {
                continue;
            }
            $seen[$nik] = true;

            $out[] = [
                'nik' => $nik,
                'name' => $this->nullableTrim($name),
                'phone' => $this->nullableTrim($phone),
            ];
        }

        // Jika hampir tidak ketemu lewat kolom, fallback scan seluruh teks matrix.
        if ($out === []) {
            $blob = '';
            foreach ($matrix as $row) {
                $blob .= ' '.implode(' ', $row);
            }

            return $this->extractNikOnlyFromText($blob);
        }

        return $out;
    }

    /**
     * @param  array<int, string>  $headerCells
     * @return array{nik: int, name?: int, phone?: int}|null
     */
    private function detectHeaderMap(array $headerCells): ?array
    {
        $nikIndex = null;
        $nameIndex = null;
        $phoneIndex = null;
        $looksLikeHeader = false;

        foreach ($headerCells as $i => $raw) {
            $key = $this->normalizeHeaderKey((string) $raw);
            if ($key === '') {
                continue;
            }

            if ($this->headerMatches($key, self::NIK_HEADERS) || $this->fuzzyNikHeader($key)) {
                $nikIndex = $i;
                $looksLikeHeader = true;
            } elseif ($this->headerMatches($key, self::NAME_HEADERS)) {
                $nameIndex = $i;
                $looksLikeHeader = true;
            } elseif ($this->headerMatches($key, self::PHONE_HEADERS)) {
                $phoneIndex = $i;
                $looksLikeHeader = true;
            }
        }

        // Baris pertama adalah NIK valid → bukan header.
        if ($nikIndex === null) {
            $first = Nik::normalize((string) ($headerCells[0] ?? ''));
            if ($first !== null && strlen($first) === 16) {
                return null;
            }

            return null;
        }

        if (! $looksLikeHeader) {
            return null;
        }

        $map = ['nik' => $nikIndex];
        if ($nameIndex !== null) {
            $map['name'] = $nameIndex;
        }
        if ($phoneIndex !== null) {
            $map['phone'] = $phoneIndex;
        }

        return $map;
    }

    /**
     * @param  array<int, string>  $cells
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    private function guessColumnsWithoutHeader(array $cells): array
    {
        $nik = null;
        $name = null;
        $phone = null;

        foreach ($cells as $cell) {
            $normalized = Nik::normalize($cell);
            if ($normalized !== null && strlen($normalized) === 16 && $nik === null) {
                $nik = $normalized;
                continue;
            }
            $digits = preg_replace('/\D+/', '', $cell) ?? '';
            if ($nik !== null && $phone === null && strlen($digits) >= 10 && strlen($digits) <= 18) {
                $phone = $cell;
                continue;
            }
            if ($nik !== null && $name === null && $cell !== '' && ! preg_match('/^\d+$/', $cell)) {
                $name = $cell;
            }
        }

        // Satu kolom saja = NIK.
        if ($nik === null && count($cells) === 1) {
            $nik = Nik::normalize($cells[0]);
        }

        // Kolom pertama diasumsikan NIK bila belum ketemu.
        if ($nik === null && isset($cells[0])) {
            $nik = $cells[0];
            $name = $cells[1] ?? null;
            $phone = $cells[2] ?? null;
        }

        return [$nik, $name, $phone];
    }

    private function normalizeHeaderKey(string $value): string
    {
        $value = strtolower(trim($value));
        $value = str_replace(["\u{00A0}"], ' ', $value);
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return $value;
    }

    /**
     * @param  list<string>  $aliases
     */
    private function headerMatches(string $key, array $aliases): bool
    {
        $compact = str_replace([' ', '.', '_', '-'], '', $key);
        foreach ($aliases as $alias) {
            if ($key === $alias) {
                return true;
            }
            $aliasCompact = str_replace([' ', '.', '_', '-'], '', $alias);
            if ($compact === $aliasCompact) {
                return true;
            }
        }

        return false;
    }

    private function fuzzyNikHeader(string $key): bool
    {
        return str_contains($key, 'nik')
            || str_contains($key, 'induk kependudukan')
            || str_contains(str_replace([' ', '.', '_'], '', $key), 'nomorindukkependudukan');
    }

    /**
     * @param  array<int, string>  $cells
     */
    private function rowIsEmpty(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }
}
