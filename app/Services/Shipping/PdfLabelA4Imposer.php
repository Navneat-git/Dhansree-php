<?php

declare(strict_types=1);

namespace App\Services\Shipping;

/**
 * Places a single 4x6 (4R) courier label PDF cleanly into one quadrant of an A4
 * 4-up sticker sheet (2 columns x 2 rows) using a standard ISO-32000 PDF
 * incremental update, preserving all barcodes, fonts, and vector graphics.
 */
class PdfLabelA4Imposer
{
    public const SLOT_TOP_LEFT = 'top-left';
    public const SLOT_TOP_RIGHT = 'top-right';
    public const SLOT_BOTTOM_LEFT = 'bottom-left';
    public const SLOT_BOTTOM_RIGHT = 'bottom-right';
    public const SLOT_THERMAL_4R = '4r';

    public const A4_WIDTH_PT = 595.28;
    public const A4_HEIGHT_PT = 841.89;

    /**
     * Normalize requested print slot, defaulting to top-left (extreme left).
     */
    public static function normalizeSlot(?string $slot): string
    {
        $normalized = strtolower(trim((string) $slot));

        return match ($normalized) {
            'tl', 'top-left', 'left', '' => self::SLOT_TOP_LEFT,
            'tr', 'top-right', 'right' => self::SLOT_TOP_RIGHT,
            'bl', 'bottom-left' => self::SLOT_BOTTOM_LEFT,
            'br', 'bottom-right' => self::SLOT_BOTTOM_RIGHT,
            '4r', 'thermal', '4x6' => self::SLOT_THERMAL_4R,
            default => self::SLOT_TOP_LEFT,
        };
    }

    /**
     * Place a classic-xref PDF page into the requested A4 2x2 quadrant.
     * Returns raw bytes untouched when slot is '4r' or when PDF uses an XRef stream.
     */
    public static function placeOnA4Slot(string $pdf, string $slot = self::SLOT_TOP_LEFT): string
    {
        $slot = self::normalizeSlot($slot);
        if ($slot === self::SLOT_THERMAL_4R) {
            return $pdf;
        }

        if (!str_starts_with($pdf, '%PDF') || str_contains($pdf, '/Type /XRef') || str_contains($pdf, '/Type/XRef')) {
            return $pdf;
        }

        if (!preg_match('/startxref\s+(\d+)\s+%%EOF/s', $pdf, $sxMatch)) {
            return $pdf;
        }
        $prevXref = (int) $sxMatch[1];

        if (!preg_match_all('/trailer\s*<<(.*?)>>/s', $pdf, $trMatches)) {
            return $pdf;
        }
        $lastTrailer = (string) end($trMatches[1]);
        if (!preg_match('/\/Root\s+(\d+)\s+\d+\s+R/', $lastTrailer, $rootM)) {
            return $pdf;
        }
        if (!preg_match('/\/Size\s+(\d+)/', $lastTrailer, $sizeM)) {
            return $pdf;
        }
        $rootId = (int) $rootM[1];
        $oldSize = (int) $sizeM[1];

        $offsets = self::parseXrefOffsets($pdf, $prevXref);
        if (empty($offsets)) {
            return $pdf;
        }

        $pagesDictId = null;
        $pagesDictBody = null;
        $pageObjs = [];
        $srcW = null;
        $srcH = null;

        foreach ($offsets as $id => $pos) {
            $chunk = substr($pdf, $pos, 4096);
            if (!preg_match('/^\d+\s+0\s+obj\s*<<(.*?)>>\s*(stream|endobj)/s', $chunk, $om)) {
                continue;
            }
            if ($om[2] === 'stream') {
                continue;
            }
            $dict = $om[1];
            if (preg_match('/\/MediaBox\s*\[\s*([\d.\-]+)\s+([\d.\-]+)\s+([\d.\-]+)\s+([\d.\-]+)\s*\]/', $dict, $mbM)) {
                $srcW = (float) $mbM[3] - (float) $mbM[1];
                $srcH = (float) $mbM[4] - (float) $mbM[2];
            }
            if (preg_match('/\/Type\s*\/Pages\b/', $dict)) {
                $pagesDictId = $id;
                $pagesDictBody = $dict;
            } elseif (preg_match('/\/Type\s*\/Page\b(?!s)/', $dict)) {
                $pageObjs[$id] = $dict;
            }
        }

        if (empty($pageObjs)) {
            return $pdf;
        }

        $srcW = ($srcW !== null && $srcW > 0) ? $srcW : 288.0;
        $srcH = ($srcH !== null && $srcH > 0) ? $srcH : 432.0;

        $quadW = self::A4_WIDTH_PT / 2.0;
        $quadH = self::A4_HEIGHT_PT / 2.0;
        $padPt = 8.0;
        $scale = min(($quadW - 2 * $padPt) / $srcW, ($quadH - 2 * $padPt) / $srcH);
        $scaledW = $srcW * $scale;
        $scaledH = $srcH * $scale;

        $colX = in_array($slot, [self::SLOT_TOP_RIGHT, self::SLOT_BOTTOM_RIGHT], true) ? $quadW : 0.0;
        $rowY = in_array($slot, [self::SLOT_TOP_LEFT, self::SLOT_TOP_RIGHT], true) ? $quadH : 0.0;
        $tx = $colX + ($quadW - $scaledW) / 2.0;
        $ty = $rowY + ($quadH - $scaledH) / 2.0;

        $prefixStream = sprintf("q %.6F 0 0 %.6F %.4F %.4F cm\n", $scale, $scale, $tx, $ty);
        $suffixStream = "\nQ\n";

        $out = str_ends_with($pdf, "\n") ? $pdf : ($pdf . "\n");
        $nextId = $oldSize;
        $newOffsets = [];

        $prefixId = $nextId++;
        $newOffsets[$prefixId] = strlen($out);
        $out .= "{$prefixId} 0 obj\n<< /Length " . strlen($prefixStream) . " >>\nstream\n{$prefixStream}endstream\nendobj\n";

        $suffixId = $nextId++;
        $newOffsets[$suffixId] = strlen($out);
        $out .= "{$suffixId} 0 obj\n<< /Length " . strlen($suffixStream) . " >>\nstream\n{$suffixStream}endstream\nendobj\n";

        $mediaBox = sprintf('/MediaBox [ 0 0 %.2F %.2F ]', self::A4_WIDTH_PT, self::A4_HEIGHT_PT);

        if ($pagesDictId !== null && $pagesDictBody !== null) {
            $updatedPages = preg_replace('/\/MediaBox\s*\[[^\]]+\]/', $mediaBox, $pagesDictBody);
            if (!str_contains((string) $updatedPages, '/MediaBox')) {
                $updatedPages .= "\n  {$mediaBox}";
            }
            $newOffsets[$pagesDictId] = strlen($out);
            $out .= "{$pagesDictId} 0 obj\n<<{$updatedPages}>>\nendobj\n";
        }

        foreach ($pageObjs as $pid => $pBody) {
            if (preg_match('/\/Contents\s+(\d+)\s+\d+\s+R/', $pBody, $cM)) {
                $updatedPage = preg_replace('/\/Contents\s+\d+\s+\d+\s+R/', "/Contents [ {$prefixId} 0 R {$cM[1]} 0 R {$suffixId} 0 R ]", $pBody, 1);
            } elseif (preg_match('/\/Contents\s*\[(.*?)\]/s', $pBody, $cM)) {
                $updatedPage = preg_replace('/\/Contents\s*\[.*?\]/s', "/Contents [ {$prefixId} 0 R " . trim($cM[1]) . " {$suffixId} 0 R ]", $pBody, 1);
            } else {
                return $pdf;
            }

            $updatedPage = preg_replace('/\/MediaBox\s*\[[^\]]+\]/', $mediaBox, (string) $updatedPage);
            if (!str_contains((string) $updatedPage, '/MediaBox')) {
                $updatedPage .= "\n  {$mediaBox}";
            }
            $newOffsets[$pid] = strlen($out);
            $out .= "{$pid} 0 obj\n<<{$updatedPage}>>\nendobj\n";
        }

        ksort($newOffsets);
        $xrefPos = strlen($out);
        $out .= "xref\n";
        $ids = array_keys($newOffsets);
        $countIds = count($ids);
        $i = 0;

        while ($i < $countIds) {
            $start = $ids[$i];
            $j = $i;
            while ($j + 1 < $countIds && $ids[$j + 1] === $ids[$j] + 1) {
                $j++;
            }
            $subCount = $j - $i + 1;
            $out .= "{$start} {$subCount}\n";
            for ($k = $i; $k <= $j; $k++) {
                $out .= sprintf("%010d 00000 n \n", $newOffsets[$ids[$k]]);
            }
            $i = $j + 1;
        }

        $out .= "trailer\n<<\n  /Size {$nextId}\n  /Root {$rootId} 0 R\n  /Prev {$prevXref}\n>>\nstartxref\n{$xrefPos}\n%%EOF\n";

        return $out;
    }

    /**
     * @return array<int, int>
     */
    protected static function parseXrefOffsets(string $pdf, int $xrefOffset): array
    {
        $offsets = [];
        $visited = [];

        while ($xrefOffset > 0 && !isset($visited[$xrefOffset])) {
            $visited[$xrefOffset] = true;
            $slice = substr($pdf, $xrefOffset);
            if (!preg_match('/\bxref\s+(.*?)\s+trailer\b/s', $slice, $xrM)) {
                break;
            }

            $lines = preg_split('/\r\n|\n|\r/', trim($xrM[1])) ?: [];
            $curId = 0;
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (preg_match('/^(\d+)\s+(\d+)$/', $line, $hm)) {
                    $curId = (int) $hm[1];
                } elseif (preg_match('/^(\d{10})\s+\d{5}\s+([nf])/', $line, $em)) {
                    if ($em[2] === 'n' && !isset($offsets[$curId])) {
                        $offsets[$curId] = (int) $em[1];
                    }
                    $curId++;
                }
            }

            if (preg_match('/trailer\s*<<(.*?)>>/s', $slice, $trM) && preg_match('/\/Prev\s+(\d+)/', $trM[1], $prevM)) {
                $xrefOffset = (int) $prevM[1];
            } else {
                break;
            }
        }

        return $offsets;
    }
}
