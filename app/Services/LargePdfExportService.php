<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

class LargePdfExportService
{
    /**
     * Maximum rows to render in a single DomPDF file.
     */
    public const DEFAULT_SINGLE_PDF_LIMIT = 1000;

    /**
     * Rows per PDF file when bundling into a ZIP archive.
     */
    public const DEFAULT_CHUNK_SIZE = 500;

    /**
     * Maximum rows to render via DomPDF ZIP before switching to streamed Print-to-PDF HTML
     * so shared hosting proxies do not hit 504 gateway timeout.
     */
    public const DEFAULT_ZIP_LIMIT = 2500;

    /**
     * Export an Eloquent query to PDF:
     * - <= $singleLimit rows: direct single .pdf download
     * - <= $zipLimit rows: .zip of batched .pdf parts
     * - >  $zipLimit rows: streamed Print-to-PDF HTML (if print_stream config provided)
     *
     * @param  Builder   $query
     * @param  string    $view
     * @param  callable  $viewDataCallback  fn($items, array $batchMeta): array
     * @param  string    $baseFilename
     * @param  int       $totalCount
     * @param  array     $options
     */
    public function export(
        Builder $query,
        string $view,
        callable $viewDataCallback,
        string $baseFilename,
        int $totalCount,
        array $options = []
    ): Response {
        $paper = $options['paper'] ?? 'A4';
        $orientation = $options['orientation'] ?? 'landscape';
        $singleLimit = $options['single_limit'] ?? self::DEFAULT_SINGLE_PDF_LIMIT;
        $chunkSize = $options['chunk_size'] ?? self::DEFAULT_CHUNK_SIZE;
        $zipLimit = $options['zip_limit'] ?? self::DEFAULT_ZIP_LIMIT;
        $printStream = $options['print_stream'] ?? null;

        // For massive datasets (> 2,500 rows), stream lightweight Print-to-PDF HTML so it finishes in seconds
        if ($totalCount > $zipLimit && is_array($printStream)) {
            return $this->streamPrintHtml($query, $totalCount, $printStream);
        }

        $prevMemory = ini_get('memory_limit');
        $prevTimeLimit = ini_get('max_execution_time');
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        try {
            if ($totalCount <= $singleLimit || !class_exists(ZipArchive::class)) {
                $items = $totalCount > $singleLimit
                    ? (clone $query)->limit($singleLimit)->get()
                    : (clone $query)->get();

                $data = $viewDataCallback($items, [
                    'is_batched'  => false,
                    'part'        => 1,
                    'total_parts' => 1,
                    'row_offset'  => 0,
                    'total_count' => $totalCount,
                ]);

                $output = $this->renderPdfOutput($view, $data, $paper, $orientation);

                return response($output, 200, [
                    'Content-Type'        => 'application/pdf',
                    'Content-Disposition' => 'attachment; filename="' . $baseFilename . '.pdf"',
                ]);
            }

            $totalParts = (int) ceil($totalCount / $chunkSize);
            $tempDir = storage_path('app/temp_exports');
            if (!is_dir($tempDir)) {
                mkdir($tempDir, 0755, true);
            }

            $zipPath = $tempDir . DIRECTORY_SEPARATOR . $baseFilename . '_' . uniqid('', true) . '.zip';
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Gagal membuat arsip ZIP untuk export PDF.');
            }

            $part = 0;
            (clone $query)->chunk($chunkSize, function ($items) use (
                &$part,
                $totalParts,
                $chunkSize,
                $totalCount,
                $view,
                $viewDataCallback,
                $paper,
                $orientation,
                $baseFilename,
                $zip
            ) {
                $part++;
                $rowOffset = ($part - 1) * $chunkSize;

                $data = $viewDataCallback($items, [
                    'is_batched'  => true,
                    'part'        => $part,
                    'total_parts' => $totalParts,
                    'row_offset'  => $rowOffset,
                    'total_count' => $totalCount,
                ]);

                $pdfOutput = $this->renderPdfOutput($view, $data, $paper, $orientation);
                $partFilename = sprintf('%s_part_%02d_dari_%02d.pdf', $baseFilename, $part, $totalParts);
                $zip->addFromString($partFilename, $pdfOutput);

                unset($pdfOutput, $data, $items);
                gc_collect_cycles();
            });

            $zip->close();

            return response()->download($zipPath, $baseFilename . '.zip', [
                'Content-Type' => 'application/zip',
            ])->deleteFileAfterSend(true);
        } finally {
            if ($prevMemory !== false) {
                @ini_set('memory_limit', $prevMemory);
            }
            if ($prevTimeLimit !== false && is_numeric($prevTimeLimit)) {
                @set_time_limit((int) $prevTimeLimit);
            }
        }
    }

    /**
     * Render a Blade view into raw PDF bytes with lightweight DomPDF options.
     */
    public function renderPdfOutput(string $view, array $data, string $paper = 'A4', string $orientation = 'landscape'): string
    {
        $pdf = Pdf::loadView($view, $data)
            ->setPaper($paper, $orientation)
            ->setOptions([
                'isRemoteEnabled'         => false,
                'isHtml5ParserEnabled'    => false,
                'isFontSubsettingEnabled' => false,
                'dpi'                     => 72,
                'defaultFont'             => 'Helvetica',
            ]);

        return $pdf->output();
    }

    /**
     * Stream a print-optimized HTML report in chunks for very large datasets (> 2,500 rows)
     * so the browser can save as PDF natively without server OOM or proxy timeout.
     */
    protected function streamPrintHtml(Builder $query, int $totalCount, array $config): Response
    {
        $title = e($config['title'] ?? 'Laporan Data');
        $subtitle = e($config['subtitle'] ?? '');
        $headers = $config['headers'] ?? [];
        $rowMapper = $config['row_mapper'];
        $summaryItems = $config['summary_items'] ?? [];
        $excelUrl = $config['excel_url'] ?? null;
        $csvUrl = $config['csv_url'] ?? null;
        $backUrl = $config['back_url'] ?? null;

        return response()->stream(function () use (
            $query,
            $totalCount,
            $title,
            $subtitle,
            $headers,
            $rowMapper,
            $summaryItems,
            $excelUrl,
            $csvUrl,
            $backUrl
        ) {
            @set_time_limit(300);

            echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>' . $title . '</title>';
            echo '<style>';
            echo 'body{font-family:Arial,sans-serif;font-size:11px;color:#111;margin:16px;}';
            echo '.toolbar{background:#eff6ff;border:1px solid #bfdbfe;padding:12px 16px;border-radius:8px;margin-bottom:16px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between;}';
            echo '.btn{display:inline-block;padding:8px 14px;border-radius:6px;text-decoration:none;font-weight:bold;font-size:12px;cursor:pointer;border:none;}';
            echo '.btn-primary{background:#2563eb;color:#fff;} .btn-green{background:#16a34a;color:#fff;} .btn-gray{background:#e5e7eb;color:#374151;}';
            echo '.hdr{text-align:center;margin-bottom:14px;border-bottom:2px solid #2563eb;padding-bottom:10px;}';
            echo '.hdr h1{margin:0;font-size:18px;color:#1e3a8a;} .hdr p{margin:4px 0 0;color:#555;}';
            echo 'table{width:100%;border-collapse:collapse;margin-top:10px;}';
            echo 'th,td{border:1px solid #d1d5db;padding:5px 7px;text-align:left;font-size:10px;}';
            echo 'th{background:#2563eb;color:#fff;} tr:nth-child(even){background:#f9fafb;}';
            echo '.summary{margin-top:14px;padding:10px 14px;background:#f3f4f6;border-radius:6px;font-weight:bold;}';
            echo '.summary span{margin-right:20px;}';
            echo '@media print{.no-print{display:none !important;} body{margin:0;}}';
            echo '</style></head><body>';

            echo '<div class="toolbar no-print">';
            echo '<div><strong>Mode Export Data Besar (' . number_format($totalCount, 0, ',', '.') . ' baris)</strong><br>';
            echo '<small>Data dimuat bertahap agar server tidak timeout. Klik <b>Cetak / Simpan PDF</b> untuk menyimpan sebagai PDF via browser.</small></div>';
            echo '<div style="display:flex;gap:8px;flex-wrap:wrap;">';
            echo '<button class="btn btn-primary" onclick="window.print()">Cetak / Simpan PDF (Ctrl+P)</button>';
            if ($excelUrl) {
                echo '<a class="btn btn-green" href="' . e($excelUrl) . '">Download Excel</a>';
            }
            if ($csvUrl) {
                echo '<a class="btn btn-green" href="' . e($csvUrl) . '">Download CSV</a>';
            }
            if ($backUrl) {
                echo '<a class="btn btn-gray" href="' . e($backUrl) . '">Kembali</a>';
            }
            echo '</div></div>';

            echo '<div class="hdr"><h1>' . $title . '</h1>';
            if ($subtitle !== '') {
                echo '<p>' . $subtitle . '</p>';
            }
            echo '<p>Dicetak pada: ' . date('d F Y H:i:s') . ' | Total Data: ' . number_format($totalCount, 0, ',', '.') . '</p></div>';

            echo '<table><thead><tr>';
            foreach ($headers as $h) {
                echo '<th>' . e($h) . '</th>';
            }
            echo '</tr></thead><tbody>';

            $index = 0;
            (clone $query)->chunk(500, function ($rows) use (&$index, $rowMapper) {
                foreach ($rows as $row) {
                    $index++;
                    $cells = $rowMapper($row, $index);
                    echo '<tr>';
                    foreach ($cells as $cell) {
                        echo '<td>' . e((string) $cell) . '</td>';
                    }
                    echo '</tr>';
                }
                if (ob_get_level() > 0 && ob_get_length() > 0) {
                    ob_flush();
                }
                flush();
            });

            echo '</tbody></table>';

            if (!empty($summaryItems)) {
                echo '<div class="summary">';
                foreach ($summaryItems as $label => $value) {
                    echo '<span>' . e($label) . ': ' . e((string) $value) . '</span>';
                }
                echo '</div>';
            }

            echo '</body></html>';
        }, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }
}
