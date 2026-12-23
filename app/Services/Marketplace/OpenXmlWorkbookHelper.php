<?php

declare(strict_types=1);

namespace App\Services\Marketplace;

use DOMDocument;
use DOMElement;
use RuntimeException;
use ZipArchive;

/**
 * Shared pure-PHP OpenXML (.xlsx / .xlsm) reader and writer built on ZipArchive + DOMDocument.
 * Works identically on Shared Hostinger (no exec/python3/LibreOffice) and AWS Lightsail.
 */
class OpenXmlWorkbookHelper
{
    public const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    public const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    public const NS_XML = 'http://www.w3.org/XML/1998/namespace';

    public function colIndexToLetters(int $idx): string
    {
        $letters = '';
        $n = $idx;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $n = intdiv($n - 1, 26);
            $letters = chr(65 + $rem) . $letters;
        }

        return $letters;
    }

    public function colLettersToIndex(string $ref): int
    {
        if (!preg_match('/^([A-Z]+)/', strtoupper($ref), $m)) {
            return 0;
        }
        $idx = 0;
        foreach (str_split($m[1]) as $ch) {
            $idx = $idx * 26 + (ord($ch) - ord('A') + 1);
        }

        return $idx;
    }

    public function xmlSafeStr(mixed $val): string
    {
        $s = str_replace(['×', '–', '—'], ['x', '-', '-'], (string) ($val ?? ''));
        $s = (string) preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/u', ' ', $s);
        $s = (string) preg_replace('/[^\x20-\x7E\x{00A0}-\x{024F}\x{20B9}]+/u', ' ', $s);

        return trim((string) preg_replace('/\s{2,}/', ' ', $s));
    }

    /**
     * Open an .xlsx or .xlsm archive and load workbook sheet mappings and sharedStrings.
     *
     * @return array{
     *   path: string,
     *   sheets: array<int, array{name: string, target: string}>,
     *   sharedStrings: array<int, string>,
     *   stringToIdx: array<string, int>,
     *   ssDom: DOMDocument,
     *   ssRoot: DOMElement,
     *   entries: array<string, string>
     * }
     */
    public function open(string $path): array
    {
        if (!file_exists($path)) {
            throw new RuntimeException("Spreadsheet file does not exist: {$path}");
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Failed to open OpenXML archive: {$path}");
        }

        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name !== false) {
                $content = $zip->getFromIndex($i);
                if ($content !== false) {
                    $entries[$name] = $content;
                }
            }
        }
        $zip->close();

        if (!isset($entries['xl/workbook.xml'], $entries['xl/_rels/workbook.xml.rels'])) {
            throw new RuntimeException('Invalid OpenXML workbook: missing workbook.xml or relationships.');
        }

        $wbDom = $this->loadDom($entries['xl/workbook.xml']);
        $relsDom = $this->loadDom($entries['xl/_rels/workbook.xml.rels']);

        $relMap = [];
        foreach ($relsDom->documentElement?->childNodes ?? [] as $relNode) {
            if ($relNode instanceof DOMElement) {
                $rid = $relNode->getAttribute('Id');
                $target = ltrim($relNode->getAttribute('Target'), '/');
                if ($target !== '' && !str_starts_with($target, 'xl/')) {
                    $target = 'xl/' . $target;
                }
                if ($rid !== '') {
                    $relMap[$rid] = $target;
                }
            }
        }

        $sheets = [];
        foreach ($wbDom->getElementsByTagNameNS(self::NS_MAIN, 'sheet') as $shEl) {
            if (!$shEl instanceof DOMElement) {
                continue;
            }
            $name = $shEl->getAttribute('name');
            $rid = $shEl->getAttributeNS(self::NS_REL, 'id');
            if ($rid === '') {
                $rid = $shEl->getAttribute('r:id');
            }
            $target = $relMap[$rid] ?? '';
            if ($target !== '' && isset($entries[$target])) {
                $sheets[] = ['name' => $name, 'target' => $target];
            }
        }

        $sharedStrings = [];
        $stringToIdx = [];
        if (isset($entries['xl/sharedStrings.xml'])) {
            $ssDom = $this->loadDom($entries['xl/sharedStrings.xml']);
            $ssRoot = $ssDom->documentElement;
            if (!$ssRoot instanceof DOMElement) {
                throw new RuntimeException('Invalid xl/sharedStrings.xml structure.');
            }
            foreach ($ssRoot->getElementsByTagNameNS(self::NS_MAIN, 'si') as $siEl) {
                $txt = '';
                foreach ($siEl->getElementsByTagNameNS(self::NS_MAIN, 't') as $tEl) {
                    $txt .= $tEl->textContent;
                }
                $idx = count($sharedStrings);
                $sharedStrings[] = $txt;
                if (!array_key_exists($txt, $stringToIdx)) {
                    $stringToIdx[$txt] = $idx;
                }
            }
        } else {
            $ssDom = new DOMDocument('1.0', 'UTF-8');
            $ssRoot = $ssDom->createElementNS(self::NS_MAIN, 'sst');
            $ssRoot->setAttribute('count', '0');
            $ssRoot->setAttribute('uniqueCount', '0');
            $ssDom->appendChild($ssRoot);
        }

        return [
            'path' => $path,
            'sheets' => $sheets,
            'sharedStrings' => $sharedStrings,
            'stringToIdx' => $stringToIdx,
            'ssDom' => $ssDom,
            'ssRoot' => $ssRoot,
            'entries' => $entries,
        ];
    }

    /**
     * @param  array<string, mixed>  $wb
     */
    public function findSheetTarget(array $wb, callable $matcher): ?array
    {
        foreach ($wb['sheets'] as $sheet) {
            if ($matcher($sheet['name'], $sheet['target'])) {
                return $sheet;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $wb
     */
    public function getSharedStringIndex(array &$wb, string $txt): int
    {
        if (array_key_exists($txt, $wb['stringToIdx'])) {
            return $wb['stringToIdx'][$txt];
        }

        $idx = count($wb['sharedStrings']);
        $wb['sharedStrings'][] = $txt;
        $wb['stringToIdx'][$txt] = $idx;

        /** @var DOMDocument $ssDom */
        $ssDom = $wb['ssDom'];
        /** @var DOMElement $ssRoot */
        $ssRoot = $wb['ssRoot'];

        $si = $ssDom->createElementNS(self::NS_MAIN, 'si');
        $tEl = $ssDom->createElementNS(self::NS_MAIN, 't');
        if ($txt !== trim($txt) || str_contains($txt, "\n") || str_contains($txt, "\r")) {
            $tEl->setAttributeNS(self::NS_XML, 'xml:space', 'preserve');
        }
        $tEl->appendChild($ssDom->createTextNode($txt));
        $si->appendChild($tEl);
        $ssRoot->appendChild($si);

        return $idx;
    }

    /**
     * Read cell values keyed as [rowNum1Based => [colIdx1Based => scalarValue]].
     *
     * @param  array<string, mixed>  $wb
     * @return array<int, array<int, mixed>>
     */
    public function readWorksheetRows(array $wb, string $sheetTarget, ?int $maxRow = null, ?int $maxCol = null): array
    {
        $xml = $wb['entries'][$sheetTarget] ?? null;
        if ($xml === null) {
            return [];
        }

        $dom = $this->loadDom($xml);
        $rowsOut = [];
        $sharedStrings = $wb['sharedStrings'];

        foreach ($dom->getElementsByTagNameNS(self::NS_MAIN, 'row') as $rowEl) {
            if (!$rowEl instanceof DOMElement) {
                continue;
            }
            $rowNum = (int) ($rowEl->getAttribute('r') ?: 0);
            if ($rowNum <= 0) {
                $rowNum = count($rowsOut) + 1;
            }
            if ($maxRow !== null && $rowNum > $maxRow) {
                continue;
            }

            $rowDict = [];
            $nextCol = 1;
            foreach ($rowEl->childNodes as $childNode) {
                if (!$childNode instanceof DOMElement || $childNode->localName !== 'c') {
                    continue;
                }
                $cIdx = $this->colLettersToIndex($childNode->getAttribute('r'));
                if ($cIdx <= 0) {
                    $cIdx = $nextCol;
                }
                $nextCol = $cIdx + 1;
                if ($maxCol !== null && $cIdx > $maxCol) {
                    continue;
                }

                $ctype = $childNode->getAttribute('t');
                $val = null;

                if ($ctype === 'inlineStr') {
                    $parts = '';
                    foreach ($childNode->getElementsByTagNameNS(self::NS_MAIN, 't') as $tEl) {
                        $parts .= $tEl->textContent;
                    }
                    $val = $parts;
                } else {
                    $vText = null;
                    foreach ($childNode->childNodes as $cSub) {
                        if ($cSub instanceof DOMElement && $cSub->localName === 'v') {
                            $vText = $cSub->textContent;
                            break;
                        }
                    }
                    if ($vText !== null && $vText !== '') {
                        if ($ctype === 's') {
                            $sIdx = (int) $vText;
                            $val = $sharedStrings[$sIdx] ?? $vText;
                        } elseif ($ctype === 'str' || $ctype === 'b' || $ctype === 'e') {
                            $val = $vText;
                        } elseif (is_numeric($vText)) {
                            $f = (float) $vText;
                            $val = (fmod($f, 1.0) === 0.0 && $f >= -PHP_INT_MAX && $f <= PHP_INT_MAX)
                                ? (int) $f
                                : $f;
                        } else {
                            $val = $vText;
                        }
                    }
                }

                if ($val !== null) {
                    $rowDict[$cIdx] = $val;
                }
            }

            $rowsOut[$rowNum] = $rowDict;
        }

        return $rowsOut;
    }

    /**
     * Load a worksheet XML string into DOMDocument for in-place modification.
     *
     * @param  array<string, mixed>  $wb
     */
    public function loadWorksheetDom(array $wb, string $sheetTarget): DOMDocument
    {
        $xml = $wb['entries'][$sheetTarget] ?? null;
        if ($xml === null) {
            throw new RuntimeException("Worksheet entry missing: {$sheetTarget}");
        }

        return $this->loadDom($xml);
    }

    /**
     * Write rows cleanly into a worksheet DOMDocument.
     *
     * @param  array<int, array<int, array{0: mixed, 1: bool}>>  $rowsData  List of row maps: [colIdx1Based => [value, isNumber]]
     * @param  array<string, mixed>  $wb
     */
    public function writeWorksheetRows(
        DOMDocument $dom,
        array $rowsData,
        array &$wb,
        int $startRow,
        bool $preserveTemplateStyles = false,
        int $clearTrailingRows = 0,
        ?int $minDimensionCol = null
    ): void {
        $root = $dom->documentElement;
        if (!$root instanceof DOMElement) {
            throw new RuntimeException('Invalid worksheet root element.');
        }

        $sheetData = null;
        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'sheetData') {
                $sheetData = $child;
                break;
            }
        }
        if (!$sheetData instanceof DOMElement) {
            throw new RuntimeException('sheetData missing in worksheet.');
        }

        $existingRows = [];
        foreach (iterator_to_array($sheetData->childNodes) as $node) {
            if (!$node instanceof DOMElement || $node->localName !== 'row') {
                continue;
            }
            $rNum = (int) ($node->getAttribute('r') ?: 0);
            if ($preserveTemplateStyles) {
                if ($rNum > 0) {
                    $existingRows[$rNum] = $node;
                }
            } elseif ($rNum >= $startRow) {
                $sheetData->removeChild($node);
            }
        }

        // Capture column style templates from the first existing data row when preserving styles
        $colStyleDefaults = [];
        if ($preserveTemplateStyles && isset($existingRows[$startRow])) {
            foreach ($existingRows[$startRow]->childNodes as $cNode) {
                if ($cNode instanceof DOMElement && $cNode->localName === 'c') {
                    $cIdx = $this->colLettersToIndex($cNode->getAttribute('r'));
                    $sAttr = $cNode->getAttribute('s');
                    if ($cIdx > 0 && $sAttr !== '') {
                        $colStyleDefaults[$cIdx] = $sAttr;
                    }
                }
            }
        }

        $maxColSeen = $minDimensionCol ?? 1;
        $currentRowNum = $startRow;

        foreach ($rowsData as $cellMap) {
            if (!empty($cellMap)) {
                $maxColSeen = max($maxColSeen, max(array_keys($cellMap)));
            }

            if ($preserveTemplateStyles && isset($existingRows[$currentRowNum])) {
                $rowEl = $existingRows[$currentRowNum];
                $this->applyCellsToRowElement($dom, $rowEl, $currentRowNum, $cellMap, $wb, $colStyleDefaults, true);
            } else {
                $rowEl = $dom->createElementNS(self::NS_MAIN, 'row');
                $rowEl->setAttribute('r', (string) $currentRowNum);
                $this->applyCellsToRowElement($dom, $rowEl, $currentRowNum, $cellMap, $wb, $colStyleDefaults, false);
                $sheetData->appendChild($rowEl);
            }

            $currentRowNum++;
        }

        if ($preserveTemplateStyles && $clearTrailingRows > 0) {
            for ($r = $currentRowNum; $r < $currentRowNum + $clearTrailingRows; $r++) {
                if (!isset($existingRows[$r])) {
                    continue;
                }
                foreach ($existingRows[$r]->childNodes as $cNode) {
                    if ($cNode instanceof DOMElement && $cNode->localName === 'c') {
                        $this->clearCellValue($cNode);
                    }
                }
            }
        }

        $lastRow = max($startRow - 1, $currentRowNum - 1);
        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'dimension') {
                if (!$preserveTemplateStyles) {
                    $child->setAttribute('ref', 'A1:' . $this->colIndexToLetters($maxColSeen) . $lastRow);
                }
                break;
            }
        }
    }

    /**
     * Save modified sharedStrings + worksheet XMLs back into the archive atomically.
     *
     * @param  array<string, mixed>  $wb
     * @param  array<string, DOMDocument>  $modifiedWorksheets  [targetPath => DOMDocument]
     */
    public function save(string $path, array &$wb, array $modifiedWorksheets): void
    {
        $totalShared = count($wb['sharedStrings']);
        $wb['ssRoot']->setAttribute('count', (string) $totalShared);
        $wb['ssRoot']->setAttribute('uniqueCount', (string) $totalShared);

        $overrides = [
            'xl/sharedStrings.xml' => $wb['ssDom']->saveXML() ?: '',
        ];
        foreach ($modifiedWorksheets as $target => $dom) {
            $overrides[$target] = $dom->saveXML() ?: '';
        }

        $tmpPath = $path . '.tmp.' . bin2hex(random_bytes(4));
        $zip = new ZipArchive();
        if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Unable to create output OpenXML archive: {$tmpPath}");
        }

        foreach ($wb['entries'] as $name => $bytes) {
            $zip->addFromString($name, $overrides[$name] ?? $bytes);
        }
        foreach ($overrides as $name => $bytes) {
            if (!array_key_exists($name, $wb['entries'])) {
                $zip->addFromString($name, $bytes);
            }
        }
        $zip->close();

        if (!@rename($tmpPath, $path)) {
            @unlink($tmpPath);
            throw new RuntimeException("Failed to move populated spreadsheet into place: {$path}");
        }
    }

    /**
     * @param  array<int, array{0: mixed, 1: bool}>  $cellMap
     * @param  array<string, mixed>  $wb
     * @param  array<int, string>  $colStyleDefaults
     */
    private function applyCellsToRowElement(
        DOMDocument $dom,
        DOMElement $rowEl,
        int $rowNum,
        array $cellMap,
        array &$wb,
        array $colStyleDefaults,
        bool $preserveExisting
    ): void {
        $cellsByCol = [];
        if ($preserveExisting) {
            foreach (iterator_to_array($rowEl->childNodes) as $cNode) {
                if ($cNode instanceof DOMElement && $cNode->localName === 'c') {
                    $cIdx = $this->colLettersToIndex($cNode->getAttribute('r'));
                    if ($cIdx > 0) {
                        $cellsByCol[$cIdx] = $cNode;
                    }
                    $rowEl->removeChild($cNode);
                }
            }
        }

        foreach ($cellMap as $colIdx => [$val, $isNum]) {
            $cRef = $this->colIndexToLetters($colIdx) . $rowNum;
            $cEl = $cellsByCol[$colIdx] ?? $dom->createElementNS(self::NS_MAIN, 'c');
            $cEl->setAttribute('r', $cRef);

            if (!$cEl->hasAttribute('s') && isset($colStyleDefaults[$colIdx])) {
                $cEl->setAttribute('s', $colStyleDefaults[$colIdx]);
            }

            $this->clearCellValue($cEl);

            if ($val !== null && (string) $val !== '') {
                if ($isNum) {
                    $vEl = $dom->createElementNS(self::NS_MAIN, 'v');
                    $vEl->appendChild($dom->createTextNode($this->formatNumberString($val)));
                    $cEl->appendChild($vEl);
                } else {
                    $ssIdx = $this->getSharedStringIndex($wb, (string) $val);
                    $cEl->setAttribute('t', 's');
                    $vEl = $dom->createElementNS(self::NS_MAIN, 'v');
                    $vEl->appendChild($dom->createTextNode((string) $ssIdx));
                    $cEl->appendChild($vEl);
                }
            }

            $cellsByCol[$colIdx] = $cEl;
        }

        ksort($cellsByCol);
        foreach ($cellsByCol as $cEl) {
            $rowEl->appendChild($cEl);
        }
    }

    private function clearCellValue(DOMElement $cEl): void
    {
        $cEl->removeAttribute('t');
        foreach (iterator_to_array($cEl->childNodes) as $sub) {
            $cEl->removeChild($sub);
        }
    }

    private function formatNumberString(mixed $val): string
    {
        if (is_int($val)) {
            return (string) $val;
        }
        $f = (float) $val;
        if (fmod($f, 1.0) === 0.0 && $f >= -PHP_INT_MAX && $f <= PHP_INT_MAX) {
            return (string) (int) $f;
        }

        return (string) $f;
    }

    private function loadDom(string $xml): DOMDocument
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$ok) {
            throw new RuntimeException('Failed to parse OpenXML worksheet or metadata XML.');
        }

        return $dom;
    }
}
