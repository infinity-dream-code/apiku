<?php

namespace Tests\Unit;

use App\Services\Community\CommunityRosterImportService;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class CommunityRosterImportServiceTest extends TestCase
{
    private CommunityRosterImportService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CommunityRosterImportService;
    }

    public function test_csv_nik_only_without_header(): void
    {
        $content = "3201010101010001\n3201010101010002\n";
        $file = UploadedFile::fake()->createWithContent('nik.txt', $content);

        $rows = $this->service->parseFile($file);

        $this->assertCount(2, $rows);
        $this->assertSame('3201010101010001', $rows[0]['nik']);
        $this->assertNull($rows[0]['name']);
    }

    public function test_csv_header_nomor_induk_kependudukan(): void
    {
        $content = "Nomor Induk Kependudukan,Nama\n3201010101010001,Budi\n3201010101010002,Siti\n";
        $file = UploadedFile::fake()->createWithContent('warga.csv', $content);

        $rows = $this->service->parseFile($file);

        $this->assertCount(2, $rows);
        $this->assertSame('3201010101010001', $rows[0]['nik']);
        $this->assertSame('Budi', $rows[0]['name']);
    }

    public function test_csv_header_nik_ktp_variant(): void
    {
        $content = "NIK KTP\n3201010101010009\n";
        $file = UploadedFile::fake()->createWithContent('a.csv', $content);

        $rows = $this->service->parseFile($file);

        $this->assertCount(1, $rows);
        $this->assertSame('3201010101010009', $rows[0]['nik']);
    }

    public function test_excel_xlsx_nik_only(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', '3201010101010011');
        $sheet->setCellValue('A2', '3201010101010012');

        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $file = new UploadedFile($path, 'roster.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $rows = $this->service->parseFile($file);

        @unlink($path);

        $this->assertCount(2, $rows);
        $this->assertSame('3201010101010011', $rows[0]['nik']);
    }

    public function test_extract_nik_from_messy_text_like_pdf(): void
    {
        $text = "Daftar warga\nNIK: 3201.0101.0101.0013\nLainnya 3201010101010014 dan catatan";
        $rows = $this->service->extractNikOnlyFromText($text);

        $niks = array_column($rows, 'nik');
        $this->assertContains('3201010101010013', $niks);
        $this->assertContains('3201010101010014', $niks);
    }
}
