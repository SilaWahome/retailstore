<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

class ReportPdfBuilder
{
    private const PAGE_WIDTH = 841.89;
    private const PAGE_HEIGHT = 595.28;
    private const MARGIN_X = 32.0;
    private const CONTENT_WIDTH = 778.0;

    /**
     * Build a standalone A4 Landscape PDF 1.4 report document with logo, letterhead, period, and timestamp.
     *
     * @param array<int, array{label:string, width:float, align?:string}> $columns
     * @param array<int, array<int, string>> $rows
     * @param array<int, array{label:string, value:string}> $summaryCards
     * @param array<string, mixed> $meta
     */
    public static function build(string $reportTitle, array $columns, array $rows, array $meta = [], array $summaryCards = []): string
    {
        $businessName = trim((string) ($meta['business_name'] ?? 'Retail Store'));
        $location = trim((string) ($meta['location'] ?? ''));
        $phone = trim((string) ($meta['phone'] ?? ''));
        $periodLabel = trim((string) ($meta['period_label'] ?? 'All Dates'));
        $generatedAt = trim((string) ($meta['generated_at'] ?? Carbon::now()->format('Y-m-d H:i:s T')));
        $preparedBy = trim((string) ($meta['prepared_by'] ?? 'System'));
        $logoPath = $meta['logo_path'] ?? null;

        $logoImage = self::loadLogoAsJpeg($logoPath);

        $pageStreams = [];
        $currentStream = '';
        $y = self::drawHeader($currentStream, $businessName, $location, $phone, $reportTitle, $periodLabel, $generatedAt, $logoImage !== null);

        if (!empty($summaryCards)) {
            $y = self::drawSummaryCards($currentStream, $y, $summaryCards);
        }

        $y = self::drawTableHeader($currentStream, $y, $columns);
        $rowHeight = 19.0;
        $bottomLimit = 52.0;

        if (empty($rows)) {
            self::drawRect($currentStream, self::MARGIN_X, $y - 26.0, self::CONTENT_WIDTH, 26.0, [0.97, 0.98, 0.99], [0.82, 0.85, 0.90]);
            self::drawText($currentStream, 'F1', 9.0, self::MARGIN_X + 12.0, $y - 16.5, 'No records found for the selected period.', [0.39, 0.45, 0.55]);
        } else {
            foreach ($rows as $idx => $row) {
                if ($y - $rowHeight < $bottomLimit) {
                    $pageStreams[] = $currentStream;
                    $currentStream = '';
                    $y = self::drawContinuationHeader($currentStream, $businessName, $reportTitle, $periodLabel, $generatedAt);
                    $y = self::drawTableHeader($currentStream, $y, $columns);
                }

                $fill = ($idx % 2 === 1) ? [0.97, 0.98, 0.99] : [1.0, 1.0, 1.0];
                self::drawRect($currentStream, self::MARGIN_X, $y - $rowHeight, self::CONTENT_WIDTH, $rowHeight, $fill, [0.85, 0.88, 0.92]);

                $x = self::MARGIN_X;
                foreach ($columns as $cIdx => $col) {
                    $w = (float) $col['width'];
                    $align = $col['align'] ?? 'left';
                    $val = self::clipText((string) ($row[$cIdx] ?? ''), $w - 10.0, 8.2);
                    $textX = $x + 5.0;
                    if ($align === 'right') {
                        $textX = max($x + 4.0, $x + $w - 5.0 - self::estimateTextWidth($val, 8.2));
                    } elseif ($align === 'center') {
                        $textX = max($x + 4.0, $x + (($w - self::estimateTextWidth($val, 8.2)) / 2.0));
                    }
                    self::drawText($currentStream, 'F1', 8.2, $textX, $y - 13.0, $val, [0.10, 0.14, 0.22]);
                    $x += $w;
                }

                $y -= $rowHeight;
            }
        }

        $pageStreams[] = $currentStream;
        $totalPages = count($pageStreams);

        foreach ($pageStreams as $i => &$stream) {
            self::drawFooter($stream, $preparedBy, $generatedAt, $i + 1, $totalPages);
        }
        unset($stream);

        return self::compilePdf($pageStreams, $logoImage);
    }

    private static function drawHeader(
        string &$stream,
        string $businessName,
        string $location,
        string $phone,
        string $reportTitle,
        string $periodLabel,
        string $generatedAt,
        bool $hasLogo
    ): float {
        $topY = self::PAGE_HEIGHT - 28.0;
        $bannerH = 66.0;
        $bannerBottom = $topY - $bannerH;

        self::drawRect($stream, self::MARGIN_X, $bannerBottom, self::CONTENT_WIDTH, $bannerH, [0.06, 0.10, 0.18], [0.06, 0.10, 0.18]);

        $textX = self::MARGIN_X + 14.0;
        if ($hasLogo) {
            // Logo box 48x48 on the left of the letterhead
            $logoX = self::MARGIN_X + 12.0;
            $logoY = $bannerBottom + 9.0;
            self::drawRect($stream, $logoX, $logoY, 48.0, 48.0, [1.0, 1.0, 1.0], [1.0, 1.0, 1.0]);
            $stream .= sprintf("q 44 0 0 44 %.2f %.2f cm /ImLogo Do Q\n", $logoX + 2.0, $logoY + 2.0);
            $textX = $logoX + 60.0;
        }

        self::drawText($stream, 'F2', 14.5, $textX, $topY - 22.0, self::clipText($businessName, 360.0, 14.5), [1.0, 1.0, 1.0]);
        $contact = trim(implode('  |  ', array_filter([$location, $phone])));
        if ($contact !== '') {
            self::drawText($stream, 'F1', 8.5, $textX, $topY - 37.0, self::clipText($contact, 380.0, 8.5), [0.80, 0.85, 0.93]);
        }
        self::drawText($stream, 'F2', 10.0, $textX, $topY - 53.0, self::clipText($reportTitle, 380.0, 10.0), [0.45, 0.90, 0.72]);

        $rightX = self::MARGIN_X + self::CONTENT_WIDTH - 240.0;
        self::drawAlignedText($stream, 'F2', 8.5, $rightX, 226.0, $topY - 22.0, 'Period: ' . self::clipText($periodLabel, 210.0, 8.5), 'right', [1.0, 1.0, 1.0]);
        self::drawAlignedText($stream, 'F1', 8.0, $rightX, 226.0, $topY - 37.0, 'Generated: ' . self::clipText($generatedAt, 210.0, 8.0), 'right', [0.80, 0.85, 0.93]);

        return $bannerBottom - 12.0;
    }

    private static function drawContinuationHeader(
        string &$stream,
        string $businessName,
        string $reportTitle,
        string $periodLabel,
        string $generatedAt
    ): float {
        $topY = self::PAGE_HEIGHT - 28.0;
        $h = 30.0;
        self::drawRect($stream, self::MARGIN_X, $topY - $h, self::CONTENT_WIDTH, $h, [0.06, 0.10, 0.18], [0.06, 0.10, 0.18]);
        self::drawText($stream, 'F2', 10.0, self::MARGIN_X + 12.0, $topY - 19.0, self::clipText("{$businessName} - {$reportTitle} ({$periodLabel})", 520.0, 10.0), [1.0, 1.0, 1.0]);
        self::drawAlignedText($stream, 'F1', 8.0, self::MARGIN_X + self::CONTENT_WIDTH - 220.0, 208.0, $topY - 19.0, $generatedAt, 'right', [0.80, 0.85, 0.93]);

        return $topY - $h - 10.0;
    }

    private static function drawSummaryCards(string &$stream, float $topY, array $cards): float
    {
        $count = min(4, count($cards));
        $gap = 10.0;
        $cardW = (self::CONTENT_WIDTH - ($gap * ($count - 1))) / $count;
        $cardH = 38.0;
        $bottom = $topY - $cardH;

        for ($i = 0; $i < $count; $i++) {
            $cx = self::MARGIN_X + ($i * ($cardW + $gap));
            self::drawRect($stream, $cx, $bottom, $cardW, $cardH, [0.96, 0.97, 0.99], [0.82, 0.85, 0.90]);
            self::drawText($stream, 'F1', 7.5, $cx + 10.0, $topY - 13.0, self::clipText((string) $cards[$i]['label'], $cardW - 18.0, 7.5), [0.39, 0.45, 0.55]);
            self::drawText($stream, 'F2', 11.0, $cx + 10.0, $bottom + 9.0, self::clipText((string) $cards[$i]['value'], $cardW - 18.0, 11.0), [0.06, 0.10, 0.18]);
        }

        return $bottom - 10.0;
    }

    private static function drawTableHeader(string &$stream, float $topY, array $columns): float
    {
        $h = 22.0;
        $bottom = $topY - $h;
        self::drawRect($stream, self::MARGIN_X, $bottom, self::CONTENT_WIDTH, $h, [0.12, 0.17, 0.27], [0.12, 0.17, 0.27]);

        $x = self::MARGIN_X;
        foreach ($columns as $col) {
            $w = (float) $col['width'];
            $align = $col['align'] ?? 'left';
            $label = self::clipText((string) $col['label'], $w - 8.0, 8.2);
            $textX = $x + 5.0;
            if ($align === 'right') {
                $textX = max($x + 4.0, $x + $w - 5.0 - self::estimateTextWidth($label, 8.2));
            } elseif ($align === 'center') {
                $textX = max($x + 4.0, $x + (($w - self::estimateTextWidth($label, 8.2)) / 2.0));
            }
            self::drawText($stream, 'F2', 8.2, $textX, $topY - 14.5, $label, [1.0, 1.0, 1.0]);
            $x += $w;
        }

        return $bottom;
    }

    private static function drawFooter(string &$stream, string $preparedBy, string $generatedAt, int $page, int $total): void
    {
        $y = 26.0;
        self::drawText($stream, 'F1', 7.8, self::MARGIN_X, $y, 'Prepared by: ' . self::clipText($preparedBy, 240.0, 7.8) . '  |  Printed: ' . $generatedAt, [0.42, 0.48, 0.56]);
        self::drawAlignedText($stream, 'F2', 8.0, self::MARGIN_X + self::CONTENT_WIDTH - 120.0, 120.0, $y, "Page {$page} of {$total}", 'right', [0.25, 0.31, 0.40]);
    }

    /**
     * Load tenant logo from public storage and convert to baseline JPEG bytes for PDF embedding.
     *
     * @return array{data:string, width:int, height:int}|null
     */
    private static function loadLogoAsJpeg(?string $logoPath): ?array
    {
        if (!$logoPath || !Storage::disk('public')->exists($logoPath)) {
            return null;
        }

        $raw = Storage::disk('public')->get($logoPath);
        if (!$raw || !function_exists('imagecreatefromstring')) {
            return null;
        }

        $img = @imagecreatefromstring($raw);
        if (!$img) {
            return null;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $canvas = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $img, 0, 0, 0, 0, $w, $h);

        ob_start();
        imagejpeg($canvas, null, 88);
        $jpeg = ob_get_clean();

        imagedestroy($img);
        imagedestroy($canvas);

        if (!$jpeg) {
            return null;
        }

        return ['data' => $jpeg, 'width' => $w, 'height' => $h];
    }

    private static function compilePdf(array $pageStreams, ?array $logoImage): string
    {
        $objects = [];
        $addObj = function (string $body) use (&$objects): int {
            $objects[] = $body;
            return count($objects);
        };

        $catalogId = $addObj(''); // 1
        $pagesId = $addObj('');   // 2
        $fontRegularId = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>');
        $fontBoldId = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>');

        $xObjectRef = '';
        if ($logoImage !== null) {
            $imgLen = strlen($logoImage['data']);
            $imgId = $addObj(
                "<< /Type /XObject /Subtype /Image /Width {$logoImage['width']} /Height {$logoImage['height']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length {$imgLen} >>\nstream\n{$logoImage['data']}\nendstream"
            );
            $xObjectRef = " /XObject << /ImLogo {$imgId} 0 R >>";
        }

        $pageIds = [];
        foreach ($pageStreams as $stream) {
            $len = strlen($stream);
            $contentId = $addObj("<< /Length {$len} >>\nstream\n{$stream}endstream");
            $pageIds[] = $addObj(
                "<< /Type /Page /Parent {$pagesId} 0 R /MediaBox [0 0 " . self::PAGE_WIDTH . ' ' . self::PAGE_HEIGHT . "] /Resources << /Font << /F1 {$fontRegularId} 0 R /F2 {$fontBoldId} 0 R >>{$xObjectRef} >> /Contents {$contentId} 0 R >>"
            );
        }

        $kids = implode(' ', array_map(fn ($id) => "{$id} 0 R", $pageIds));
        $objects[$catalogId - 1] = "<< /Type /Catalog /Pages {$pagesId} 0 R >>";
        $objects[$pagesId - 1] = "<< /Type /Pages /Kids [ {$kids} ] /Count " . count($pageIds) . " >>";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $idx => $body) {
            $offsets[] = strlen($pdf);
            $num = $idx + 1;
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root {$catalogId} 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    private static function drawRect(string &$stream, float $x, float $y, float $w, float $h, array $fill, array $stroke): void
    {
        $stream .= sprintf(
            "%.3f %.3f %.3f rg %.3f %.3f %.3f RG 0.6 w %.2f %.2f %.2f %.2f re B\n",
            $fill[0], $fill[1], $fill[2],
            $stroke[0], $stroke[1], $stroke[2],
            $x, $y, $w, $h
        );
    }

    private static function drawText(string &$stream, string $font, float $size, float $x, float $y, string $text, array $rgb): void
    {
        $escaped = self::escapePdfText($text);
        $stream .= sprintf(
            "BT /%s %.2f Tf %.3f %.3f %.3f rg %.2f %.2f Td (%s) Tj ET\n",
            $font, $size, $rgb[0], $rgb[1], $rgb[2], $x, $y, $escaped
        );
    }

    private static function drawAlignedText(string &$stream, string $font, float $size, float $boxX, float $boxW, float $y, string $text, string $align, array $rgb): void
    {
        $tw = self::estimateTextWidth($text, $size);
        $x = $boxX;
        if ($align === 'right') {
            $x = max($boxX, $boxX + $boxW - $tw);
        } elseif ($align === 'center') {
            $x = max($boxX, $boxX + (($boxW - $tw) / 2.0));
        }
        self::drawText($stream, $font, $size, $x, $y, $text, $rgb);
    }

    private static function escapePdfText(string $text): string
    {
        $clean = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($clean === false) {
            $clean = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text;
        }
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
    }

    private static function estimateTextWidth(string $text, float $size): float
    {
        return strlen($text) * ($size * 0.50);
    }

    private static function clipText(string $text, float $maxWidth, float $size): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        if ($text === '' || self::estimateTextWidth($text, $size) <= $maxWidth) {
            return $text;
        }
        $maxChars = max(3, (int) floor($maxWidth / ($size * 0.50)) - 3);
        return substr($text, 0, $maxChars) . '...';
    }
}
