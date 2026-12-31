<?php

namespace App\Domain;

use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;

class Report
{
    public static function download($format, $stats, $account, $days, $org, $sync)
    {
        $head = "SIGMA DEMO | $org | $account | $days hari terakhir | WIB";
        $stamp = 'Dibuat '.now('Asia/Jakarta')->format('d-m-Y H:i').' WIB | Snapshot simulasi: '.($sync?->timezone('Asia/Jakarta')->format('d-m-Y H:i') ?? 'N/A');
        $rows = [[$head], [$stamp], ['Metrik', 'Nilai']];
        foreach ($stats as $k => $v) {
            $rows[] = [str_starts_with($k, 'Interaksi') ? $k.' (%)' : $k, $v ?? 'N/A'];
        }
        $rows[] = ['Interaksi = suka, komentar, bagikan dan simpan / tayangan.'];
        $rows[] = ['Tiket aktif mencakup semua tanggal. N/A = data tidak tersedia.'];

        return response()->streamDownload(function () use ($format, $rows) {
            switch ($format) {
                case 'pdf':
                    $pdf = new Dompdf;
                    $html = '<style>body{font:12pt sans-serif;color:#142339}h1{color:#036b9e}p{padding:9px;border-bottom:1px solid #ddd}</style><h1>SIGMA | Laporan media</h1>';
                    foreach ($rows as $row) {
                        $html .= '<p>'.e(implode(' : ', $row)).'</p>';
                    }
                    $pdf->loadHtml($html);
                    $pdf->render();
                    echo $pdf->output();
                    break;
                case 'xlsx':
                    $book = new Spreadsheet;
                    $sheet = $book->getActiveSheet();
                    $sheet->fromArray($rows, null, 'A1', true);
                    $sheet->getColumnDimension('A')->setWidth(94);
                    $sheet->getColumnDimension('B')->setWidth(18);
                    $sheet->getStyle('A1:B3')->getFont()->setBold(true);
                    (new Xlsx($book))->save('php://output');
                    break;
                case 'docx':
                    $word = new PhpWord;
                    $section = $word->addSection();
                    foreach ($rows as $i => $row) {
                        $section->addText(implode(' : ', $row), ['bold' => $i < 3, 'size' => $i ? 11 : 15, 'color' => '163553']);
                    }
                    IOFactory::createWriter($word, 'Word2007')->save('php://output');
                    break;
                default:
                    $f = fopen('php://output', 'w');
                    foreach ($rows as $row) {
                        fputcsv($f, $row, ',', '"', '');
                    }
            }
        }, "SIGMA-DEMO.$format", ['Cache-Control' => 'private,no-store']);
    }
}
