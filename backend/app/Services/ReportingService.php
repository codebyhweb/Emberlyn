<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AnalyticsReport;

/**
 * Phase 13 — Reporting engine.
 *
 * Generates executive/growth/revenue/retention/product reports in CSV, XLSX
 * (pure-PHP OOXML writer) and PDF (pure-PHP writer — no external deps).
 */
final class ReportingService
{
    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $reportType = null, int $limit = 50, int $offset = 0): array
    {
        return AnalyticsReport::list($reportType, $limit, $offset);
    }

    /**
     * Generate a report file from a dataset builder.
     *
     * @param array<string, mixed> $params
     */
    public static function generate(string $name, string $reportType, string $format, array $params, ?int $createdBy = null): array
    {
        $formats = (array) config('analytics.export_formats', ['csv', 'xlsx', 'pdf']);
        $format = in_array($format, $formats, true) ? $format : 'csv';

        $report = AnalyticsReport::create($name, $reportType, $format, $createdBy, $params);

        $dataset = self::buildDataset($reportType, $params);
        $file = self::writeFile((int) $report['id'], $name, $format, $dataset);
        AnalyticsReport::setFilePath((int) $report['id'], $file);

        return AnalyticsReport::findById((int) $report['id']) ?? $report;
    }

    /**
     * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function buildDataset(string $reportType, array $params): array
    {
        $from = (string) ($params['from'] ?? date('Y-m-d', strtotime('-29 days')));
        $to = (string) ($params['to'] ?? date('Y-m-d'));

        switch ($reportType) {
            case 'revenue':
                $overview = MetricsAggregationService::revenueOverview();
                $rows = [];
                foreach ($overview['monthly_revenue'] as $m) {
                    $rows[] = [$m['month'], $m['revenue']];
                }
                return ['columns' => ['Month', 'Revenue (USD)'], 'rows' => $rows];
            case 'retention':
                $dash = RetentionEngineService::dashboard(200);
                $rows = [];
                foreach ($dash['curves'] as $c) {
                    $row = [$c['cohort_name'], $c['cohort_date']];
                    foreach ([1, 7, 30, 90] as $w) {
                        $row[] = round($c['curve'][$w] ?? 0, 4);
                    }
                    $rows[] = $row;
                }
                return ['columns' => ['Cohort', 'Cohort date', 'D1', 'D7', 'D30', 'D90'], 'rows' => $rows];
            case 'product':
                $usage = MetricsAggregationService::featureUsage($from, $to);
                $rows = [];
                foreach ($usage as $module => $count) {
                    $rows[] = [$module, $count];
                }
                return ['columns' => ['Module', 'Events'], 'rows' => $rows];
            case 'growth':
                $series = MetricsAggregationService::userGrowthSeries($from, $to);
                $rows = [];
                foreach ($series as $date => $count) {
                    $rows[] = [$date, $count];
                }
                return ['columns' => ['Date', 'New registrations'], 'rows' => $rows];
            case 'custom':
                $rows = [];
                foreach ((array) ($params['data'] ?? []) as $row) {
                    $rows[] = array_values((array) $row);
                }
                $columns = (array) ($params['columns'] ?? []);
                if ($columns === [] && $rows !== []) {
                    $columns = array_keys((array) ($params['data'][0] ?? []));
                }
                return ['columns' => $columns, 'rows' => $rows];
            case 'executive':
            default:
                $exec = MetricsAggregationService::executive($to);
                $rows = [
                    ['Total users', $exec['growth']['total_users']],
                    ['Total couples', $exec['growth']['total_couples']],
                    ['Active couples', $exec['growth']['active_couples']],
                    ['New registrations', $exec['growth']['new_registrations']],
                    ['DAU', $exec['engagement']['dau']],
                    ['WAU', $exec['engagement']['wau']],
                    ['MAU', $exec['engagement']['mau']],
                    ['Stickiness', $exec['engagement']['stickiness']],
                    ['MRR', $exec['revenue']['mrr']],
                    ['ARR', $exec['revenue']['arr']],
                    ['D7 retention', $exec['retention']['d7']],
                ];
                return ['columns' => ['Metric', 'Value'], 'rows' => $rows];
        }
    }

    private static function writeFile(int $reportId, string $name, string $format, array $dataset): string
    {
        $dir = (string) config('analytics.export_path', BASE_PATH . '/storage/analytics/reports');
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            abort(500, 'Cannot create export directory.', 'EXPORT_DIR');
        }
        $slug = preg_replace('/[^A-Za-z0-9]+/', '-', strtolower($name));
        $filename = $reportId . '-' . ($slug !== '' ? $slug : 'report') . '.' . $format;
        $path = rtrim($dir, '/') . '/' . $filename;

        $content = match ($format) {
            'csv' => self::toCsv($dataset),
            'xlsx' => self::toXlsx($dataset),
            'pdf' => self::toPdf($name, $dataset),
            default => self::toCsv($dataset),
        };
        file_put_contents($path, $content);

        return $path;
    }

    public static function toCsv(array $dataset): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, $dataset['columns']);
        foreach ($dataset['rows'] as $row) {
            fputcsv($out, $row);
        }
        rewind($out);
        $content = stream_get_contents($out);
        fclose($out);
        return (string) $content;
    }

    /**
     * Minimal OOXML .xlsx writer (pure PHP, STORE-only zip container).
     */
    public static function toXlsx(array $dataset): string
    {
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>';
        $sheet .= self::xlsxRow(1, $dataset['columns'], true);
        foreach ($dataset['rows'] as $i => $row) {
            $sheet .= self::xlsxRow($i + 2, $row, false);
        }
        $sheet .= '</sheetData></worksheet>';

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
                . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '</Relationships>',
            'xl/worksheets/sheet1.xml' => $sheet,
        ];

        return self::zipStore($files);
    }

    private static function xlsxRow(int $rowIndex, array $cells, bool $header): string
    {
        $xml = '<row r="' . $rowIndex . '">';
        foreach ($cells as $i => $cell) {
            $col = self::xlsxColLetter($i);
            $v = $cell;
            $t = '';
            if (is_int($v) || is_float($v)) {
                $value = (string) $v;
            } else {
                $t = ' t="inlineStr"';
                $value = '<is><t>' . htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is>';
            }
            $style = $header ? ' s="1"' : '';
            $xml .= '<c r="' . $col . $rowIndex . '"' . $t . $style . '>' . $value . '</c>';
        }
        return $xml . '</row>';
    }

    private static function xlsxColLetter(int $index): string
    {
        $letter = '';
        $index++;
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $index = (int) (($index - $mod) / 26);
        }
        return $letter;
    }

    /**
     * Minimal PDF writer (text-only, Helvetica).
     */
    public static function toPdf(string $title, array $dataset): string
    {
        $objects = [];
        $objects[] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $pageContent = self::pdfPageContent($title, $dataset);
        $objects[] = "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
        $objects[] = "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n";
        $objects[] = "4 0 obj\n<< /Length " . strlen($pageContent) . " >>\nstream\n" . $pageContent . "\nendstream\nendobj\n";
        $objects[] = "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return $pdf;
    }

    private static function pdfPageContent(string $title, array $dataset): string
    {
        $lines = [
            'BT',
            '/F1 16 Tf',
            '50 760 Td',
            '(' . self::pdfEscape($title) . ') Tj',
            '/F1 10 Tf',
            '0 -20 Td',
            '0 0 0 rg',
        ];
        $y = 0;
        // Header row.
        $lines[] = '(' . self::pdfEscape(implode('   |   ', $dataset['columns'])) . ') Tj';
        $lines[] = '0 -14 Td';
        $y = 1;
        foreach ($dataset['rows'] as $row) {
            if ($y > 48) {
                break;
            }
            $text = implode('   |   ', array_map(static fn ($c) => (string) $c, $row));
            $lines[] = '(' . self::pdfEscape($text) . ') Tj';
            $lines[] = '0 -13 Td';
            $y++;
        }
        $lines[] = 'ET';
        return implode("\n", $lines);
    }

    private static function pdfEscape(string $s): string
    {
        $s = str_replace('\\', '\\\\', $s);
        $s = str_replace('(', '\\(', $s);
        $s = str_replace(')', '\\)', $s);
        // Strip non-Latin1 so the PDF doesn't break.
        return (string) preg_replace('/[^\x20-\x7E]/', '', $s);
    }

    /**
     * Minimal STORE-only ZIP container writer.
     *
     * @param array<string, string> $files path => content
     */
    private static function zipStore(array $files): string
    {
        $zip = '';
        $central = '';
        $offset = 0;
        foreach ($files as $name => $content) {
            $crc = crc32($content);
            $size = strlen($content);
            $nameLen = strlen($name);
            // Local file header.
            $zip .= pack(
                'VvvvvvVVVvv',
                0x04034b50,
                20,           // version needed
                0,            // flags
                0,            // method = store
                0,            // mod time
                0,            // mod date
                $crc,
                $size,        // compressed size
                $size,        // uncompressed size
                $nameLen,
                0             // extra len
            ) . $name . $content;
            // Central directory entry.
            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,           // version made by
                20,           // version needed
                0,            // flags
                0,            // method = store
                0,            // mod time
                0,            // mod date
                $crc,
                $size,
                $size,
                $nameLen,
                0,            // extra len
                0,            // comment len
                0,            // disk number
                0,            // internal attrs
                0,            // external attrs
                $offset       // local header offset
            ) . $name;
            $offset += 30 + $nameLen + $size;
        }
        $cdOffset = strlen($zip);
        $cdSize = strlen($central);
        // End of central directory record.
        $eocd = pack(
            'VvvvvVVv',
            0x06054b50,
            0,            // disk number
            0,            // disk with central dir
            count($files),
            count($files),
            $cdSize,
            $cdOffset,
            0             // comment length
        );
        return $zip . $central . $eocd;
    }
}
