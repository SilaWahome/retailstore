<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendancePdfBuilder
{
    private const PAGE_WIDTH = 841.89;
    private const PAGE_HEIGHT = 595.28;
    private const MARGIN_X = 32.0;
    private const CONTENT_WIDTH = 778.0;

    /**
     * Build an A4 Landscape PDF 1.4 attendance sheet from attendance rows.
     */
    public static function build(Collection $rows, array $meta = []): string
    {
        $businessName = trim((string) ($meta['business_name'] ?? 'Retail Store'));
        $location = trim((string) ($meta['location'] ?? ''));
        $phone = trim((string) ($meta['phone'] ?? ''));
        $officeHours = trim((string) ($meta['office_hours'] ?? '7:00 AM - 9:00 PM EAT'));
        $periodLabel = trim((string) ($meta['period_label'] ?? 'All Recorded Dates'));
        $generatedAt = trim((string) ($meta['generated_at'] ?? Carbon::now()->format('D, d M Y h:i A T')));
        $preparedBy = trim((string) ($meta['prepared_by'] ?? 'System'));

        $totalRecords = $rows->count();
        $presentCount = 0;
        $lateCount = 0;
        $awaitingCount = 0;
        $totalHours = 0.0;

        foreach ($rows as $att) {
            $status = strtolower((string) ($att->status ?? ''));
            if ($status === 'late') {
                $lateCount++;
            } elseif ($status === 'premise_verified') {
                $awaitingCount++;
            } else {
                $presentCount++;
            }
            if ($att->hours_worked !== null) {
                $totalHours += (float) $att->hours_worked;
            }
        }

        $columns = [
            ['label' => '#', 'width' => 30.0, 'align' => 'center'],
            ['label' => 'Date', 'width' => 66.0, 'align' => 'left'],
            ['label' => 'Person / Staff', 'width' => 134.0, 'align' => 'left'],
            ['label' => 'Branch', 'width' => 86.0, 'align' => 'left'],
            ['label' => 'Premise QR', 'width' => 66.0, 'align' => 'left'],
            ['label' => 'Clock In', 'width' => 84.0, 'align' => 'left'],
            ['label' => 'Shift Start', 'width' => 66.0, 'align' => 'left'],
            ['label' => 'Clock Out', 'width' => 98.0, 'align' => 'left'],
            ['label' => 'Hours', 'width' => 58.0, 'align' => 'right'],
            ['label' => 'Status', 'width' => 90.0, 'align' => 'center'],
        ];

        $pageStreams = [];
        $currentStream = '';
        $y = self::drawFirstPageHeader(
            $currentStream,
            $businessName,
            $location,
            $phone,
            $officeHours,
            $periodLabel,
            $generatedAt,
            $totalRecords,
            $presentCount,
            $lateCount,
            $awaitingCount,
            $totalHours
        );
        $y = self::drawTableHeader($currentStream, $y, $columns);

        $rowHeight = 20.0;
        $bottomLimit = 62.0;

        if ($rows->isEmpty()) {
            self::drawRect($currentStream, self::MARGIN_X, $y - 28.0, self::CONTENT_WIDTH, 28.0, [0.97, 0.98, 0.99], [0.80, 0.84, 0.89]);
            self::drawText($currentStream, 'F1', 9.0, self::MARGIN_X + 12.0, $y - 17.5, 'No attendance records found for the selected criteria.', [0.39, 0.45, 0.55]);
            $y -= 28.0;
        } else {
            foreach ($rows->values() as $idx => $att) {
                if ($y - $rowHeight < $bottomLimit) {
                    $pageStreams[] = $currentStream;
                    $currentStream = '';
                    $y = self::drawContinuationHeader($currentStream, $businessName, $periodLabel);
                    $y = self::drawTableHeader($currentStream, $y, $columns);
                }

                $rowBottom = $y - $rowHeight;
                $bgColor = ($idx % 2 === 1) ? [0.973, 0.980, 0.988] : [1.0, 1.0, 1.0];
                self::drawRect($currentStream, self::MARGIN_X, $rowBottom, self::CONTENT_WIDTH, $rowHeight, $bgColor, [0.83, 0.86, 0.90]);

                $person = $att->user?->name ?? $att->fingerprintTemplate?->person_name ?? ('Staff #' . ($att->user_id ?? 'N/A'));
                $branchName = $att->branch?->name ?? '-';
                $premiseQr = $att->premise_verified_at ? $att->premise_verified_at->format('H:i:s') : '-';
                $clockIn = $att->check_in ?: '-';
                if ($att->check_in && $att->clock_in_method) {
                    $clockIn .= ' (' . strtoupper(substr((string) $att->clock_in_method, 0, 2)) . ')';
                }
                $shiftStart = $att->shift_started_at ? $att->shift_started_at->format('H:i:s') : '-';

                $clockOut = $att->check_out ?: '-';
                if ($att->check_out && $att->clock_out_method === 'auto_close') {
                    $clockOut .= ' (AUTO)';
                } elseif ($att->check_out && $att->clock_out_method) {
                    $clockOut .= ' (' . strtoupper(substr((string) $att->clock_out_method, 0, 2)) . ')';
                }

                $hoursStr = $att->hours_worked !== null ? number_format((float) $att->hours_worked, 2) . 'h' : '-';
                if (!empty($att->computed_overtime_hours) && (float) $att->computed_overtime_hours > 0) {
                    $hoursStr .= ' (+' . number_format((float) $att->computed_overtime_hours, 1) . ' OT)';
                }
                $rawStatus = strtolower((string) ($att->status ?? 'present'));
                if ($rawStatus === 'premise_verified') {
                    $statusLabel = 'AWAITING FP';
                    $statusColor = [0.71, 0.33, 0.04];
                } elseif (!empty($att->is_public_holiday)) {
                    $statusLabel = 'HOLIDAY';
                    $statusColor = [0.43, 0.25, 0.78];
                } elseif ($rawStatus === 'late') {
                    $statusLabel = 'LATE';
                    $statusColor = [0.75, 0.12, 0.16];
                } else {
                    $statusLabel = strtoupper($rawStatus ?: 'PRESENT');
                    $statusColor = [0.02, 0.47, 0.34];
                }

                $cells = [
                    (string) ($idx + 1),
                    (string) ($att->date ?? '-'),
                    (string) $person,
                    (string) $branchName,
                    (string) $premiseQr,
                    (string) $clockIn,
                    (string) $shiftStart,
                    (string) $clockOut,
                    (string) $hoursStr,
                    (string) $statusLabel,
                ];

                $x = self::MARGIN_X;
                $textY = $rowBottom + 6.5;
                foreach ($columns as $cIdx => $col) {
                    if ($cIdx > 0) {
                        self::drawLine($currentStream, $x, $rowBottom, $x, $y, [0.88, 0.90, 0.93], 0.5);
                    }

                    $isBoldCol = in_array($cIdx, [2, 8, 9], true);
                    $font = $isBoldCol ? 'F2' : 'F1';
                    $fontSize = ($cIdx === 9) ? 7.6 : 8.2;
                    $color = ($cIdx === 9) ? $statusColor : [0.09, 0.13, 0.21];

                    $text = self::clipText($cells[$cIdx], $col['width'] - 8.0, $fontSize);
                    self::drawAlignedText($currentStream, $font, $fontSize, $x, $col['width'], $textY, $text, $col['align'], $color);
                    $x += $col['width'];
                }

                $y -= $rowHeight;
            }
        }

        // Sign-off footer box after the final table row
        if ($y - 54.0 < 38.0) {
            $pageStreams[] = $currentStream;
            $currentStream = '';
            $y = self::drawContinuationHeader($currentStream, $businessName, $periodLabel);
        }

        self::drawSignOffBlock($currentStream, $y - 14.0, $preparedBy, $generatedAt);
        $pageStreams[] = $currentStream;

        return self::compilePdfDocument($pageStreams, $generatedAt, $officeHours);
    }

    private static function drawFirstPageHeader(
        string &$stream,
        string $businessName,
        string $location,
        string $phone,
        string $officeHours,
        string $periodLabel,
        string $generatedAt,
        int $totalRecords,
        int $presentCount,
        int $lateCount,
        int $awaitingCount,
        float $totalHours
    ): float {
        $topY = self::PAGE_HEIGHT - 28.0;
        $bannerHeight = 68.0;
        $bannerBottom = $topY - $bannerHeight;

        self::drawRect($stream, self::MARGIN_X, $bannerBottom, self::CONTENT_WIDTH, $bannerHeight, [0.06, 0.09, 0.16], null);

        self::drawText($stream, 'F2', 15.0, self::MARGIN_X + 14.0, $topY - 23.0, self::clipText(strtoupper($businessName), 440.0, 15.0), [1.0, 1.0, 1.0]);
        self::drawText($stream, 'F2', 10.0, self::MARGIN_X + 14.0, $topY - 40.0, 'OFFICIAL STAFF ATTENDANCE SHEET', [0.20, 0.83, 0.60]);

        $contactParts = array_filter([$location, $phone ? ('Tel: ' . $phone) : '']);
        $contactLine = $contactParts ? implode('  |  ', $contactParts) : 'Staff Clock-In & Premise Geofence Log';
        self::drawText($stream, 'F1', 8.2, self::MARGIN_X + 14.0, $topY - 56.0, self::clipText($contactLine, 450.0, 8.2), [0.80, 0.84, 0.90]);

        $rightBoxX = self::MARGIN_X + 490.0;
        $rightBoxW = self::CONTENT_WIDTH - 498.0;
        self::drawAlignedText($stream, 'F2', 8.5, $rightBoxX, $rightBoxW, $topY - 22.0, 'Period: ' . self::clipText($periodLabel, 210.0, 8.5), 'right', [1.0, 1.0, 1.0]);
        self::drawAlignedText($stream, 'F1', 8.0, $rightBoxX, $rightBoxW, $topY - 38.0, 'Office Hours: ' . $officeHours, 'right', [0.80, 0.84, 0.90]);
        self::drawAlignedText($stream, 'F1', 8.0, $rightBoxX, $rightBoxW, $topY - 54.0, 'Generated: ' . $generatedAt, 'right', [0.80, 0.84, 0.90]);

        // KPI Summary Strip
        $kpiTop = $bannerBottom - 10.0;
        $kpiHeight = 40.0;
        $kpiBottom = $kpiTop - $kpiHeight;
        $gap = 8.0;
        $cardW = (self::CONTENT_WIDTH - (4 * $gap)) / 5.0;

        $cards = [
            ['label' => 'TOTAL LOGS', 'value' => (string) $totalRecords, 'color' => [0.06, 0.09, 0.16]],
            ['label' => 'ON TIME / PRESENT', 'value' => (string) $presentCount, 'color' => [0.02, 0.47, 0.34]],
            ['label' => 'LATE CHECK-INS', 'value' => (string) $lateCount, 'color' => [0.75, 0.12, 0.16]],
            ['label' => 'AWAITING FINGERPRINT', 'value' => (string) $awaitingCount, 'color' => [0.71, 0.33, 0.04]],
            ['label' => 'TOTAL HOURS LOGGED', 'value' => number_format($totalHours, 2) . ' hrs', 'color' => [0.15, 0.39, 0.92]],
        ];

        $cx = self::MARGIN_X;
        foreach ($cards as $card) {
            self::drawRect($stream, $cx, $kpiBottom, $cardW, $kpiHeight, [0.973, 0.980, 0.988], [0.80, 0.84, 0.89]);
            self::drawText($stream, 'F2', 7.0, $cx + 10.0, $kpiTop - 13.0, $card['label'], [0.39, 0.45, 0.55]);
            self::drawText($stream, 'F2', 12.0, $cx + 10.0, $kpiBottom + 9.0, $card['value'], $card['color']);
            $cx += $cardW + $gap;
        }

        return $kpiBottom - 12.0;
    }

    private static function drawContinuationHeader(string &$stream, string $businessName, string $periodLabel): float
    {
        $topY = self::PAGE_HEIGHT - 28.0;
        $height = 28.0;
        $bottom = $topY - $height;

        self::drawRect($stream, self::MARGIN_X, $bottom, self::CONTENT_WIDTH, $height, [0.945, 0.960, 0.976], [0.80, 0.84, 0.89]);
        self::drawText($stream, 'F2', 10.0, self::MARGIN_X + 10.0, $bottom + 10.0, self::clipText(strtoupper($businessName) . ' - ATTENDANCE SHEET (CONTINUED)', 500.0, 10.0), [0.06, 0.09, 0.16]);
        self::drawAlignedText($stream, 'F1', 8.2, self::MARGIN_X + 510.0, self::CONTENT_WIDTH - 520.0, $bottom + 10.0, 'Period: ' . self::clipText($periodLabel, 200.0, 8.2), 'right', [0.28, 0.33, 0.41]);

        return $bottom - 8.0;
    }

    private static function drawTableHeader(string &$stream, float $topY, array $columns): float
    {
        $headerH = 22.0;
        $bottom = $topY - $headerH;
        self::drawRect($stream, self::MARGIN_X, $bottom, self::CONTENT_WIDTH, $headerH, [0.118, 0.161, 0.231], [0.118, 0.161, 0.231]);

        $x = self::MARGIN_X;
        $textY = $bottom + 7.5;
        foreach ($columns as $idx => $col) {
            if ($idx > 0) {
                self::drawLine($stream, $x, $bottom, $x, $topY, [0.24, 0.29, 0.37], 0.5);
            }
            self::drawAlignedText($stream, 'F2', 8.0, $x, $col['width'], $textY, $col['label'], $col['align'], [1.0, 1.0, 1.0]);
            $x += $col['width'];
        }

        return $bottom;
    }

    private static function drawSignOffBlock(string &$stream, float $topY, string $preparedBy, string $generatedAt): void
    {
        $boxH = 40.0;
        $bottom = $topY - $boxH;
        self::drawRect($stream, self::MARGIN_X, $bottom, self::CONTENT_WIDTH, $boxH, [0.985, 0.988, 0.994], [0.80, 0.84, 0.89]);

        self::drawText($stream, 'F2', 8.2, self::MARGIN_X + 12.0, $topY - 15.0, 'Prepared By: ' . self::clipText($preparedBy, 190.0, 8.2), [0.09, 0.13, 0.21]);
        self::drawText($stream, 'F1', 8.0, self::MARGIN_X + 12.0, $topY - 30.0, 'Signature: ____________________________', [0.39, 0.45, 0.55]);

        self::drawText($stream, 'F2', 8.2, self::MARGIN_X + 290.0, $topY - 15.0, 'Verified / Approved By: ________________________', [0.09, 0.13, 0.21]);
        self::drawText($stream, 'F1', 8.0, self::MARGIN_X + 290.0, $topY - 30.0, 'Signature & Stamp: ____________________________', [0.39, 0.45, 0.55]);

        self::drawText($stream, 'F2', 8.2, self::MARGIN_X + 585.0, $topY - 15.0, 'Date: ______________________', [0.09, 0.13, 0.21]);
        self::drawText($stream, 'F1', 7.5, self::MARGIN_X + 585.0, $topY - 30.0, self::clipText('Printed ' . $generatedAt, 180.0, 7.5), [0.39, 0.45, 0.55]);
    }

    /**
     * Compile individual page streams into a valid PDF 1.4 binary document.
     *
     * @param  list<string>  $pageStreams
     */
    private static function compilePdfDocument(array $pageStreams, string $generatedAt, string $officeHours): string
    {
        $totalPages = count($pageStreams);
        $objects = [];

        // 1: Catalog, 2: Pages, 3: Helvetica (/F1), 4: Helvetica-Bold (/F2)
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $pageObjectIds = [];
        $nextId = 5;

        foreach ($pageStreams as $idx => $stream) {
            $pageNumber = $idx + 1;
            self::drawLine($stream, self::MARGIN_X, 28.0, self::MARGIN_X + self::CONTENT_WIDTH, 28.0, [0.80, 0.84, 0.89], 0.6);
            self::drawText($stream, 'F1', 7.5, self::MARGIN_X, 16.0, "Official Attendance Sheet | Office Hours: {$officeHours} | Generated: {$generatedAt}", [0.39, 0.45, 0.55]);
            self::drawAlignedText($stream, 'F2', 7.8, self::MARGIN_X + 640.0, self::CONTENT_WIDTH - 640.0, 16.0, "Page {$pageNumber} of {$totalPages}", 'right', [0.20, 0.25, 0.33]);

            $contentObjId = $nextId++;
            $pageObjId = $nextId++;
            $pageObjectIds[] = $pageObjId;

            $objects[$contentObjId] = "<< /Length " . strlen($stream) . " >>\nstream\n{$stream}endstream";
            $objects[$pageObjId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                self::PAGE_WIDTH,
                self::PAGE_HEIGHT,
                $contentObjId
            );
        }

        $kidsRefs = implode(' ', array_map(fn ($id) => "{$id} 0 R", $pageObjectIds));
        $objects[2] = "<< /Type /Pages /Kids [ {$kidsRefs} ] /Count {$totalPages} >>";

        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";

        for ($i = 1; $i <= $maxId; $i++) {
            $offset = $offsets[$i] ?? 0;
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    private static function drawRect(string &$stream, float $x, float $y, float $w, float $h, ?array $fillRgb, ?array $strokeRgb): void
    {
        $parts = [];
        if ($fillRgb !== null) {
            $parts[] = sprintf('%.3F %.3F %.3F rg', $fillRgb[0], $fillRgb[1], $fillRgb[2]);
        }
        if ($strokeRgb !== null) {
            $parts[] = sprintf('0.5 w %.3F %.3F %.3F RG', $strokeRgb[0], $strokeRgb[1], $strokeRgb[2]);
        }
        $op = ($fillRgb !== null && $strokeRgb !== null) ? 'B' : ($fillRgb !== null ? 'f' : 'S');
        $parts[] = sprintf('%.2F %.2F %.2F %.2F re %s', $x, $y, $w, $h, $op);
        $stream .= implode(' ', $parts) . "\n";
    }

    private static function drawLine(string &$stream, float $x1, float $y1, float $x2, float $y2, array $rgb, float $width = 0.5): void
    {
        $stream .= sprintf(
            "%.2F w %.3F %.3F %.3F RG %.2F %.2F m %.2F %.2F l S\n",
            $width,
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x1,
            $y1,
            $x2,
            $y2
        );
    }

    private static function drawAlignedText(
        string &$stream,
        string $font,
        float $fontSize,
        float $boxX,
        float $boxW,
        float $y,
        string $text,
        string $align,
        array $rgb
    ): void {
        $textWidth = self::estimateTextWidth($text, $fontSize);
        if ($align === 'right') {
            $x = max($boxX + 3.0, $boxX + $boxW - 4.0 - $textWidth);
        } elseif ($align === 'center') {
            $x = max($boxX + 3.0, $boxX + (($boxW - $textWidth) / 2.0));
        } else {
            $x = $boxX + 4.0;
        }

        self::drawText($stream, $font, $fontSize, $x, $y, $text, $rgb);
    }

    private static function drawText(string &$stream, string $font, float $fontSize, float $x, float $y, string $text, array $rgb): void
    {
        $escaped = self::escapePdfText($text);
        $stream .= sprintf(
            "BT /%s %.2F Tf %.3F %.3F %.3F rg 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n",
            $font,
            $fontSize,
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x,
            $y,
            $escaped
        );
    }

    private static function estimateTextWidth(string $text, float $fontSize): float
    {
        return strlen(self::toWinAnsi($text)) * ($fontSize * 0.52);
    }

    private static function clipText(string $text, float $maxWidth, float $fontSize): string
    {
        $clean = preg_replace('/\s+/', ' ', trim($text)) ?? '';
        if ($clean === '') {
            return '';
        }

        $maxChars = max(1, (int) floor($maxWidth / ($fontSize * 0.52)));
        $ansi = self::toWinAnsi($clean);
        if (strlen($ansi) <= $maxChars) {
            return $clean;
        }

        if ($maxChars <= 3) {
            return substr($ansi, 0, $maxChars);
        }

        return rtrim(substr($ansi, 0, $maxChars - 3)) . '...';
    }

    private static function toWinAnsi(string $text): string
    {
        if ($text === '') {
            return '';
        }

        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                return $converted;
            }
        }

        return preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
    }

    private static function escapePdfText(string $text): string
    {
        $ansi = self::toWinAnsi($text);

        return strtr($ansi, [
            '\\' => '\\\\',
            '(' => '\\(',
            ')' => '\\)',
            "\r" => ' ',
            "\n" => ' ',
        ]);
    }
}
