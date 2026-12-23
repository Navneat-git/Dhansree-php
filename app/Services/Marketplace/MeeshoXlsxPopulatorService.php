<?php

declare(strict_types=1);

namespace App\Services\Marketplace;

use RuntimeException;

/**
 * Pure-PHP Meesho .xlsx bulk catalog populator using OpenXmlWorkbookHelper (ZipArchive + DOMDocument).
 * Preserves Meesho dropdown data validations and template cell styling without LibreOffice or Python.
 * Works identically on Shared Hostinger (no exec/python3/LibreOffice) and AWS Lightsail.
 */
class MeeshoXlsxPopulatorService
{
    private const KURTI_SIZE_CHART = [
        'XXS' => ['bust' => '32', 'waist' => '26', 'shoulder' => '13.5', 'top_len' => '42', 'bottom_len' => '37', 'bottom_waist' => '26', 'dupatta_len' => '2.25'],
        'XS' => ['bust' => '34', 'waist' => '28', 'shoulder' => '14', 'top_len' => '43', 'bottom_len' => '38', 'bottom_waist' => '28', 'dupatta_len' => '2.25'],
        'S' => ['bust' => '36', 'waist' => '30', 'shoulder' => '14.5', 'top_len' => '44', 'bottom_len' => '38', 'bottom_waist' => '30', 'dupatta_len' => '2.25'],
        'M' => ['bust' => '38', 'waist' => '32', 'shoulder' => '15', 'top_len' => '44', 'bottom_len' => '39', 'bottom_waist' => '32', 'dupatta_len' => '2.25'],
        'L' => ['bust' => '40', 'waist' => '34', 'shoulder' => '15.5', 'top_len' => '45', 'bottom_len' => '39', 'bottom_waist' => '34', 'dupatta_len' => '2.25'],
        'XL' => ['bust' => '42', 'waist' => '36', 'shoulder' => '16', 'top_len' => '45', 'bottom_len' => '40', 'bottom_waist' => '36', 'dupatta_len' => '2.25'],
        'XXL' => ['bust' => '44', 'waist' => '38', 'shoulder' => '16.5', 'top_len' => '46', 'bottom_len' => '40', 'bottom_waist' => '38', 'dupatta_len' => '2.25'],
        'XXXL' => ['bust' => '46', 'waist' => '40', 'shoulder' => '17', 'top_len' => '46', 'bottom_len' => '40', 'bottom_waist' => '40', 'dupatta_len' => '2.25'],
        '3XL' => ['bust' => '46', 'waist' => '40', 'shoulder' => '17', 'top_len' => '46', 'bottom_len' => '40', 'bottom_waist' => '40', 'dupatta_len' => '2.25'],
        '4XL' => ['bust' => '48', 'waist' => '42', 'shoulder' => '17.5', 'top_len' => '46', 'bottom_len' => '41', 'bottom_waist' => '42', 'dupatta_len' => '2.25'],
        'FREE SIZE' => ['bust' => '40', 'waist' => '34', 'shoulder' => '15', 'top_len' => '44', 'bottom_len' => '39', 'bottom_waist' => '34', 'dupatta_len' => '2.25'],
    ];

    private const COLOR_SYNONYMS = [
        'rani' => 'Pink', 'rani pink' => 'Pink', 'baby pink' => 'Pink', 'rose' => 'Pink', 'magenta' => 'Pink',
        'crimson' => 'Red', 'wine' => 'Maroon', 'burgundy' => 'Maroon',
        'indigo' => 'Navy Blue', 'royal blue' => 'Blue', 'sky blue' => 'Aqua Blue', 'dark blue' => 'Navy Blue',
        'haldi' => 'Yellow', 'haldi yellow' => 'Yellow', 'lemon' => 'Lemon Yellow',
        'off white' => 'Cream', 'off-white' => 'Cream', 'ivory' => 'Cream',
        'lavender' => 'Lavendar', 'lilac' => 'Purple', 'violet' => 'Purple',
        'gray' => 'Grey', 'charcoal' => 'Grey', 'silver grey' => 'Grey',
        'sea green' => 'Mint Green', 'pista' => 'Mint Green', 'emerald' => 'Green', 'mehndi' => 'Olive',
    ];

    private const FABRIC_SYNONYMS = [
        'pure cotton' => 'Cotton', '100% cotton' => 'Cotton', '60x60 cotton' => 'Cotton', 'cotton 60x60' => 'Cotton',
        'jaipuri cotton' => 'Cotton', 'cambric cotton' => 'Cotton Cambric', 'malmal' => 'Mulmul',
        'muslin' => 'Kora Muslin', 'cotton mulmul' => 'Mulmul', 'rayon' => 'Viscose Rayon',
        'poly cotton' => 'Polycotton', 'poly-cotton' => 'Polycotton', 'glaze cotton' => 'Glace Cotton',
        'linen cotton' => 'Cotton Linen', 'silk cotton' => 'Cotton Silk', 'silk blend' => 'Art Silk',
    ];

    public function __construct(
        private readonly OpenXmlWorkbookHelper $xmlHelper = new OpenXmlWorkbookHelper(),
    ) {}

    /**
     * Populate a Meesho .xlsx template in-place from the controller's payload array.
     *
     * @param  array<string, mixed>  $payload
     * @return string Detected kind ('bedsheet' or 'kurti')
     */
    public function populate(string $excelPath, array $payload): string
    {
        if (!file_exists($excelPath)) {
            throw new RuntimeException("Excel file does not exist: {$excelPath}");
        }

        $productList = $payload['products'] ?? [];
        if (!is_array($productList) || count($productList) === 0) {
            throw new RuntimeException('No products in payload.');
        }

        $requestedKind = strtolower((string) ($payload['template_kind'] ?? 'kurti'));
        $seller = is_array($payload['seller'] ?? null) ? $payload['seller'] : [];

        $wb = $this->xmlHelper->open($excelPath);
        [$fillSheet, $detectedKind] = $this->findFillSheet($wb, $requestedKind);
        $validLists = $this->readValidationLists($wb);

        $headerRows = $this->xmlHelper->readWorksheetRows($wb, $fillSheet['target'], 3, 70);
        $row3 = $headerRows[3] ?? [];
        $colMap = [];
        foreach ($row3 as $colIdx => $val) {
            $title = $this->headerTitle($val);
            if ($title !== '') {
                $colMap[strtolower($title)] = (int) $colIdx;
            }
        }

        $mfrName = (string) ($seller['company_name'] ?? 'Dhansree') ?: 'Dhansree';
        $mfrAddr = (string) ($seller['address'] ?? 'C-197 Murlipura Scheme, Jaipur, Rajasthan') ?: 'C-197 Murlipura Scheme, Jaipur, Rajasthan';
        $mfrPin = (string) ($seller['pincode'] ?? '302039') ?: '302039';

        $styleRegistry = [];
        $groupRegistry = [];
        $rowsToWrite = [];

        foreach ($productList as $prodIdx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $prod = is_array($item['product'] ?? null) ? $item['product'] : [];
            $variants = is_array($item['variants'] ?? null) ? $item['variants'] : [];
            $globalImgs = is_array($item['images'] ?? null) ? $item['images'] : [];

            $rawAttrs = $item['attributes'] ?? [];
            if (is_object($rawAttrs)) {
                $rawAttrs = (array) $rawAttrs;
            }
            $attrs = [];
            if (is_array($rawAttrs)) {
                foreach ($rawAttrs as $k => $v) {
                    if ($v !== null && $v !== '' && $v !== []) {
                        $strVal = is_array($v) ? implode(' ', array_map(static fn ($x): string => is_scalar($x) ? (string) $x : '', $v)) : (string) $v;
                        if (trim($strVal) !== '') {
                            $attrs[strtolower((string) $k)] = $strVal;
                        }
                    }
                }
            }

            if (count($variants) === 0) {
                continue;
            }

            $productName = $this->sanitizeMeeshoText((string) ($prod['name'] ?? 'Dhansree Product'), true) ?: 'Dhansree Product';
            $brandText = (string) ($prod['brand'] ?? 'Dhansree') ?: 'Dhansree';
            $descText = $this->sanitizeMeeshoText((string) (($prod['description'] ?? '') ?: $productName), false) ?: $productName;
            $gstPct = (string) (int) (float) ($prod['gst_percent'] ?? 5);
            $prodBedsheetCanonical = null;

            foreach (array_values($variants) as $varIdx => $var) {
                if (!is_array($var)) {
                    continue;
                }

                $sp = (float) ($var['price'] ?? 999);
                $defaultDiscount = $detectedKind === 'bedsheet' ? 16.0 : 36.0;
                $discount = (float) ($var['return_discount'] ?? $defaultDiscount);
                $wrongReturnPrice = $sp > ($discount + 50)
                    ? max(1.0, round($sp - $discount, 0, PHP_ROUND_HALF_EVEN))
                    : max(1.0, round($sp * 0.95, 0, PHP_ROUND_HALF_EVEN));
                $mrp = max($sp + 1.0, (float) ($var['mrp'] ?? round($sp * 1.4, 0, PHP_ROUND_HALF_EVEN)));
                $weightGms = max(50, (int) round((float) ($var['weight_grams'] ?? 350)));
                $stock = max(1, (int) round((float) ($var['stock'] ?? 10)));
                $sku = (string) ($var['sku'] ?? ('DS-' . ($prod['id'] ?? 1) . '-' . $varIdx));
                $baseStyleCode = (string) ($var['style_code'] ?? ($prod['style_code'] ?? ('DS-' . ($prod['id'] ?? 1))));

                $varImgs = !empty($var['images']) && is_array($var['images']) ? $var['images'] : $globalImgs;
                $cleanImgs = [];
                foreach ($varImgs as $u) {
                    if ($u && !in_array($u, $cleanImgs, true)) {
                        $cleanImgs[] = $u;
                    }
                }

                $rowCells = [];
                $put = function (string $title, mixed $val, bool $asNumber = false) use (&$rowCells, $colMap): void {
                    $idx = $colMap[strtolower($title)] ?? null;
                    if ($idx === null) {
                        return;
                    }
                    if ($val === null || trim((string) $val) === '') {
                        $rowCells[$idx] = ['', false];
                        return;
                    }
                    $rowCells[$idx] = [$asNumber ? (float) $val : (string) $val, $asNumber];
                };

                $putValid = function (string $title, mixed $rawVal, ?array $synonyms = null, ?string $fallback = null) use (&$rowCells, $colMap, $validLists): string {
                    $idx = $colMap[strtolower($title)] ?? null;
                    if ($idx === null) {
                        return (string) ($rawVal ?? '');
                    }
                    $matched = $this->matchValid($validLists[$idx] ?? [], $rawVal, $synonyms, $fallback);
                    $rowCells[$idx] = [$matched, false];

                    return $matched;
                };

                $varIdxCol = $colMap['variation'] ?? null;
                if ($detectedKind === 'bedsheet') {
                    $rawBedsheetSize = (string) ($var['size'] ?? ($attrs['bedsheet size'] ?? $productName));
                    $variationVal = $this->resolveBedsheetVariation(
                        $validLists[$varIdxCol] ?? [],
                        $rawBedsheetSize,
                        $productName
                    );

                    $mainColorRaw = (string) ($var['color'] ?? ($attrs['color'] ?? ($prod['color'] ?? 'Multicolor')));
                    $colorIdx = $colMap['color'] ?? null;
                    $mainColorVal = $colorIdx !== null
                        ? $this->matchValid($validLists[$colorIdx] ?? [], $mainColorRaw, self::COLOR_SYNONYMS, 'Multicolor')
                        : $mainColorRaw;

                    $secColorIdx = $colMap['secondary color'] ?? null;
                    $secColorRaw = (string) ($attrs['secondary color'] ?? $mainColorVal);
                    $secColorVal = $secColorIdx !== null
                        ? $this->matchValid($validLists[$secColorIdx] ?? [], $secColorRaw, self::COLOR_SYNONYMS, 'White')
                        : $secColorRaw;

                    if ($prodBedsheetCanonical === null) {
                        $dimIdx = $colMap['dimensions (inches)'] ?? null;
                        [$dimW, $dimL] = $this->parseBedsheetDims(
                            $var['size'] ?? '',
                            $attrs['dimensions (inches)'] ?? '',
                            $attrs['bedsheet size'] ?? '',
                            $productName
                        );
                        $dimRaw = (string) ($attrs['dimensions (inches)'] ?? '');
                        $dimVal = $this->resolveBedsheetDimensions(
                            $validLists[$dimIdx] ?? [],
                            $dimRaw,
                            $variationVal,
                            $dimW,
                            $dimL
                        );

                        $szIdx = $colMap['size'] ?? null;
                        $sizeColVal = $this->resolveBedsheetSizeCol($validLists[$szIdx] ?? [], $variationVal);

                        $pLen = preg_replace('/[^\d.]/', '', (string) ($attrs['bedsheet length'] ?? ''))
                            ?: ($dimL !== null ? (string) $dimL : ($variationVal === 'King' ? '108' : ($variationVal === 'Queen' ? '100' : '90')));
                        $pWid = preg_replace('/[^\d.]/', '', (string) ($attrs['bedsheet width'] ?? ''))
                            ?: ($dimW !== null ? (string) $dimW : ($variationVal === 'King' ? '108' : '90'));

                        $prodBedsheetCanonical = [$dimVal, $sizeColVal, $pLen, $pWid, $dimIdx, $szIdx];
                    } else {
                        [$dimVal, $sizeColVal, $pLen, $pWid, $dimIdx, $szIdx] = $prodBedsheetCanonical;
                    }

                    $rowAttrSig = implode('||', [
                        strtolower($mainColorVal),
                        strtolower($secColorVal),
                        strtolower($dimVal),
                        strtolower($sizeColVal),
                        (string) $pLen,
                        (string) $pWid,
                    ]);
                } else {
                    $variationVal = $this->resolveKurtiVariation($validLists[$varIdxCol] ?? [], (string) ($var['size'] ?? 'Free Size'));
                    $kurtaColorRaw = (string) ($var['color'] ?? ($attrs['color'] ?? ($prod['color'] ?? 'Multicolor')));
                    $rowAttrSig = strtolower($kurtaColorRaw);
                }

                $rowGroupKey = (string) $prodIdx;
                if (!isset($groupRegistry[$rowGroupKey])) {
                    $nextGroupNum = count($groupRegistry) + 1;
                    $groupRegistry[$rowGroupKey] = $nextGroupNum <= 30
                        ? sprintf('Group %02d', $nextGroupNum)
                        : '';
                }
                $groupLabel = $groupRegistry[$rowGroupKey];

                // Ensure every row in a Style ID has a unique Variation AND identical product-level attributes
                $chosenStyleCode = $baseStyleCode;
                $existingState = $styleRegistry[$chosenStyleCode] ?? null;
                $needsSplit = $existingState !== null && (
                    isset($existingState['vars'][strtolower($variationVal)])
                    || ($detectedKind === 'bedsheet' && $existingState['attr_sig'] !== $rowAttrSig)
                );
                if ($needsSplit) {
                    $candidate = $sku;
                    $candState = $styleRegistry[$candidate] ?? null;
                    if ($candState !== null && (
                        isset($candState['vars'][strtolower($variationVal)])
                        || ($detectedKind === 'bedsheet' && $candState['attr_sig'] !== $rowAttrSig)
                    )) {
                        $suffixN = $varIdx + 1;
                        while (isset($styleRegistry["{$baseStyleCode}-V{$suffixN}"])) {
                            $suffixN++;
                        }
                        $candidate = "{$baseStyleCode}-V{$suffixN}";
                    }
                    $chosenStyleCode = $candidate;
                }

                if (!isset($styleRegistry[$chosenStyleCode])) {
                    $styleRegistry[$chosenStyleCode] = ['vars' => [], 'attr_sig' => $rowAttrSig];
                }
                $styleRegistry[$chosenStyleCode]['vars'][strtolower($variationVal)] = true;

                // Common fields
                $put('Product Name', $productName);
                $put('Meesho Price', round($sp, 0, PHP_ROUND_HALF_EVEN), true);
                $put('Wrong/Defective Returns Price', $wrongReturnPrice, true);
                $put('MRP', round($mrp, 0, PHP_ROUND_HALF_EVEN), true);
                $putValid('GST %', $gstPct, null, '5');

                $hsnIdx = $colMap['hsn id'] ?? null;
                if ($hsnIdx !== null) {
                    $hsnVal = $this->matchHsn(
                        $validLists[$hsnIdx] ?? [],
                        $prod['hsn'] ?? '',
                        $detectedKind === 'bedsheet' ? '6304' : '6204'
                    );
                    $rowCells[$hsnIdx] = [$hsnVal, false];
                }

                $put('Net Weight (gms)', $weightGms, true);
                $put('Inventory', $stock, true);
                $putValid('Country of Origin', $attrs['country of origin'] ?? 'India', null, 'India');

                $put('Manufacturer Name', $mfrName);
                $put('Manufacturer Address', $mfrAddr);
                $put('Manufacturer Pincode', $mfrPin);
                $put('Packer Name', $mfrName);
                $put('Packer Address', $mfrAddr);
                $put('Packer Pincode', $mfrPin);
                $put('Importer Name', $mfrName);
                $put('Importer Address', $mfrAddr);
                $put('Importer Pincode', $mfrPin);

                $put('Image 1 (Front)', $cleanImgs[0] ?? '');
                $put('Image 2', $cleanImgs[1] ?? '');
                $put('Image 3', $cleanImgs[2] ?? '');
                $put('Image 4', $cleanImgs[3] ?? '');
                $put('Product ID / Style ID', $chosenStyleCode);
                $put('SKU ID', $sku);
                $put('Brand Name', $brandText);
                if ($groupLabel !== '') {
                    $putValid('Group ID', $groupLabel, null, 'Group 01');
                } else {
                    $put('Group ID', '');
                }
                $put('Product Description', $descText);

                // Registered brand dropdown: only fill if brand exists verbatim in Meesho's Brand dropdown
                $brandIdx = $colMap['brand'] ?? null;
                if ($brandIdx !== null) {
                    $opts = $validLists[$brandIdx] ?? [];
                    $exactBrand = '';
                    foreach ($opts as $b) {
                        if (strtolower($b) === strtolower($brandText)) {
                            $exactBrand = $b;
                            break;
                        }
                    }
                    $rowCells[$brandIdx] = [$exactBrand, false];
                }

                if ($detectedKind === 'bedsheet') {
                    if ($varIdxCol !== null) {
                        $rowCells[$varIdxCol] = [$variationVal, false];
                    }

                    $careRaw = $attrs['wash care'] ?? 'Hand and Machine Wash';
                    $careSyn = [
                        'hand wash' => 'Normal Hand Wash Only',
                        'normal hand wash' => 'Normal Hand Wash Only',
                        'hand wash separately' => 'Normal Hand Wash Only',
                        'machine wash' => 'Machine Wash Only',
                        'gentle machine wash' => 'Hand and Machine Wash',
                        'dry clean' => 'Dry Clean Only',
                    ];
                    $putValid('Care Instructions', $careRaw, $careSyn, 'Hand and Machine Wash');

                    if ($colorIdx !== null) {
                        $rowCells[$colorIdx] = [$mainColorVal, false];
                    }
                    if ($secColorIdx !== null) {
                        $rowCells[$secColorIdx] = [$secColorVal, false];
                    }
                    if ($dimIdx !== null) {
                        $rowCells[$dimIdx] = [$dimVal, false];
                    }

                    $putValid('Fabric', $attrs['fabric'] ?? 'Cotton', self::FABRIC_SYNONYMS, 'Cotton');
                    $putValid('Generic Name', $attrs['generic name'] ?? 'Bedsheets', null, 'Bedsheets');
                    $putValid('Ideal For', $attrs['ideal for'] ?? 'Adult', null, 'Adult');
                    $putValid('Ideal Season', $attrs['ideal season'] ?? 'Summer', null, 'Summer');
                    $putValid('Net Quantity (N)', $attrs['net quantity'] ?? '1', null, '1');

                    $pillowRaw = preg_replace('/\D/', '', (string) ($attrs['pillow covers'] ?? '2')) ?: '2';
                    $putValid('No. Of Pillow Covers', $pillowRaw, null, '2');

                    $occSyn = ['daily' => 'Others', 'festive' => 'Others', 'festive wear' => 'Others', 'bedroom' => 'Others', 'home' => 'Others'];
                    $putValid('Occassion Type', $attrs['occasion'] ?? 'Others', $occSyn, 'Others');

                    $patRaw = $attrs['craft / print'] ?? ($attrs['pattern'] ?? 'Floral');
                    $patSyn = ['abstract' => 'Abstrast', 'jaipuri print' => 'Jaipuri', 'sanganeri' => 'Floral', 'bagru' => 'Ethnic Motifs', 'handblock' => 'Jaipuri'];
                    $putValid('Print or Pattern Type', $patRaw, $patSyn, 'Floral');

                    $putValid('Product Dimension Unit', 'inch', null, 'inch');
                    $put('Product Length', (float) $pLen, true);
                    $put('Product Width', (float) $pWid, true);

                    $putValid('Quality', $attrs['quality'] ?? 'Fine', null, 'Fine');
                    if ($szIdx !== null) {
                        $rowCells[$szIdx] = [$sizeColVal, false];
                    }

                    $tcRaw = preg_replace('/\D/', '', (string) ($attrs['thread count'] ?? '180')) ?: '180';
                    $putValid('Thread Count', $tcRaw, null, '180');

                    $typeSyn = ['flat bedsheet' => 'Flat Sheets', 'flat' => 'Flat Sheets', 'fitted bedsheet' => 'Fitted Bedsheets', 'fitted' => 'Fitted Bedsheets', 'elastic' => 'Elastic Bedsheets'];
                    $putValid('Type', $attrs['bedsheet type'] ?? 'Flat Sheets', $typeSyn, 'Flat Sheets');
                } else {
                    if ($varIdxCol !== null) {
                        $rowCells[$varIdxCol] = [$variationVal, false];
                    }
                    $kurtiVar = $variationVal;

                    $kurtaColor = (string) ($var['color'] ?? ($attrs['color'] ?? ($prod['color'] ?? 'Multicolor')));
                    $bottomColor = (string) ($attrs['bottom color'] ?? $kurtaColor);
                    $dupattaRaw = (string) ($attrs['dupatta'] ?? '');
                    $hasNoDupatta = str_contains(strtolower($dupattaRaw), 'no dupatta')
                        || str_contains(strtolower($dupattaRaw), 'without dupatta');
                    $dupattaColor = $hasNoDupatta ? 'No Dupatta' : (string) ($attrs['dupatta color'] ?? $kurtaColor);

                    $kurtaFabric = (string) ($attrs['fabric'] ?? 'Cotton');
                    $bottomFabric = (string) ($attrs['bottom fabric'] ?? $kurtaFabric);
                    $dupattaFabric = $hasNoDupatta ? 'No Dupatta' : (string) ($attrs['dupatta fabric'] ?? $kurtaFabric);

                    $bottomSyn = ['ankle pant' => 'Pants', 'pant' => 'Pants', 'trouser' => 'Trousers', 'palazzo' => 'Palazzos', 'farshi salwar' => 'Salwar'];
                    $putValid('Bottom Type', $attrs['bottom type'] ?? 'Salwar', $bottomSyn, 'Pants');
                    $putValid('Bottomwear Color', $bottomColor, self::COLOR_SYNONYMS, 'Multicolor');
                    $putValid('Bottomwear Fabric', $bottomFabric, self::FABRIC_SYNONYMS, 'Cotton');
                    $putValid('Dupatta Color', $dupattaColor, self::COLOR_SYNONYMS, 'Multicolor');
                    $putValid('Dupatta Fabric', $dupattaFabric, self::FABRIC_SYNONYMS, 'Cotton');

                    $styleSyn = ['anarkali kurta set' => 'Anarkali', 'straight kurta set' => 'Straight', 'farshi salwar suit set' => 'Straight', 'kurta set' => 'Straight'];
                    $putValid('Fit/ Shape', $attrs['style'] ?? 'Straight', $styleSyn, 'Straight');
                    $putValid('Generic Name', $attrs['generic name'] ?? 'Kurti With Dupatta & Bottomwear', null, 'Kurti With Dupatta & Bottomwear');
                    $putValid('Kurta Color', $kurtaColor, self::COLOR_SYNONYMS, 'Multicolor');
                    $putValid('Kurta Fabric', $kurtaFabric, self::FABRIC_SYNONYMS, 'Cotton');

                    $putValid('Length', $attrs['kurta length'] ?? 'Calf Length', null, 'Calf Length');
                    $neckSyn = ['round neck' => 'Round', 'v neck' => 'V-neck', 'v-neck' => 'V-neck', 'mandarin collar' => 'Mandarin', 'sweetheart' => 'Stylised'];
                    $putValid('Neck', $attrs['neckline'] ?? 'Round', $neckSyn, 'Round');
                    $putValid('Net Quantity (N)', $attrs['net quantity'] ?? 'Single', null, 'Single');

                    $occSyn = ['festive wear' => 'Festive', 'daily wear' => 'Daily', 'party wear' => 'Party', 'office wear' => 'Office', 'casual' => 'Daily'];
                    $putValid('Occasion', $attrs['occasion'] ?? 'Festive', $occSyn, 'Festive');

                    $patSyn = ['ajrakh print' => 'Ajrakh', 'floral print' => 'Floral', 'bandhani print' => 'Bandhani', 'ethnic motifs' => 'Ethnic Motif', 'printed' => 'Floral', 'embroidery' => 'Embellished'];
                    $putValid('Print or Pattern Type', $attrs['pattern'] ?? 'Floral', $patSyn, 'Ethnic Motif');

                    $slvSyn = ['3/4 sleeve' => 'Three-Quarter Sleeves', '3/4th sleeves' => 'Three-Quarter Sleeves', 'full sleeves' => 'Long Sleeves', 'half sleeves' => 'Short Sleeves'];
                    $putValid('Sleeve Length', $attrs['sleeves'] ?? 'Three-Quarter Sleeves', $slvSyn, 'Three-Quarter Sleeves');
                    $putValid('Stitch Type', $attrs['stitch type'] ?? 'Stitched', null, 'Stitched');

                    $chartKey = strtoupper($kurtiVar);
                    $chart = self::KURTI_SIZE_CHART[$chartKey] ?? self::KURTI_SIZE_CHART['FREE SIZE'];
                    $putValid('Bottom Length Size', $chart['bottom_len'], null, '39');
                    $putValid('Bottom Waist Size', $chart['bottom_waist'], null, '32');
                    $putValid('Bust Size', $chart['bust'], null, '38');
                    $putValid('Dupatta Length Size', $chart['dupatta_len'], null, '2.25');
                    $putValid('Kurta Waist Size', $chart['waist'], null, '32');
                    $putValid('Shoulder Size', $chart['shoulder'], null, '15');
                    $putValid('Top Length Size', $chart['top_len'], null, '44');

                    // Optional enrichment columns
                    $putValid('Ornamentation', $attrs['ornamentation'] ?? 'Embroidered', null, 'Not Applicable');
                    $putValid(
                        'Pattern',
                        str_contains(strtolower((string) ($attrs['pattern'] ?? '')), 'print') ? 'Printed' : 'Embroidered',
                        null,
                        'Printed'
                    );
                    $defaultSetType = $hasNoDupatta ? 'Kurta with Bottomwear' : 'Kurta with Dupatta and Bottomwear';
                    $putValid('Set Type', $attrs['set type'] ?? $defaultSetType, null, $defaultSetType);
                    $putValid('Sleeve Styling', $attrs['sleeve styling'] ?? 'Regular', null, 'Regular');
                }

                $rowsToWrite[] = $rowCells;
            }
        }

        $wsDom = $this->xmlHelper->loadWorksheetDom($wb, $fillSheet['target']);
        $this->xmlHelper->writeWorksheetRows($wsDom, $rowsToWrite, $wb, 5, true, 40);
        $this->xmlHelper->save($excelPath, $wb, [$fillSheet['target'] => $wsDom]);

        return $detectedKind;
    }

    /**
     * @param  array<string, mixed>  $wb
     * @return array{0: array{name: string, target: string}, 1: string}
     */
    private function findFillSheet(array $wb, string $requestedKind): array
    {
        foreach ($wb['sheets'] as $sheet) {
            $low = strtolower($sheet['name']);
            if (str_contains($low, 'fill this')) {
                return [$sheet, str_contains($low, 'bedsheet') ? 'bedsheet' : 'kurti'];
            }
        }

        foreach ($wb['sheets'] as $sheet) {
            $low = strtolower($sheet['name']);
            foreach (['instruction', 'example', 'validation', 'return', 'summary', 'faq'] as $skip) {
                if (str_contains($low, $skip)) {
                    continue 2;
                }
            }

            return [$sheet, $requestedKind === 'bedsheet' ? 'bedsheet' : 'kurti'];
        }

        $sheets = $wb['sheets'];
        $fallbackSheet = count($sheets) > 1 ? $sheets[1] : ($sheets[0] ?? null);
        if ($fallbackSheet === null) {
            throw new RuntimeException('No worksheets found in Meesho template.');
        }

        return [$fallbackSheet, $requestedKind];
    }

    /**
     * @param  array<string, mixed>  $wb
     * @return array<int, array<int, string>>
     */
    private function readValidationLists(array $wb): array
    {
        $valSheet = $this->xmlHelper->findSheetTarget(
            $wb,
            static fn (string $name): bool => trim($name) === 'Validation Sheet'
        );
        if ($valSheet === null) {
            return [];
        }

        $rows = $this->xmlHelper->readWorksheetRows($wb, $valSheet['target'], 2300, 70);
        $lists = [];
        $seenByCol = [];

        foreach ($rows as $rNum => $rowCols) {
            if ($rNum < 3) {
                continue;
            }
            foreach ($rowCols as $cIdx => $val) {
                if ($val === null || $val === '') {
                    continue;
                }
                if (is_float($val) && fmod($val, 1.0) === 0.0) {
                    $s = (string) (int) $val;
                } else {
                    $s = trim((string) $val);
                }
                if ($s === '') {
                    continue;
                }
                if (!isset($seenByCol[$cIdx][$s])) {
                    $seenByCol[$cIdx][$s] = true;
                    $lists[$cIdx][] = $s;
                }
            }
        }

        return $lists;
    }

    private function headerTitle(mixed $cellText): string
    {
        $lines = preg_split('/\r\n|\r|\n/', (string) ($cellText ?? '')) ?: [];
        foreach ($lines as $line) {
            $clean = trim($line);
            if ($clean !== '') {
                return $clean;
            }
        }

        return '';
    }

    /**
     * @param  array<int, string>|null  $validOpts
     * @param  array<string, string>|null  $synonyms
     */
    private function matchValid(?array $validOpts, mixed $rawVal, ?array $synonyms = null, ?string $fallback = null): string
    {
        $rawStr = trim((string) ($rawVal ?? ''));
        if (empty($validOpts)) {
            return $rawStr !== '' ? $rawStr : ($fallback ?? '');
        }

        $lookup = [];
        foreach ($validOpts as $opt) {
            $lookup[strtolower($opt)] = $opt;
        }

        $tryResolve = static function (mixed $candidate) use ($lookup, $synonyms): ?string {
            $c = trim((string) ($candidate ?? ''));
            if ($c === '') {
                return null;
            }
            $cLow = strtolower($c);
            if (isset($lookup[$cLow])) {
                return $lookup[$cLow];
            }
            if ($synonyms !== null && isset($synonyms[$cLow])) {
                $mappedLow = strtolower($synonyms[$cLow]);
                if (isset($lookup[$mappedLow])) {
                    return $lookup[$mappedLow];
                }
            }
            foreach ($lookup as $optLow => $opt) {
                if ($cLow === $optLow || (strlen($cLow) >= 4 && str_contains($optLow, $cLow))) {
                    return $opt;
                }
            }

            return null;
        };

        $res = $tryResolve($rawStr);
        if ($res !== null) {
            return $res;
        }

        if ($fallback !== null && $fallback !== '') {
            $fb = $tryResolve($fallback);
            if ($fb !== null) {
                return $fb;
            }
        }

        return $validOpts[0];
    }

    /**
     * @param  array<int, string>|null  $validOpts
     */
    private function matchHsn(?array $validOpts, mixed $rawHsn, string $fallbackPrefix): string
    {
        $clean = (string) preg_replace('/\D/', '', (string) ($rawHsn ?? ''));
        if (empty($validOpts)) {
            return $clean !== '' ? $clean : $fallbackPrefix;
        }
        if (in_array($clean, $validOpts, true)) {
            return $clean;
        }
        if ($clean !== '') {
            foreach ($validOpts as $opt) {
                if (str_starts_with($opt, $clean) || str_starts_with($clean, $opt)) {
                    return $opt;
                }
            }
        }
        foreach ($validOpts as $opt) {
            if (str_starts_with($opt, $fallbackPrefix)) {
                return $opt;
            }
        }

        return $validOpts[0];
    }

    /**
     * @param  array<int, string>  $validOpts
     */
    private function resolveKurtiVariation(array $validOpts, string $rawSize): string
    {
        $s = strtoupper(trim($rawSize));
        $aliases = [
            '2XL' => 'XXL',
            '3XL' => 'XXXL',
            'FREE' => 'Free Size',
            'FREE SIZE' => 'Free Size',
            'STANDARD' => 'Free Size',
            'ONE SIZE' => 'Free Size',
        ];
        $s = $aliases[$s] ?? $s;

        return $this->matchValid($validOpts, $s, null, 'Free Size');
    }

    private function sanitizeMeeshoText(string $text, bool $isTitle = false): string
    {
        $s = str_replace(['×', '–', '—'], ['x', '-', '-'], $text);
        $s = (string) preg_replace('/\*{1,3}/', '', $s);
        $s = (string) preg_replace('/[^\x20-\x7E]+/', ' ', $s);

        $replacements = [
            ['/\bdhanshree\b/i', 'Dhansree'],
            ['/\bgajraj\b/i', 'Royal Elephant'],
            ['/\bcentury[-\s]+old\b/i', 'heritage'],
            ['/\bcenturies\b/i', 'generations'],
            ['/\bcentury\b/i', 'heritage'],
            ['/\b(?:amazon|flipkart|myntra|ajio|meesho|nykaa|tatacliq|jiomart|snapdeal|shopclues|paytm)\b/i', ''],
            ['/\b(?:bombay\s+dyeing|raymond|welspun|trident|swayam|fabindia)\b/i', ''],
            ['/\byoungtre(?:\s+by\s+nature)?\b/i', ''],
            ['/\bnature[-\s]+inspired\b/i', 'botanical-inspired'],
            ['/\bnature\b/i', 'botanical charm'],
            ['/\belegant\b/i', 'graceful'],
            ['/\belegance\b/i', 'grace'],
            ['/\bcomfort\b/i', 'coziness'],
            ['/\beveryday\b/i', 'daily'],
            ['/\bcare\b/i', 'wash'],
            ['/\bivory\b/i', 'cream'],
            ['/\bartistry\b/i', 'craftsmanship'],
            ['/\bcolors\b/i', 'shades'],
            ['/\bmaroon\b/i', 'crimson'],
            ['/\ban\s+attractive\b/i', 'a lovely'],
            ['/\ban\s+appealing\b/i', 'a pleasing'],
            ['/\ban\s+ethnic\b/i', 'a traditional'],
            ['/\ban\s+authentic\b/i', 'a genuine'],
            ['/\ban\s+intricate\b/i', 'a detailed'],
            ['/\ban\b/i', 'the'],
        ];

        foreach ($replacements as [$pattern, $repl]) {
            $s = (string) preg_replace($pattern, $repl, $s);
        }

        $s = trim((string) preg_replace('/\s{2,}/', ' ', $s), ' ,;:-');

        return $isTitle ? mb_substr($s, 0, 150, 'UTF-8') : $s;
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function parseBedsheetDims(string ...$sources): array
    {
        foreach ($sources as $src) {
            if (preg_match('/(\d{2,3})\s*[x×*]\s*(\d{2,3})/iu', $src, $m)) {
                $a = (int) $m[1];
                $b = (int) $m[2];
                if ($a >= 20 && $a <= 200 && $b >= 20 && $b <= 200) {
                    return [min($a, $b), max($a, $b)];
                }
            }
        }

        return [null, null];
    }

    /**
     * @param  array<int, string>  $validOpts
     */
    private function resolveBedsheetVariation(array $validOpts, string $rawSize, string $productName = ''): string
    {
        $s = strtolower(trim($rawSize));
        $p = strtolower(trim($productName));

        if (str_contains($s, 'king')) {
            return $this->matchValid($validOpts, 'King', null, 'Double');
        }
        if (str_contains($s, 'queen')) {
            return $this->matchValid($validOpts, 'Queen', null, 'Double');
        }
        if (str_contains($s, 'single')) {
            return $this->matchValid($validOpts, 'Single', null, 'Double');
        }
        if (str_contains($s, 'crib') || str_contains($s, 'baby')) {
            return $this->matchValid($validOpts, 'Crib', null, 'Double');
        }
        if (str_contains($s, 'double')) {
            return $this->matchValid($validOpts, 'Double', null, 'Double');
        }

        if (str_contains($p, 'super king') || str_contains($p, 'king size') || str_contains($p, 'jumbo')) {
            return $this->matchValid($validOpts, 'King', null, 'Double');
        }
        if (str_contains($p, 'queen')) {
            return $this->matchValid($validOpts, 'Queen', null, 'Double');
        }
        if (str_contains($p, 'double')) {
            return $this->matchValid($validOpts, 'Double', null, 'Double');
        }
        if (str_contains($p, 'single')) {
            return $this->matchValid($validOpts, 'Single', null, 'Double');
        }

        [$w, $l] = $this->parseBedsheetDims($rawSize, $productName);
        if ($l !== null) {
            if ($l >= 105) {
                return $this->matchValid($validOpts, 'King', null, 'Double');
            }
            if ($l >= 96 && $w !== null && $w >= 88) {
                return $this->matchValid($validOpts, 'Queen', null, 'Double');
            }
            if ($w !== null && $w <= 72) {
                return $this->matchValid($validOpts, 'Single', null, 'Double');
            }
        }

        return $this->matchValid($validOpts, 'Double', null, 'Double');
    }

    /**
     * @param  array<int, string>  $validOpts
     */
    private function resolveBedsheetDimensions(
        array $validOpts,
        string $rawDim,
        string $variation,
        ?int $wNum,
        ?int $lNum
    ): string {
        $trimmedDim = trim($rawDim);
        if ($trimmedDim !== '') {
            $matched = $this->matchValid($validOpts, $trimmedDim, null, null);
            if ($matched !== '' && (empty($validOpts) || $matched !== $validOpts[0] || strtolower($trimmedDim) === strtolower($matched))) {
                return $matched;
            }
        }

        $v = strtolower($variation);
        if ($lNum !== null && $lNum >= 112) {
            foreach (['108*112-(King)', '110*108-(King)', '108*108-(King)'] as $pref) {
                $res = $this->matchValid($validOpts, $pref, null, null);
                if ($res !== '' && strtolower($res) === strtolower($pref)) {
                    return $res;
                }
            }
        }
        if ($v === 'king') {
            return $this->matchValid($validOpts, '108*108-(King)', null, '108*108-(King)');
        }
        if ($v === 'queen') {
            return $this->matchValid($validOpts, '100*90-(Queen)', null, '100*90-(Queen)');
        }
        if ($v === 'single') {
            return $this->matchValid($validOpts, '60*90-(Single)', null, '60*90-(Single)');
        }
        if ($v === 'crib') {
            return $this->matchValid($validOpts, '44*68-(Single)', null, 'Others');
        }

        return $this->matchValid($validOpts, '90*100-(Double)', null, '90*100-(Double)');
    }

    /**
     * @param  array<int, string>  $validOpts
     */
    private function resolveBedsheetSizeCol(array $validOpts, string $variation): string
    {
        $v = strtolower($variation);
        if ($v === 'king') {
            return $this->matchValid($validOpts, 'Double King', null, 'Double King');
        }
        if ($v === 'queen') {
            return $this->matchValid($validOpts, 'Double Queen', null, 'Double Queen');
        }
        if ($v === 'single') {
            return $this->matchValid($validOpts, 'Single', null, 'Single');
        }
        if ($v === 'crib') {
            return $this->matchValid($validOpts, 'Crib', null, 'Crib');
        }

        return $this->matchValid($validOpts, 'Double King', null, 'Double Queen');
    }
}
