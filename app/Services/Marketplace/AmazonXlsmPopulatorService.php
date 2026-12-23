<?php

declare(strict_types=1);

namespace App\Services\Marketplace;

use RuntimeException;

/**
 * Pure-PHP Amazon .xlsm bulk feed populator using OpenXmlWorkbookHelper (ZipArchive + DOMDocument).
 * Works identically on Shared Hostinger (no exec/python3) and AWS Lightsail.
 */
class AmazonXlsmPopulatorService
{
    public function __construct(
        private readonly OpenXmlWorkbookHelper $xmlHelper = new OpenXmlWorkbookHelper(),
    ) {}

    /**
     * Populate an Amazon .xlsm template in-place from the controller's payload array.
     *
     * @param  array<string, mixed>  $payload
     */
    public function populate(string $xlsmPath, array $payload): void
    {
        if (!file_exists($xlsmPath)) {
            throw new RuntimeException("Template file does not exist: {$xlsmPath}");
        }

        $productList = $payload['products'] ?? [];
        if (!is_array($productList) || count($productList) === 0) {
            throw new RuntimeException('No products in payload.');
        }

        $requestedKind = strtolower((string) ($payload['template_kind'] ?? 'salwar_suit'));
        $isBedsheet = $requestedKind === 'bedsheet';
        $brandOverride = $this->xmlSafeStr($payload['brand_override'] ?? '');
        $shippingTemplate = $this->xmlSafeStr($payload['shipping_template'] ?? 'Migrated Template') ?: 'Migrated Template';

        $wb = $this->xmlHelper->open($xlsmPath);
        $sheetInfo = $this->xmlHelper->findSheetTarget(
            $wb,
            static fn (string $name): bool => strtolower(trim($name)) === 'template'
        );
        if ($sheetInfo === null) {
            throw new RuntimeException("'Template' worksheet not found in Amazon .xlsm file.");
        }

        $templateTarget = $sheetInfo['target'];
        $existingRows = $this->xmlHelper->readWorksheetRows($wb, $templateTarget, 6);
        $row5 = $existingRows[5] ?? [];
        $row5Map = [];
        $maxCol = 1;
        foreach ($row5 as $cIdx => $val) {
            $maxCol = max($maxCol, (int) $cIdx);
            $key = trim((string) ($val ?? ''));
            if ($key !== '') {
                $row5Map[$key] = (int) $cIdx;
            }
        }

        $findCol = static function (string ...$exactKeys) use ($row5Map): ?int {
            foreach ($exactKeys as $k) {
                if (isset($row5Map[$k])) {
                    return $row5Map[$k];
                }
            }

            return null;
        };

        $rowsToWrite = [];
        $seenTitles = [];

        foreach ($productList as $item) {
            if (!is_array($item)) {
                continue;
            }
            $prod = is_array($item['product'] ?? null) ? $item['product'] : [];
            $variants = is_array($item['variants'] ?? null) ? $item['variants'] : [];
            $globalImgs = is_array($item['images'] ?? null) ? $item['images'] : [];

            $rawAttrs = $item['attributes'] ?? ($prod['attributes'] ?? []);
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

            $productType = $isBedsheet ? 'BED_LINEN_SET' : 'SALWAR_SUIT_SET';
            $prodBrand = $this->xmlSafeStr($prod['brand'] ?? 'Dhansree') ?: 'Dhansree';
            $brandName = $brandOverride !== '' ? $brandOverride : $prodBrand;
            $rawTitle = mb_substr(
                $this->xmlSafeStr($prod['name'] ?? ($isBedsheet ? 'Dhansree Cotton Bedsheet Set' : 'Dhansree Women Kurta Suit Set')),
                0,
                200,
                'UTF-8'
            );

            $collapsedTitle = trim((string) preg_replace('/\s+/', ' ', strtolower($rawTitle)));
            $titleDedupKey = strtolower($brandName) . '||' . $collapsedTitle;
            if (isset($seenTitles[$titleDedupKey])) {
                $seenTitles[$titleDedupKey]++;
                $firstSku = $this->xmlSafeStr($variants[0]['sku'] ?? '');
                $styleVal = $this->xmlSafeStr($prod['style_code'] ?? '');
                if (preg_match('/(?:^|[-_\d])(D\d+)(?:[-_]|$)/i', trim($style_val_in = $styleVal . ' ' . $firstSku), $mDes)) {
                    $diffToken = 'Design ' . strtoupper($mDes[1]);
                } elseif ($styleVal !== '' && !str_contains($styleVal, '-') && mb_strlen($styleVal, 'UTF-8') <= 20) {
                    $diffToken = $styleVal;
                } else {
                    $diffToken = 'Design ' . $seenTitles[$titleDedupKey];
                }
                unset($style_val_in);
                $baseRoom = max(40, 200 - mb_strlen($diffToken, 'UTF-8') - 3);
                $rawTitle = mb_substr(
                    $this->xmlSafeStr(rtrim(mb_substr($rawTitle, 0, $baseRoom, 'UTF-8')) . " ({$diffToken})"),
                    0,
                    200,
                    'UTF-8'
                );
            } else {
                $seenTitles[$titleDedupKey] = 1;
            }

            $strippedTitle = $this->xmlSafeStr((string) preg_replace('/^(dhansree|dhanshree)\s+/i', '', $rawTitle));
            $modelNameVal = mb_substr($strippedTitle, 0, 80, 'UTF-8');
            if ($modelNameVal === '') {
                $modelNameVal = mb_substr($this->xmlSafeStr($prod['style_code'] ?? $rawTitle), 0, 80, 'UTF-8');
            }
            $desc = mb_substr($this->xmlSafeStr($prod['description'] ?? $rawTitle), 0, 1950, 'UTF-8');

            $fallbackBullets = $isBedsheet
                ? [
                    'Crafted from soft breathable pure cotton fabric for everyday bedroom coziness.',
                    'Set includes 1 flat double/king bedsheet and 2 matching pillow covers.',
                    'Vibrant colour-fast traditional prints suitable for all-season home decor.',
                    'Easy gentle hand wash or mild machine wash maintenance.',
                ]
                : [
                    'Crafted from comfortable breathable ethnic fabric ideal for casual and festive wear.',
                    'Thoughtfully tailored kurta set paired with coordinated bottom wear for effortless styling.',
                    'Versatile traditional design suitable for family gatherings, celebrations, and office wear.',
                    'Gentle hand wash recommended to retain fabric sheen and detailing.',
                ];

            $bullets = $this->extractBullets($prod['key_features'] ?? '', $desc, $fallbackBullets);
            $keywords = $this->sanitizeGenericKeyword(
                $prod['keywords'] ?? '',
                $isBedsheet
                    ? 'cotton bedsheet double king pillow cover set'
                    : 'women ethnic kurta suit set dupatta cotton'
            );

            $materialVal = $this->normalizeAmzMaterial($attrs['fabric'] ?? ($attrs['material'] ?? 'Cotton'), $isBedsheet);
            $fabricTypeVal = $this->normalizeAmzFabricType($materialVal);
            $patternVal = $this->normalizeAmzPattern($attrs['craft / print'] ?? ($attrs['pattern'] ?? $rawTitle), $isBedsheet);
            $lengthDescVal = $this->normalizeAmzLengthDesc($attrs, $rawTitle);
            $designNameVal = $this->normalizeAmzDesignName($attrs, $rawTitle);
            $careVal = $this->normalizeAmzCare($attrs['wash care'] ?? ($attrs['care instructions'] ?? ''));
            $sleeveLenVal = $this->normalizeAmzSleeveLength($attrs, $rawTitle);
            $sleeveTypeVal = $this->normalizeAmzSleeveType($attrs, $rawTitle);
            $neckStyleVal = $this->normalizeAmzNeckStyle($attrs, $rawTitle);
            $embellishmentVals = $this->normalizeAmzEmbellishmentFeatures($attrs, $rawTitle);
            $packsVal = $this->normalizeAmzNumberOfPacks($attrs, $rawTitle);
            $hsnCode = $this->xmlSafeStr($prod['hsn'] ?? ($isBedsheet ? '630221' : '6211'));

            $gstBps = (int) ($prod['gst_rate_bps'] ?? 500);
            if ($gstBps === 0) {
                $taxCode = 'A_GEN_EXEMPT';
            } elseif ($gstBps <= 500) {
                $taxCode = 'A_GEN_REDUCED';
            } elseif ($gstBps <= 1200) {
                $taxCode = 'A_GEN_STANDARD';
            } else {
                $taxCode = 'A_GEN_PEAK';
            }

            $browseNode = $isBedsheet
                ? 'Home & Kitchen > Home Furnishing > Bedding & Linen > Bedsheets & Pillowcases > Sheet & Pillowcase Sets (1380448031)'
                : 'Clothing & Accessories > Women > Ethnic Wear > Salwar Suits (3723380031)';

            $hasParent = count($variants) > 1;
            $parentSku = mb_substr($this->xmlSafeStr('DS-AMZ-P' . ($prod['id'] ?? 1)), 0, 40, 'UTF-8');

            $preppedBedsheetKeys = [];
            $bedsheetNeedsSetName = false;
            if ($isBedsheet && $hasParent) {
                $seenCs = [];
                $seenSetNames = [];
                foreach ($variants as $vI => $var) {
                    $rc = $var['brand_color'] ?? ($var['color'] ?? ($prod['color'] ?? 'Multicolor'));
                    $rs = $var['raw_size'] ?? ($var['size'] ?? 'Double');
                    $ac = $this->normalizeAmzBedsheetColor((string) $rc);
                    $asz = $this->normalizeAmzBedsheetSize((string) $rs, $rawTitle . ' ' . ($prod['dimensions'] ?? ''));
                    $csKey = $ac . '||' . $asz;
                    if (isset($seenCs[$csKey])) {
                        $bedsheetNeedsSetName = true;
                    }
                    $seenCs[$csKey] = true;

                    $cand = mb_substr(
                        $this->xmlSafeStr($var['brand_color'] ?? ($var['color'] ?? ($var['sku'] ?? ('Design ' . ($vI + 1))))),
                        0,
                        40,
                        'UTF-8'
                    );
                    if ($cand === '' || isset($seenSetNames[$cand])) {
                        $baseCand = $cand !== '' ? $cand : 'Design';
                        $cand = mb_substr($this->xmlSafeStr($baseCand . '-' . ($vI + 1)), 0, 40, 'UTF-8');
                    }
                    $seenSetNames[$cand] = true;
                    $preppedBedsheetKeys[] = [$ac, $asz, $cand];
                }
            }
            $variationTheme = $isBedsheet
                ? ($bedsheetNeedsSetName ? 'COLOR/SIZE/SET_NAME' : 'COLOR/SIZE')
                : 'SIZE/COLOR';

            $uniqueGlobalImgs = [];
            foreach ($globalImgs as $u) {
                if ($u && !in_array($u, $uniqueGlobalImgs, true)) {
                    $uniqueGlobalImgs[] = $u;
                }
            }

            $putCell = function (array &$cells, string $key, mixed $val, bool $asNum = false) use ($findCol): void {
                if ($val === null || trim((string) $val) === '') {
                    return;
                }
                $col = $findCol($key);
                if ($col !== null) {
                    $cells[$col] = [$asNum ? $val : $this->xmlSafeStr($val), $asNum];
                }
            };

            $buildCommonCells = function (string $titleVal, string $mainImg, array $extraImgs) use (
                $putCell,
                $productType,
                $brandName,
                $browseNode,
                $prodBrand,
                $desc,
                $bullets,
                $keywords,
                $materialVal,
                $fabricTypeVal,
                $patternVal,
                $careVal,
                $hsnCode,
                $isBedsheet,
                $packsVal,
                $attrs,
                $rawTitle,
                $sleeveLenVal,
                $sleeveTypeVal,
                $neckStyleVal,
                $embellishmentVals
            ): array {
                $cells = [];
                $put = static function (string $k, mixed $v, bool $asNum = false) use (&$cells, $putCell): void {
                    $putCell($cells, $k, $v, $asNum);
                };

                $put('product_type#1.value', $productType);
                $put('::record_action', 'Create or Replace (Full Update)');
                $put('item_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $this->sanitizeAmazonTitle($titleVal));
                $put('brand[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $brandName);
                $put('recommended_browse_nodes[marketplace_id=A21TJRUUN4KGV]#1.value', $browseNode);
                $put('manufacturer[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $prodBrand);
                $put('rtip_manufacturer_contact_information#1.value', 'Dhansree, C-197 Murlipura Scheme, Jaipur, Rajasthan - 302039');
                $put('importer_contact_information[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Dhansree, C-197 Murlipura Scheme, Jaipur, Rajasthan - 302039');
                $put('packer_contact_information[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Dhansree, C-197 Murlipura Scheme, Jaipur, Rajasthan - 302039');
                $put('product_description[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $desc);
                foreach (array_values($bullets) as $bIdx => $bVal) {
                    $bNum = $bIdx + 1;
                    $put("bullet_point[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#{$bNum}.value", $bVal);
                }
                $put('generic_keyword[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $keywords);
                $put('material[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $materialVal);
                $put('fabric_type[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $fabricTypeVal);
                $put('pattern[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $patternVal);
                $put('care_instructions[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $careVal);
                $put('country_of_origin[marketplace_id=A21TJRUUN4KGV]#1.value', 'India');
                $put('supplier_declared_dg_hz_regulation[marketplace_id=A21TJRUUN4KGV]#1.value', 'Not Applicable');
                $put('batteries_required[marketplace_id=A21TJRUUN4KGV]#1.value', 'No');
                $put('external_product_information[marketplace_id=A21TJRUUN4KGV]#1.entity', 'HSN Code');
                $put('external_product_information[marketplace_id=A21TJRUUN4KGV]#1.value', $hsnCode);
                $put('main_product_image_locator[marketplace_id=A21TJRUUN4KGV]#1.media_location', $mainImg);
                foreach (array_slice(array_values($extraImgs), 0, 8) as $imgIdx => $imgUrl) {
                    $imgNum = $imgIdx + 1;
                    $put("other_product_image_locator_{$imgNum}[marketplace_id=A21TJRUUN4KGV]#1.media_location", $imgUrl);
                }

                if ($isBedsheet) {
                    $put('item_type_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Bedsheet Set');
                    $put('style[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Traditional');
                    $put('weave_type[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Percale');
                    $put('included_components[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Flat Sheet');
                    $put('included_components[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#2.value', 'Pillowcase');
                    $put('number_of_items[marketplace_id=A21TJRUUN4KGV]#1.value', 3, true);
                    $put('number_of_pieces[marketplace_id=A21TJRUUN4KGV]#1.value', 3, true);
                    $put('number_of_packs[marketplace_id=A21TJRUUN4KGV]#1.value', $packsVal, true);
                    $put('pillowcase_quantity[marketplace_id=A21TJRUUN4KGV]#1.value', 2, true);
                    $tcDigits = preg_replace('/\D/', '', (string) ($attrs['thread count'] ?? '144')) ?: '144';
                    $put('thread[marketplace_id=A21TJRUUN4KGV]#1.count#1.value', (int) $tcDigits, true);
                    if ($materialVal === 'Cotton') {
                        $put('percent_cotton[marketplace_id=A21TJRUUN4KGV]#1.value', 100, true);
                    }
                    $put('compliance_bed_linen_set_components[marketplace_id=A21TJRUUN4KGV]#1.value', 'Bed Sheet and Pillow Case');
                    $put('compliance_weave_type[marketplace_id=A21TJRUUN4KGV]#1.value', 'Woven');
                    $put('compliance_outer_surface_material[marketplace_id=A21TJRUUN4KGV]#1.value', $materialVal === 'Cotton' ? 'Cotton' : 'Other Textile');
                    $put('compliance_manufacturing_method[marketplace_id=A21TJRUUN4KGV]#1.value', 'Power Looms');
                    $put('compliance_is_printed[marketplace_id=A21TJRUUN4KGV]#1.value', $patternVal === 'Solid' ? 'No' : 'Yes');
                    $put('compliance_is_handmade[marketplace_id=A21TJRUUN4KGV]#1.value', 'No');
                    $put('compliance_dyeing_technique[marketplace_id=A21TJRUUN4KGV]#1.value', 'Other Than Hand-Printed Batik');
                    $put('compliance_printing_method[marketplace_id=A21TJRUUN4KGV]#1.value', 'Other');
                } else {
                    $titleLow = strtolower($rawTitle);
                    $hasDupatta = str_contains($titleLow, 'dupatta');
                    $isFestive = str_contains($titleLow, 'festive') || str_contains($titleLow, 'party');
                    $put('item_type_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Salwar Suit Set');
                    $put('department[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Womens');
                    $put('target_gender[marketplace_id=A21TJRUUN4KGV]#1.value', 'Female');
                    $put('age_range_description[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Adult');
                    $put('style[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $this->normalizeAmzSuitStyle($attrs, $rawTitle));
                    $put('bottom_style[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $this->normalizeAmzBottomStyle($attrs, $rawTitle));
                    $put('fit_type[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Regular');
                    $put('special_size_type[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Standard');
                    $put('occasion_type[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $isFestive ? 'Ceremony' : 'Casual');
                    $put('included_components[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $hasDupatta ? 'With Dupatta' : 'Kurta');
                    $put('number_of_items[marketplace_id=A21TJRUUN4KGV]#1.value', $hasDupatta ? 3 : 2, true);
                    $put('number_of_packs[marketplace_id=A21TJRUUN4KGV]#1.value', $packsVal, true);
                    $put('sleeve[marketplace_id=A21TJRUUN4KGV]#1.length_description#1.value', $sleeveLenVal);
                    $put('sleeve[marketplace_id=A21TJRUUN4KGV]#1.type[language_tag=en_IN]#1.value', $sleeveTypeVal);
                    $put('neck[marketplace_id=A21TJRUUN4KGV]#1.neck_style[language_tag=en_IN]#1.value', $neckStyleVal);
                    foreach (array_slice(array_values($embellishmentVals), 0, 5) as $embIdx => $embVal) {
                        $embNum = $embIdx + 1;
                        $put("embellishment_feature[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#{$embNum}.value", $embVal);
                    }
                }

                return $cells;
            };

            if ($hasParent) {
                $pMain = $uniqueGlobalImgs[0] ?? '';
                $pCells = $buildCommonCells($rawTitle, $pMain, array_slice($uniqueGlobalImgs, 1));
                $putCell($pCells, 'contribution_sku#1.value', $parentSku);
                $putCell($pCells, 'parentage_level[marketplace_id=A21TJRUUN4KGV]#1.value', 'Parent');
                $putCell($pCells, 'variation_theme#1.name', $variationTheme);
                $putCell($pCells, 'skip_offer[marketplace_id=A21TJRUUN4KGV]#1.value', 'Yes');
                $putCell($pCells, 'amzn1.volt.ca.product_id_type', 'GTIN Exempt');
                $putCell($pCells, 'model_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $modelNameVal);
                if ($isBedsheet) {
                    $putCell(
                        $pCells,
                        'model_number[marketplace_id=A21TJRUUN4KGV]#1.value',
                        mb_substr($this->xmlSafeStr($prod['style_code'] ?? $parentSku), 0, 40, 'UTF-8')
                    );
                }
                $rowsToWrite[] = $pCells;
            }

            foreach (array_values($variants) as $vIdx => $var) {
                if (!is_array($var)) {
                    continue;
                }
                $sku = mb_substr($this->xmlSafeStr($var['sku'] ?? ('DS-AMZ-' . ($prod['id'] ?? 1) . '-' . $vIdx)), 0, 40, 'UTF-8');
                $sp = (float) ($var['price'] ?? 999);
                $mrp = max($sp, (float) ($var['mrp'] ?? round($sp * 1.4)));
                $stock = max(0, (int) round((float) ($var['stock'] ?? 10)));
                $wtGrams = max(50, (int) round((float) ($var['weight_kg'] ?? ($isBedsheet ? 0.85 : 0.25)) * 1000));

                $varImgs = is_array($var['images'] ?? null) && count($var['images']) > 0 ? $var['images'] : $uniqueGlobalImgs;
                $uniqueVarImgs = [];
                foreach ($varImgs as $u) {
                    if ($u && !in_array($u, $uniqueVarImgs, true)) {
                        $uniqueVarImgs[] = $u;
                    }
                }
                $vMain = $uniqueVarImgs[0] ?? ($uniqueGlobalImgs[0] ?? '');
                $vExtra = array_slice($uniqueVarImgs, 1);

                $rawColor = (string) ($var['brand_color'] ?? ($var['color'] ?? ($prod['color'] ?? 'Multicolor')));
                $rawSize = (string) ($var['raw_size'] ?? ($var['size'] ?? ($isBedsheet ? 'Double' : 'Free Size')));

                $bedsheetSetName = null;
                if ($isBedsheet) {
                    if (!empty($preppedBedsheetKeys[$vIdx])) {
                        [$amzColor, $amzSize, $bedsheetSetName] = $preppedBedsheetKeys[$vIdx];
                    } else {
                        $amzColor = $this->normalizeAmzBedsheetColor($rawColor);
                        $amzSize = $this->normalizeAmzBedsheetSize($rawSize, $rawTitle . ' ' . ($prod['dimensions'] ?? ''));
                    }
                    $suffixParts = [$amzSize];
                    if (!empty($var['brand_color']) && !in_array((string) $var['brand_color'], $suffixParts, true)) {
                        $suffixParts[] = (string) $var['brand_color'];
                    }
                    $childTitle = mb_substr(
                        $this->xmlSafeStr($hasParent ? ($rawTitle . ' (' . implode(', ', $suffixParts) . ')') : $rawTitle),
                        0,
                        200,
                        'UTF-8'
                    );
                } else {
                    $amzColorMap = $this->normalizeAmzSuitColorMap($rawColor);
                    $amzColorVal = mb_substr($this->xmlSafeStr($rawColor), 0, 50, 'UTF-8') ?: $amzColorMap;
                    $amzSizeVal = $this->normalizeAmzApparelSize($rawSize);
                    $childTitle = mb_substr(
                        $this->xmlSafeStr($hasParent ? "{$rawTitle} ({$amzColorVal}, {$rawSize})" : $rawTitle),
                        0,
                        200,
                        'UTF-8'
                    );
                }

                $cCells = $buildCommonCells($childTitle, $vMain, $vExtra);

                $putCell($cCells, 'contribution_sku#1.value', $sku);
                if ($hasParent) {
                    $putCell($cCells, 'parentage_level[marketplace_id=A21TJRUUN4KGV]#1.value', 'Child');
                    $putCell($cCells, 'child_parent_sku_relationship[marketplace_id=A21TJRUUN4KGV]#1.parent_sku', $parentSku);
                    $putCell($cCells, 'variation_theme#1.name', $variationTheme);
                }

                $partOrModel = mb_substr($this->xmlSafeStr($var['style_code'] ?? $sku), 0, 40, 'UTF-8');
                $putCell($cCells, 'skip_offer[marketplace_id=A21TJRUUN4KGV]#1.value', 'No');
                $putCell($cCells, 'amzn1.volt.ca.product_id_type', 'GTIN Exempt');
                $putCell($cCells, 'model_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $modelNameVal);
                if ($isBedsheet) {
                    $putCell($cCells, 'model_number[marketplace_id=A21TJRUUN4KGV]#1.value', $partOrModel);
                }
                $putCell($cCells, 'part_number[marketplace_id=A21TJRUUN4KGV]#1.value', $partOrModel);
                $putCell($cCells, 'condition_type[marketplace_id=A21TJRUUN4KGV]#1.value', 'New');
                $putCell($cCells, 'product_tax_code#1.value', $taxCode);
                $putCell($cCells, 'merchant_shipping_group[marketplace_id=A21TJRUUN4KGV]#1.value', $shippingTemplate);
                $putCell($cCells, 'fulfillment_availability#1.fulfillment_channel_code', 'Fulfillment by Merchant (Default)');
                $putCell($cCells, 'fulfillment_availability#1.quantity', $stock, true);
                $putCell($cCells, 'fulfillment_availability#1.lead_time_to_ship_max_days', 2, true);
                $putCell($cCells, 'purchasable_offer[marketplace_id=A21TJRUUN4KGV][audience=ALL]#1.our_price#1.schedule#1.value_with_tax', round($sp, 2), true);
                $putCell($cCells, 'purchasable_offer[marketplace_id=A21TJRUUN4KGV][audience=ALL]#1.maximum_retail_price#1.schedule#1.value_with_tax', round($mrp, 2), true);
                $putCell($cCells, 'unit_count[marketplace_id=A21TJRUUN4KGV]#1.value', 1, true);
                $putCell($cCells, 'unit_count[marketplace_id=A21TJRUUN4KGV]#1.type[language_tag=en_IN].value', 'Count');

                $putCell($cCells, 'item_weight[marketplace_id=A21TJRUUN4KGV]#1.value', $wtGrams, true);
                $putCell($cCells, 'item_weight[marketplace_id=A21TJRUUN4KGV]#1.unit', 'Grams');
                $putCell($cCells, 'item_package_weight[marketplace_id=A21TJRUUN4KGV]#1.value', $wtGrams, true);
                $putCell($cCells, 'item_package_weight[marketplace_id=A21TJRUUN4KGV]#1.unit', 'Grams');
                $putCell($cCells, 'item_package_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.value', $isBedsheet ? 32 : 30, true);
                $putCell($cCells, 'item_package_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit', 'Centimeters');
                $putCell($cCells, 'item_package_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.value', $isBedsheet ? 26 : 25, true);
                $putCell($cCells, 'item_package_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.unit', 'Centimeters');
                $putCell($cCells, 'item_package_dimensions[marketplace_id=A21TJRUUN4KGV]#1.height.value', $isBedsheet ? 6 : 4, true);
                $putCell($cCells, 'item_package_dimensions[marketplace_id=A21TJRUUN4KGV]#1.height.unit', 'Centimeters');

                if ($isBedsheet) {
                    [$wCm, $lCm] = $this->resolveBedsheetCm($attrs, $amzSize, (string) ($prod['dimensions'] ?? ''), $rawTitle);
                    $putCell($cCells, 'color[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $amzColor);
                    $putCell($cCells, 'size[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $amzSize);
                    if ($bedsheetNeedsSetName && $bedsheetSetName !== null && $bedsheetSetName !== '') {
                        $putCell($cCells, 'set_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $bedsheetSetName);
                    }
                    $putCell($cCells, 'item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.value', $lCm, true);
                    $putCell($cCells, 'item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit', 'Centimetres');
                    $putCell($cCells, 'item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.value', $wCm, true);
                    $putCell($cCells, 'item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.unit', 'Centimetres');
                    $putCell($cCells, 'item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.height.value', 2, true);
                    $putCell($cCells, 'item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.height.unit', 'Centimetres');
                    $putCell($cCells, 'flat_sheet_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.value', $lCm, true);
                    $putCell($cCells, 'flat_sheet_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit', 'Centimeters');
                    $putCell($cCells, 'flat_sheet_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.value', $wCm, true);
                    $putCell($cCells, 'flat_sheet_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.unit', 'Centimeters');
                    $putCell($cCells, 'pillowcase_width[marketplace_id=A21TJRUUN4KGV]#1.value', 46, true);
                    $putCell($cCells, 'pillowcase_width[marketplace_id=A21TJRUUN4KGV]#1.unit', 'Centimetres');
                    $putCell($cCells, 'pillowcase_length[marketplace_id=A21TJRUUN4KGV]#1.value', 69, true);
                    $putCell($cCells, 'pillowcase_length[marketplace_id=A21TJRUUN4KGV]#1.unit', 'Centimetres');
                } else {
                    $chestInches = $this->normalizeAmzChestSizeInches($rawSize, $attrs);
                    $putCell($cCells, 'color[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.standardized_values#1', $amzColorMap);
                    $putCell($cCells, 'color[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $amzColorVal);
                    if (!in_array($amzSizeVal, ['Free Size', 'One Size'], true)) {
                        $putCell($cCells, 'apparel_size[marketplace_id=A21TJRUUN4KGV]#1.size_system', 'IN');
                        $putCell($cCells, 'apparel_size[marketplace_id=A21TJRUUN4KGV]#1.size_class', 'Alpha');
                    }
                    $putCell($cCells, 'apparel_size[marketplace_id=A21TJRUUN4KGV]#1.size', $amzSizeVal);
                    $putCell($cCells, 'chest[marketplace_id=A21TJRUUN4KGV]#1.size#1.value', $chestInches, true);
                    $putCell($cCells, 'chest[marketplace_id=A21TJRUUN4KGV]#1.size#1.unit', 'Inches');
                    $putCell($cCells, 'item_length_description[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $lengthDescVal);
                    $putCell($cCells, 'design_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', $designNameVal);
                    $putCell($cCells, 'item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.value', 30, true);
                    $putCell($cCells, 'item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit', 'Centimetres');
                    $putCell($cCells, 'item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.value', 25, true);
                    $putCell($cCells, 'item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.unit', 'Centimetres');
                    $putCell($cCells, 'item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.height.value', 3, true);
                    $putCell($cCells, 'item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.height.unit', 'Centimetres');
                }

                $rowsToWrite[] = $cCells;
            }
        }

        $tplDom = $this->xmlHelper->loadWorksheetDom($wb, $templateTarget);
        $this->xmlHelper->writeWorksheetRows($tplDom, $rowsToWrite, $wb, 7, false, 0, $maxCol);
        $this->xmlHelper->save($xlsmPath, $wb, [$templateTarget => $tplDom]);
    }

    private function xmlSafeStr(mixed $val): string
    {
        return $this->xmlHelper->xmlSafeStr($val);
    }

    private function sanitizeAmazonTitle(string $title, int $maxRepeat = 2, int $limit = 200): string
    {
        $s = $this->xmlSafeStr($title);
        if ($s === '') {
            return '';
        }

        $tokens = explode(' ', $s);
        $counts = [];
        $kept = [];

        foreach ($tokens as $tok) {
            if ($tok === '') {
                continue;
            }
            preg_match_all('/[a-z0-9]+/', strtolower($tok), $matches);
            $subwords = array_values(array_filter($matches[0] ?? [], static fn (string $w): bool => strlen($w) >= 2));

            $shouldSkip = false;
            if (!empty($subwords)) {
                foreach ($subwords as $w) {
                    if (($counts[$w] ?? 0) >= $maxRepeat) {
                        $shouldSkip = true;
                        break;
                    }
                }
            }

            if ($shouldSkip) {
                $lastIdx = count($kept) - 1;
                if (str_ends_with($tok, ')') && $lastIdx >= 0 && !str_ends_with($kept[$lastIdx], ')')) {
                    $kept[$lastIdx] = rtrim($kept[$lastIdx], ' ,-') . ')';
                }
                continue;
            }

            foreach ($subwords as $w) {
                $counts[$w] = ($counts[$w] ?? 0) + 1;
            }
            $kept[] = $tok;
        }

        $out = implode(' ', $kept);
        $out = (string) preg_replace('/\b(with|and|for)\s+(?=[,.)]|$|\()/i', '', $out);
        $out = (string) preg_replace('/\s+([,.)])/', '$1', $out);
        $out = (string) preg_replace('/\(\s*,?\s*/', '(', $out);
        $out = (string) preg_replace('/\s*,\s*\)/', ')', $out);
        $out = (string) preg_replace('/\(\s*\)/', '', $out);
        $out = trim((string) preg_replace('/\s{2,}/', ' ', $out), ' ,-');

        return trim(mb_substr($out, 0, $limit, 'UTF-8'));
    }

    private function normalizeAmzSuitColorMap(string $rawColor): string
    {
        $allowed = [
            'Beige', 'Black', 'Blue', 'Bronze', 'Brown', 'Clear', 'Gold', 'Green',
            'Grey', 'Metallic', 'Multicolor', 'Off White', 'Orange', 'Pink',
            'Purple', 'Red', 'Silver', 'Turquoise', 'White', 'Yellow',
        ];
        $sl = strtolower(trim($rawColor));
        foreach ($allowed as $a) {
            if ($sl === strtolower($a)) {
                return $a;
            }
        }
        if (str_contains($sl, 'off white') || str_contains($sl, 'off-white') || str_contains($sl, 'cream') || str_contains($sl, 'ivory')) {
            return 'Off White';
        }
        if (str_contains($sl, 'gray') || str_contains($sl, 'grey')) {
            return 'Grey';
        }
        if (str_contains($sl, 'teal') || str_contains($sl, 'aqua') || str_contains($sl, 'turquoise')) {
            return 'Turquoise';
        }
        if (str_contains($sl, 'maroon') || str_contains($sl, 'rust') || str_contains($sl, 'wine') || str_contains($sl, 'red')) {
            return 'Red';
        }
        if (str_contains($sl, 'magenta') || str_contains($sl, 'peach') || str_contains($sl, 'rose') || str_contains($sl, 'pink')) {
            return 'Pink';
        }
        if (str_contains($sl, 'mustard') || str_contains($sl, 'lime') || str_contains($sl, 'yellow')) {
            return 'Yellow';
        }
        if (str_contains($sl, 'navy') || str_contains($sl, 'sky') || str_contains($sl, 'blue')) {
            return 'Blue';
        }
        if (str_contains($sl, 'mint') || str_contains($sl, 'olive') || str_contains($sl, 'green')) {
            return 'Green';
        }
        if (str_contains($sl, 'lavender') || str_contains($sl, 'violet') || str_contains($sl, 'purple')) {
            return 'Purple';
        }
        if (str_contains($sl, 'brown') || str_contains($sl, 'chocolate') || str_contains($sl, 'coffee')) {
            return 'Brown';
        }
        if (str_contains($sl, 'orange')) {
            return 'Orange';
        }
        if (str_contains($sl, 'black')) {
            return 'Black';
        }
        if (str_contains($sl, 'white')) {
            return 'White';
        }
        if (str_contains($sl, 'gold')) {
            return 'Gold';
        }
        if (str_contains($sl, 'silver')) {
            return 'Silver';
        }

        return 'Multicolor';
    }

    private function normalizeAmzBedsheetColor(string $rawColor): string
    {
        $allowed = [
            'Beige', 'Black', 'Blue', 'Brown', 'Cream', 'Gold', 'Gray', 'Green',
            'Multicolor', 'Orange', 'Peach', 'Pink', 'Purple', 'Red', 'Teal',
            'White', 'Yellow',
        ];
        $sl = strtolower(trim($rawColor));
        foreach ($allowed as $a) {
            if ($sl === strtolower($a)) {
                return $a;
            }
        }
        if (str_contains($sl, 'off white') || str_contains($sl, 'off-white') || str_contains($sl, 'cream') || str_contains($sl, 'ivory')) {
            return 'Cream';
        }
        if (str_contains($sl, 'grey') || str_contains($sl, 'gray')) {
            return 'Gray';
        }
        if (str_contains($sl, 'maroon') || str_contains($sl, 'red') || str_contains($sl, 'rust')) {
            return 'Red';
        }
        if (str_contains($sl, 'peach')) {
            return 'Peach';
        }
        if (str_contains($sl, 'pink')) {
            return 'Pink';
        }
        if (str_contains($sl, 'teal')) {
            return 'Teal';
        }
        if (str_contains($sl, 'blue') || str_contains($sl, 'navy')) {
            return 'Blue';
        }
        if (str_contains($sl, 'green')) {
            return 'Green';
        }
        if (str_contains($sl, 'yellow') || str_contains($sl, 'mustard')) {
            return 'Yellow';
        }
        if (str_contains($sl, 'purple')) {
            return 'Purple';
        }
        if (str_contains($sl, 'orange')) {
            return 'Orange';
        }
        if (str_contains($sl, 'brown')) {
            return 'Brown';
        }
        if (str_contains($sl, 'white')) {
            return 'White';
        }
        if (str_contains($sl, 'black')) {
            return 'Black';
        }

        return 'Multicolor';
    }

    private function normalizeAmzApparelSize(string $rawSize): string
    {
        $s = strtoupper((string) preg_replace('/\s+/', ' ', trim($rawSize)));
        $mapping = [
            'XS' => 'XS (x_s)',
            '2XS' => '2XS (2x_s)',
            'XXS' => '2XS (2x_s)',
            '3XS' => '3XS (3x_s)',
            'XXXS' => '3XS (3x_s)',
            'S' => 'S (s)',
            'SMALL' => 'S (s)',
            'M' => 'M (m)',
            'MEDIUM' => 'M (m)',
            'L' => 'L (l)',
            'LARGE' => 'L (l)',
            'XL' => 'XL',
            'XXL' => '2XL (2x_l)',
            'XXLL' => '2XL (2x_l)',
            '2XL' => '2XL (2x_l)',
            '3XL' => '3XL',
            'XXXL' => '3XL',
            '4XL' => '4XL',
            '5XL' => '5XL',
            'FREE SIZE' => 'Free Size',
            'FREE' => 'Free Size',
            'STANDARD' => 'Free Size',
            'ONE SIZE' => 'One Size',
        ];

        return $mapping[$s] ?? 'Free Size';
    }

    private function normalizeAmzBedsheetSize(string $rawSize, string $ctxText = ''): string
    {
        $ctx = strtolower("{$rawSize} {$ctxText}");
        if (str_contains($ctx, 'super king') || str_contains($ctx, '120') || (str_contains($ctx, '100') && str_contains($ctx, '108'))) {
            return 'Super King';
        }
        if (str_contains($ctx, 'king') || str_contains($ctx, '108x108') || str_contains($ctx, '108 x 108')) {
            return 'King (U.K. Standard)';
        }
        if (str_contains($ctx, 'queen')) {
            return 'Queen (U.K. Standard)';
        }
        if (str_contains($ctx, 'double') || str_contains($ctx, '90x108') || str_contains($ctx, '90 x 108') || str_contains($ctx, '90x100')) {
            return 'Double';
        }
        if (str_contains($ctx, 'single') || str_contains($ctx, '60x90')) {
            return 'Single';
        }
        if (str_contains($ctx, 'cot') || str_contains($ctx, 'crib')) {
            return 'Cot';
        }

        return 'Double';
    }

    private function normalizeAmzMaterial(string $rawMat, bool $isBedsheet = false): string
    {
        $sl = strtolower($rawMat);
        if (str_contains($sl, 'cotton blend') || str_contains($sl, 'blend')) {
            return 'Cotton Blend';
        }
        if (str_contains($sl, 'polycotton') || str_contains($sl, 'poly cotton')) {
            return 'Polycotton';
        }
        if (str_contains($sl, 'linen blend')) {
            return 'Linen Blend';
        }
        if (str_contains($sl, 'linen')) {
            return 'Linen';
        }
        if (str_contains($sl, 'rayon')) {
            return 'Rayon';
        }
        if (str_contains($sl, 'silk blend') && !$isBedsheet) {
            return 'Silk Blend';
        }
        if (str_contains($sl, 'art silk') && !$isBedsheet) {
            return 'Art Silk';
        }
        if (str_contains($sl, 'silk')) {
            return 'Silk';
        }
        if (str_contains($sl, 'polyester')) {
            return 'Polyester';
        }
        if (str_contains($sl, 'microfib') && $isBedsheet) {
            return 'Microfibre';
        }
        if (str_contains($sl, 'wool')) {
            return 'Wool';
        }

        return 'Cotton';
    }

    private function normalizeAmzFabricType(string $materialVal): string
    {
        $m = $materialVal !== '' ? $materialVal : 'Cotton';
        if ($m === 'Polycotton') {
            return '60% Cotton, 40% Polyester';
        }
        if ($m === 'Cotton Blend') {
            return '80% Cotton, 20% Polyester';
        }

        return "100% {$m}";
    }

    private function normalizeAmzPattern(string $rawPat, bool $isBedsheet = false): string
    {
        $sl = strtolower($rawPat);
        if (str_contains($sl, 'solid') || str_contains($sl, 'plain')) {
            return 'Solid';
        }
        if (str_contains($sl, 'floral') || str_contains($sl, 'flower') || str_contains($sl, 'phool') || str_contains($sl, 'gulmohar') || str_contains($sl, 'gulnaar')) {
            return 'Floral';
        }
        if (str_contains($sl, 'paisley')) {
            return 'Paisley';
        }
        if (str_contains($sl, 'geometric') || str_contains($sl, 'mandala')) {
            return 'Geometric';
        }
        if (str_contains($sl, 'chevron') || str_contains($sl, 'zig')) {
            return 'Chevron';
        }
        if (str_contains($sl, 'check')) {
            return 'Checkered';
        }
        if (str_contains($sl, 'strip') || str_contains($sl, 'lining')) {
            return 'Striped';
        }
        if (str_contains($sl, 'polka')) {
            return 'Polka Dots';
        }
        if (str_contains($sl, 'animal') || str_contains($sl, 'elephant') || str_contains($sl, 'gajraj') || str_contains($sl, 'peacock')) {
            return 'Animal Print';
        }
        if (str_contains($sl, 'leaf') && $isBedsheet) {
            return 'Leaf';
        }
        if (str_contains($sl, 'abstract') && $isBedsheet) {
            return 'Abstract';
        }
        if (str_contains($sl, 'ikat') && $isBedsheet) {
            return 'Ikat';
        }

        return 'Floral';
    }

    /**
     * @param  array<string, string>  $attrs
     */
    private function normalizeAmzSuitStyle(array $attrs, string $titleText): string
    {
        $ctx = strtolower(($attrs['style'] ?? '') . ' ' . $titleText);
        $mapping = [
            'anarkali' => 'Anarkali',
            'angrakha' => 'Angrakha',
            'a-line' => 'A-Line',
            'aline' => 'A-Line',
            'sharara' => 'Sharara',
            'gharara' => 'Gharara',
            'palazzo' => 'Palazzo',
            'patiala' => 'Patiala',
            'empire' => 'Empire',
            'pleated' => 'Pleated',
            'asymmetric' => 'Asymmetric',
            'tiered' => 'Layered and Tiered',
        ];
        foreach ($mapping as $needle => $val) {
            if (str_contains($ctx, $needle)) {
                return $val;
            }
        }

        return 'Regular';
    }

    /**
     * @param  array<string, string>  $attrs
     */
    private function normalizeAmzBottomStyle(array $attrs, string $titleText): string
    {
        $ctx = strtolower(($attrs['bottom type'] ?? '') . ' ' . $titleText);
        $mapping = [
            'palazzo' => 'Palazzo',
            'plazzo' => 'Palazzo',
            'sharara' => 'Sharara',
            'churidar' => 'Churidar',
            'patiala' => 'Patiala',
            'dhoti' => 'Dhoti',
            'skirt' => 'Skirt',
            'straight' => 'Straight',
        ];
        foreach ($mapping as $needle => $val) {
            if (str_contains($ctx, $needle)) {
                return $val;
            }
        }

        return 'Pants';
    }

    /**
     * @param  array<string, string>  $attrs
     */
    private function normalizeAmzLengthDesc(array $attrs, string $titleText): string
    {
        $ctx = strtolower(($attrs['kurta length'] ?? '') . ' ' . ($attrs['length'] ?? '') . ' ' . $titleText);
        if (str_contains($ctx, 'floor')) {
            return 'Floor Length';
        }
        if (str_contains($ctx, 'ankle') || str_contains($ctx, 'anarkali') || str_contains($ctx, 'gown')) {
            return 'Ankle Length';
        }
        if (str_contains($ctx, 'full length')) {
            return 'Full Length';
        }
        if (str_contains($ctx, 'knee')) {
            return 'Knee Length';
        }
        if (str_contains($ctx, 'mid-thigh') || str_contains($ctx, 'mid thigh')) {
            return 'Mid-thigh';
        }
        if (str_contains($ctx, 'waist length')) {
            return 'Waist Length';
        }
        if (str_contains($ctx, 'short kurta') || str_contains($ctx, 'short kurti')) {
            return 'Short Length';
        }

        return 'Calf Length';
    }

    /**
     * @param  array<string, string>  $attrs
     */
    private function normalizeAmzDesignName(array $attrs, string $titleText): string
    {
        $ctx = strtolower(($attrs['craft / print'] ?? '') . ' ' . ($attrs['work'] ?? '') . ' ' . ($attrs['pattern'] ?? '') . ' ' . $titleText);
        if (str_contains($ctx, 'embroid') || str_contains($ctx, 'chikan') || str_contains($ctx, 'mirror')) {
            return 'Embroidered';
        }
        if (str_contains($ctx, 'embellish') || str_contains($ctx, 'sequin') || str_contains($ctx, 'zari') || str_contains($ctx, 'gota') || str_contains($ctx, 'handwork')) {
            return 'Embellished';
        }
        if (str_contains($ctx, 'woven') || str_contains($ctx, 'jacquard') || str_contains($ctx, 'banarasi')) {
            return 'Woven';
        }
        if (str_contains($ctx, 'solid') || str_contains($ctx, 'plain')) {
            return 'Solid';
        }

        return 'Printed';
    }

    private function normalizeAmzCare(string $rawCare): string
    {
        $sl = strtolower($rawCare);
        if (str_contains($sl, 'dry clean')) {
            return 'Dry Clean Only';
        }
        if (str_contains($sl, 'machine') && !str_contains($sl, 'hand')) {
            return 'Machine Wash';
        }

        return 'Hand Wash Only';
    }

    /**
     * @param  array<string, string>  $attrs
     */
    private function normalizeAmzSleeveLength(array $attrs, string $titleText): string
    {
        $ctx = strtolower(
            ($attrs['sleeve length description'] ?? '') . ' ' .
            ($attrs['sleeves'] ?? '') . ' ' .
            ($attrs['sleeve length'] ?? '') . ' ' .
            ($attrs['sleeve styling'] ?? '') . ' ' .
            $titleText
        );
        if (str_contains($ctx, 'sleeveless') || str_contains($ctx, 'no sleeve') || str_contains($ctx, 'strap')) {
            return 'Sleeveless';
        }
        if (str_contains($ctx, 'short sleeve') || str_contains($ctx, 'cap sleeve')) {
            return 'Short Sleeve';
        }
        if (str_contains($ctx, 'half sleeve') || str_contains($ctx, 'elbow')) {
            return 'Half Sleeve';
        }
        if (str_contains($ctx, 'bracelet')) {
            return 'Bracelet Sleeve';
        }
        if (str_contains($ctx, 'long sleeve') || str_contains($ctx, 'full sleeve') || str_contains($ctx, 'churidar sleeve')) {
            return 'Long Sleeve';
        }

        return '3/4 Sleeve';
    }

    /**
     * @param  array<string, string>  $attrs
     */
    private function normalizeAmzSleeveType(array $attrs, string $titleText): string
    {
        $ctx = strtolower(
            ($attrs['sleeve type'] ?? '') . ' ' .
            ($attrs['sleeve styling'] ?? '') . ' ' .
            ($attrs['sleeves'] ?? '') . ' ' .
            $titleText
        );
        $mapping = [
            'balloon' => 'Balloon Sleeve',
            'batwing' => 'Batwing Sleeve',
            'kaftan' => 'Batwing Sleeve',
            'bell' => 'Bell Sleeve',
            'bishop' => 'Bishop Sleeve',
            'butterfly' => 'Butterfly Sleeve',
            'cap sleeve' => 'Cap Sleeve',
            'cape' => 'Cape Sleeve',
            'cold shoulder' => 'Cold Shoulder Sleeve',
            'cold-shoulder' => 'Cold Shoulder Sleeve',
            'dolman' => 'Dolman Sleeve',
            'flutter' => 'Flutter Sleeve',
            'flare' => 'Bell Sleeve',
            'gather' => 'Gathered Sleeve',
            'kimono' => 'Kimono Sleeve',
            'lantern' => 'Lantern Sleeve',
            'puff' => 'Puff Sleeve',
            'raglan' => 'Raglan Sleeve',
            'ruffle' => 'Ruffle Sleeve',
            'frill' => 'Ruffle Sleeve',
            'split' => 'Split Sleeve',
            'tulip' => 'Tulip Sleeve',
            'cuff' => 'Cuff Sleeve',
        ];
        foreach ($mapping as $needle => $val) {
            if (str_contains($ctx, $needle)) {
                return $val;
            }
        }

        return 'Cuff Sleeve';
    }

    /**
     * @param  array<string, string>  $attrs
     */
    private function normalizeAmzNeckStyle(array $attrs, string $titleText): string
    {
        $ctx = strtolower(($attrs['neck style'] ?? '') . ' ' . ($attrs['neckline'] ?? '') . ' ' . $titleText);
        $mapping = [
            'asymmetric' => 'Asymmetric Neck',
            'angrakha' => 'Asymmetric Neck',
            'boat' => 'Boat Neck',
            'cowl' => 'Cowl Neck',
            'halter' => 'Halter Neck',
            'high neck' => 'High Neck',
            'mandarin' => 'High Neck',
            'stand collar' => 'High Neck',
            'chinese collar' => 'High Neck',
            'collar' => 'Notch Neck',
            'jewel' => 'Jewel Neck',
            'keyhole' => 'Keyhole Neck',
            'leaf' => 'Leaf Neck',
            'paan' => 'Leaf Neck',
            'notch' => 'Notch Neck',
            'off shoulder' => 'Off Shoulder Neck',
            'one shoulder' => 'One Shoulder Neck',
            'plunging' => 'Plunging Neck',
            'scallop' => 'Scallop Neck',
            'scoop' => 'Scoop Neck',
            'split' => 'Split Neck',
            'square' => 'Square Neck',
            'sweetheart' => 'Sweetheart Neck',
            'u neck' => 'U Neck',
            'u-neck' => 'U Neck',
            'v neck' => 'V Neck',
            'v-neck' => 'V Neck',
            'crew' => 'Crew Neck',
            'round' => 'Crew Neck',
        ];
        foreach ($mapping as $needle => $val) {
            if (str_contains($ctx, $needle)) {
                return $val;
            }
        }

        return 'Crew Neck';
    }

    /**
     * @param  array<string, string>  $attrs
     * @return array<int, string>
     */
    private function normalizeAmzEmbellishmentFeatures(array $attrs, string $titleText): array
    {
        $ctx = strtolower(
            ($attrs['embellishment feature'] ?? '') . ' ' .
            ($attrs['ornamentation'] ?? '') . ' ' .
            ($attrs['craft / print'] ?? '') . ' ' .
            ($attrs['pattern'] ?? '') . ' ' .
            ($attrs['work'] ?? '') . ' ' .
            $titleText
        );
        $mapping = [
            'mirror' => 'Mirror Work',
            'sequin' => 'Sequin',
            'sitara' => 'Sequin',
            'lace' => 'Lace',
            'crochet' => 'Lace',
            'gota' => 'Lace',
            'bead' => 'Bead',
            'pearl' => 'Bead',
            'moti' => 'Bead',
            'tassel' => 'Tassel',
            'latkan' => 'Tassel',
            'rhinestone' => 'Rhinestone',
            'kundan' => 'Rhinestone',
            'stone' => 'Rhinestone',
            'glitter' => 'Glitter',
            'zari' => 'Glitter',
            'fringe' => 'Fringe',
            'bow' => 'Bow',
            'piping' => 'Piping',
        ];
        $found = [];
        foreach ($mapping as $needle => $val) {
            if (str_contains($ctx, $needle) && !in_array($val, $found, true)) {
                $found[] = $val;
            }
            if (count($found) >= 2) {
                break;
            }
        }

        return $found ?: ['Piping'];
    }

    /**
     * @param  array<string, string>  $attrs
     */
    private function normalizeAmzNumberOfPacks(array $attrs, string $titleText): int
    {
        $rawPacks = trim((string) ($attrs['number of packs'] ?? ''));
        if (preg_match('/(\d+)/', $rawPacks, $m)) {
            $n = (int) $m[1];
            if ($n >= 1 && $n <= 100) {
                return $n;
            }
        }
        if (preg_match('/\bpack\s+of\s+(\d+)\b/i', $titleText, $mTitle)) {
            $n = (int) $mTitle[1];
            if ($n >= 1 && $n <= 100) {
                return $n;
            }
        }

        return 1;
    }

    /**
     * @param  array<string, string>  $attrs
     */
    private function normalizeAmzChestSizeInches(string $rawSize, array $attrs): int|float
    {
        $s = strtoupper((string) preg_replace('/\s+/', ' ', trim($rawSize)));
        $sizeMap = [
            '3XS' => 30, 'XXXS' => 30,
            '2XS' => 32, 'XXS' => 32,
            'XS' => 34,
            'S' => 36, 'SMALL' => 36,
            'M' => 38, 'MEDIUM' => 38,
            'L' => 40, 'LARGE' => 40,
            'XL' => 42,
            '2XL' => 44, 'XXL' => 44, 'XXLL' => 44,
            '3XL' => 46, 'XXXL' => 46,
            '4XL' => 48,
            '5XL' => 50,
        ];
        if (isset($sizeMap[$s])) {
            return $sizeMap[$s];
        }
        $rawChest = trim((string) ($attrs['chest size'] ?? ''));
        if (preg_match('/(\d{2}(?:\.\d+)?)/', $rawChest, $m)) {
            $val = (float) $m[1];
            if ($val >= 24 && $val <= 70) {
                return fmod($val, 1.0) === 0.0 ? (int) $val : $val;
            }
        }

        return 40;
    }

    /**
     * @param  array<string, string>  $attrs
     * @return array{0: int, 1: int}
     */
    private function resolveBedsheetCm(array $attrs, string $sizeLabel, string ...$sources): array
    {
        foreach ($sources as $src) {
            if ($src === '') {
                continue;
            }
            if (preg_match('/(\d{2,3})\s*[x×*]\s*(\d{2,3})/u', $src, $m)) {
                $a = (int) $m[1];
                $b = (int) $m[2];
                if ($a >= 40 && $a <= 150 && $b >= 50 && $b <= 150) {
                    return [(int) round($a * 2.54), (int) round($b * 2.54)];
                }
                if ($a > 120 && $b > 140) {
                    return [$a, $b];
                }
            }
        }

        $defaults = [
            'Single' => [152, 229],
            'Double' => [229, 254],
            'Queen (U.K. Standard)' => [229, 254],
            'King (U.K. Standard)' => [254, 274],
            'Super King' => [274, 274],
            'Cot' => [110, 140],
        ];

        return $defaults[$sizeLabel] ?? [229, 254];
    }

    /**
     * @param  array<int, mixed>|string|null  $keyFeatures
     * @param  array<int, string>  $fallbackList
     * @return array<int, string>
     */
    private function extractBullets(array|string|null $keyFeatures, string $desc, array $fallbackList): array
    {
        $bullets = [];
        $rawText = is_array($keyFeatures)
            ? implode("\n", array_map(static fn ($x): string => is_scalar($x) ? (string) $x : '', $keyFeatures))
            : (string) ($keyFeatures ?? '');

        if ($rawText !== '') {
            $parts = preg_split('/\s*::\s*|\r?\n/', $rawText) ?: [];
            foreach ($parts as $part) {
                $clean = $this->xmlSafeStr($part);
                if ($clean !== '' && mb_strlen($clean, 'UTF-8') >= 6) {
                    $bullets[] = mb_substr($clean, 0, 480, 'UTF-8');
                }
            }
        }
        if (count($bullets) < 3 && $desc !== '') {
            $sents = preg_split('/(?<=[.!?])\s+/', $this->xmlSafeStr($desc)) ?: [];
            foreach ($sents as $sent) {
                $s = trim($sent);
                if (mb_strlen($s, 'UTF-8') >= 20 && !in_array($s, $bullets, true)) {
                    $bullets[] = mb_substr($s, 0, 480, 'UTF-8');
                }
                if (count($bullets) >= 5) {
                    break;
                }
            }
        }
        foreach ($fallbackList as $fb) {
            if (count($bullets) >= 5) {
                break;
            }
            if (!in_array($fb, $bullets, true)) {
                $bullets[] = $fb;
            }
        }

        return array_slice($bullets, 0, 5);
    }

    /**
     * @param  array<int, mixed>|string|null  $rawKw
     */
    private function sanitizeGenericKeyword(array|string|null $rawKw, string $fallbackKw): string
    {
        $rawText = is_array($rawKw)
            ? implode(' ', array_map(static fn ($x): string => is_scalar($x) ? (string) $x : '', $rawKw))
            : (string) ($rawKw ?? '');
        $base = trim($rawText) !== '' ? $rawText : $fallbackKw;
        $s = $this->xmlSafeStr(str_replace(['::', ','], ' ', $base));
        $s = trim((string) preg_replace('/\s+/', ' ', $s));

        if (strlen($s) <= 240) {
            return $s;
        }

        $cut = mb_strcut($s, 0, 240, 'UTF-8');
        $lastSpace = strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace > 0) {
            return substr($cut, 0, $lastSpace);
        }

        return $cut !== '' ? $cut : mb_substr($s, 0, 200, 'UTF-8');
    }
}
