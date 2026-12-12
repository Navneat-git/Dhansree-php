<?php

declare(strict_types=1);

namespace App\Services\Marketplace;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\MarketplaceTemplate;
use App\Models\MarketplaceTemplateColumn;
use App\Models\Product;
use App\Models\ProductMarketplaceValue;
use App\Models\ProductVariant;
use App\Models\StoreSettings;
use App\Models\VariantMarketplaceValue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MarketplaceListingService
{
    /**
     * Ensure default built-in templates exist.
     */
    public function ensureStandardTemplates(): void
    {
        if (MarketplaceTemplate::count() === 0) {
            DB::transaction(function () {
            // 1. Meesho Template
            $meesho = MarketplaceTemplate::create([
                'platform' => 'MEESHO',
                'name' => 'Meesho Kurtis & Ethnic Sets',
                'file_name' => 'meesho_kurtis_template.xlsx',
                'sheet_name' => 'Listing Data',
                'version' => 1,
            ]);

            $meeshoColumns = [
                ['position' => 0, 'ref' => 'A', 'label' => 'Product ID / SKU', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'SKU'],
                ['position' => 1, 'ref' => 'B', 'label' => 'Product Name / Title', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'TITLE'],
                ['position' => 2, 'ref' => 'C', 'label' => 'Style Code / Parent SKU', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'STYLE_CODE'],
                ['position' => 3, 'ref' => 'D', 'label' => 'Color', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'COLOR'],
                ['position' => 4, 'ref' => 'E', 'label' => 'Size', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'SIZE'],
                ['position' => 5, 'ref' => 'F', 'label' => 'Selling Price (₹)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'PRICE_RUPEES'],
                ['position' => 6, 'ref' => 'G', 'label' => 'MRP (₹)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'MRP_RUPEES'],
                ['position' => 7, 'ref' => 'H', 'label' => 'Inventory / Stock Quantity', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'STOCK'],
                ['position' => 8, 'ref' => 'I', 'label' => 'GST (%)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'PRODUCT', 'source' => 'GST_PERCENT'],
                ['position' => 9, 'ref' => 'J', 'label' => 'HSN Code', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'HSN'],
                ['position' => 10, 'ref' => 'K', 'label' => 'Weight (Grams)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'WEIGHT_GRAMS'],
                ['position' => 11, 'ref' => 'L', 'label' => 'Front Image URL', 'need' => 'REQUIRED', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_1'],
                ['position' => 12, 'ref' => 'M', 'label' => 'Back Image URL', 'need' => 'RECOMMENDED', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_2'],
                ['position' => 13, 'ref' => 'N', 'label' => 'Side / Angle Image URL', 'need' => 'OPTIONAL', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_3'],
                ['position' => 14, 'ref' => 'O', 'label' => 'Detail Image URL', 'need' => 'OPTIONAL', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_4'],
                ['position' => 15, 'ref' => 'P', 'label' => 'Fabric', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'FABRIC'],
                ['position' => 16, 'ref' => 'Q', 'label' => 'Wash Care', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'WASH_CARE'],
                ['position' => 17, 'ref' => 'R', 'label' => 'Country of Origin', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'COUNTRY_OF_ORIGIN', 'fixed_value' => 'India'],
                ['position' => 18, 'ref' => 'S', 'label' => 'Package Contents', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'PACKAGE_CONTENTS'],
                ['position' => 19, 'ref' => 'T', 'label' => 'Brand', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'BRAND', 'fixed_value' => 'Dhansree'],
            ];

            foreach ($meeshoColumns as $col) {
                MarketplaceTemplateColumn::create(array_merge($col, ['template_id' => $meesho->id]));
            }

            // 2. Flipkart Template
            $flipkart = MarketplaceTemplate::create([
                'platform' => 'FLIPKART',
                'name' => 'Flipkart Kurtas & Ethnic Sets',
                'file_name' => 'flipkart_apparel_template.xlsx',
                'sheet_name' => 'Price_and_Stock',
                'version' => 1,
            ]);

            $flipkartColumns = [
                ['position' => 0, 'ref' => 'A', 'label' => 'Seller SKU ID', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'SKU'],
                ['position' => 1, 'ref' => 'B', 'label' => 'Brand', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'BRAND', 'fixed_value' => 'Dhansree'],
                ['position' => 2, 'ref' => 'C', 'label' => 'Title', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'TITLE'],
                ['position' => 3, 'ref' => 'D', 'label' => 'Style Code', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'STYLE_CODE'],
                ['position' => 4, 'ref' => 'E', 'label' => 'Color', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'COLOR'],
                ['position' => 5, 'ref' => 'F', 'label' => 'Size', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'SIZE'],
                ['position' => 6, 'ref' => 'G', 'label' => 'Listing Price (₹)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'PRICE_RUPEES'],
                ['position' => 7, 'ref' => 'H', 'label' => 'MRP (₹)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'MRP_RUPEES'],
                ['position' => 8, 'ref' => 'I', 'label' => 'Stock Quantity', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'STOCK'],
                ['position' => 9, 'ref' => 'J', 'label' => 'HSN Code', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'HSN'],
                ['position' => 10, 'ref' => 'K', 'label' => 'Weight (KG)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'WEIGHT_KG'],
                ['position' => 11, 'ref' => 'L', 'label' => 'Main Image URL', 'need' => 'REQUIRED', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_1'],
                ['position' => 12, 'ref' => 'M', 'label' => 'Other Image URL 1', 'need' => 'RECOMMENDED', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_2'],
                ['position' => 13, 'ref' => 'N', 'label' => 'Other Image URL 2', 'need' => 'OPTIONAL', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_3'],
                ['position' => 14, 'ref' => 'O', 'label' => 'Fabric', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'FABRIC'],
                ['position' => 15, 'ref' => 'P', 'label' => 'Occasion', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'OCCASION', 'fixed_value' => 'Festive & Party'],
                ['position' => 16, 'ref' => 'Q', 'label' => 'Ideal For', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'IDEAL_FOR', 'fixed_value' => 'Women'],
                ['position' => 17, 'ref' => 'R', 'label' => 'Pack Of', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'PACK_OF', 'fixed_value' => '1'],
            ];

            foreach ($flipkartColumns as $col) {
                MarketplaceTemplateColumn::create(array_merge($col, ['template_id' => $flipkart->id]));
            }

            // 3. Amazon Template
            $amazon = MarketplaceTemplate::create([
                'platform' => 'AMAZON',
                'name' => 'Amazon India Apparel & Kurtas',
                'file_name' => 'amazon_in_clothing_template.xlsx',
                'sheet_name' => 'Template',
                'version' => 1,
            ]);

            $amazonColumns = [
                ['position' => 0, 'ref' => 'A', 'label' => 'SKU', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'SKU'],
                ['position' => 1, 'ref' => 'B', 'label' => 'Product Name / Title', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'TITLE'],
                ['position' => 2, 'ref' => 'C', 'label' => 'Parent SKU (Style Code)', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'STYLE_CODE'],
                ['position' => 3, 'ref' => 'D', 'label' => 'Variation Theme', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'VARIATION_THEME', 'fixed_value' => 'SizeColor'],
                ['position' => 4, 'ref' => 'E', 'label' => 'Color', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'COLOR'],
                ['position' => 5, 'ref' => 'F', 'label' => 'Size', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'SIZE'],
                ['position' => 6, 'ref' => 'G', 'label' => 'Standard Price (₹)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'PRICE_RUPEES'],
                ['position' => 7, 'ref' => 'H', 'label' => 'List Price / MRP (₹)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'MRP_RUPEES'],
                ['position' => 8, 'ref' => 'I', 'label' => 'Quantity / Stock', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'STOCK'],
                ['position' => 9, 'ref' => 'J', 'label' => 'Main Image URL', 'need' => 'REQUIRED', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_1'],
                ['position' => 10, 'ref' => 'K', 'label' => 'Other Image URL 1', 'need' => 'RECOMMENDED', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_2'],
                ['position' => 11, 'ref' => 'L', 'label' => 'Other Image URL 2', 'need' => 'OPTIONAL', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_3'],
                ['position' => 12, 'ref' => 'M', 'label' => 'Material Type', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'FABRIC'],
                ['position' => 13, 'ref' => 'N', 'label' => 'Country / Region of Origin', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'COUNTRY_OF_ORIGIN', 'fixed_value' => 'India'],
                ['position' => 14, 'ref' => 'O', 'label' => 'HSN Code', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'HSN'],
                ['position' => 15, 'ref' => 'P', 'label' => 'Department', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'DEPARTMENT', 'fixed_value' => 'Women'],
                ['position' => 16, 'ref' => 'Q', 'label' => 'Item Type Keyword', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'KEYWORD', 'fixed_value' => 'kurtas'],
            ];

            foreach ($amazonColumns as $col) {
                MarketplaceTemplateColumn::create(array_merge($col, ['template_id' => $amazon->id]));
            }

            // 4. Myntra Template
            $myntra = MarketplaceTemplate::create([
                'platform' => 'MYNTRA',
                'name' => 'Myntra Ethnic Wear Catalog',
                'file_name' => 'myntra_catalog_template.xlsx',
                'sheet_name' => 'Catalog',
                'version' => 1,
            ]);

            $myntraColumns = [
                ['position' => 0, 'ref' => 'A', 'label' => 'Seller SKU', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'SKU'],
                ['position' => 1, 'ref' => 'B', 'label' => 'Brand', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'BRAND', 'fixed_value' => 'Dhansree'],
                ['position' => 2, 'ref' => 'C', 'label' => 'Product Name', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'TITLE'],
                ['position' => 3, 'ref' => 'D', 'label' => 'Style Code', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'STYLE_CODE'],
                ['position' => 4, 'ref' => 'E', 'label' => 'Primary Color', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'COLOR'],
                ['position' => 5, 'ref' => 'F', 'label' => 'Size', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'SIZE'],
                ['position' => 6, 'ref' => 'G', 'label' => 'Selling Price (₹)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'PRICE_RUPEES'],
                ['position' => 7, 'ref' => 'H', 'label' => 'MRP (₹)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'MRP_RUPEES'],
                ['position' => 8, 'ref' => 'I', 'label' => 'Inventory', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'STOCK'],
                ['position' => 9, 'ref' => 'J', 'label' => 'Front Image', 'need' => 'REQUIRED', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_1'],
                ['position' => 10, 'ref' => 'K', 'label' => 'Back Image', 'need' => 'RECOMMENDED', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_2'],
                ['position' => 11, 'ref' => 'L', 'label' => 'Fabric', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'FABRIC'],
                ['position' => 12, 'ref' => 'M', 'label' => 'Country of Origin', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'COUNTRY_OF_ORIGIN', 'fixed_value' => 'India'],
            ];

            foreach ($myntraColumns as $col) {
                MarketplaceTemplateColumn::create(array_merge($col, ['template_id' => $myntra->id]));
            }

            // 5. Ajio Template
            $ajio = MarketplaceTemplate::create([
                'platform' => 'AJIO',
                'name' => 'Ajio B2C Catalog Template',
                'file_name' => 'ajio_b2c_template.xlsx',
                'sheet_name' => 'Sheet1',
                'version' => 1,
            ]);

            $ajioColumns = [
                ['position' => 0, 'ref' => 'A', 'label' => 'Merchant SKU', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'SKU'],
                ['position' => 1, 'ref' => 'B', 'label' => 'Brand', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'BRAND', 'fixed_value' => 'Dhansree'],
                ['position' => 2, 'ref' => 'C', 'label' => 'Product Name', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'TITLE'],
                ['position' => 3, 'ref' => 'D', 'label' => 'Style Code', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'STYLE_CODE'],
                ['position' => 4, 'ref' => 'E', 'label' => 'Color', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'COLOR'],
                ['position' => 5, 'ref' => 'F', 'label' => 'Size', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'SIZE'],
                ['position' => 6, 'ref' => 'G', 'label' => 'Offer Price', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'PRICE_RUPEES'],
                ['position' => 7, 'ref' => 'H', 'label' => 'MRP', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'MRP_RUPEES'],
                ['position' => 8, 'ref' => 'I', 'label' => 'Inventory Count', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'STOCK'],
                ['position' => 9, 'ref' => 'J', 'label' => 'Image 1 URL', 'need' => 'REQUIRED', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_1'],
                ['position' => 10, 'ref' => 'K', 'label' => 'Image 2 URL', 'need' => 'RECOMMENDED', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_2'],
                ['position' => 11, 'ref' => 'L', 'label' => 'HSN', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'HSN'],
            ];

            foreach ($ajioColumns as $col) {
                MarketplaceTemplateColumn::create(array_merge($col, ['template_id' => $ajio->id]));
            }
            });
        }

        $this->syncStandardMarketplaceTemplates();
    }

    /**
     * Non-destructively ensure Meesho Bedsheets template and additional Meesho/Flipkart/Amazon columns exist.
     */
    private function syncStandardMarketplaceTemplates(): void
    {
        $meeshoKurti = MarketplaceTemplate::where('platform', 'MEESHO')
            ->where('name', 'like', '%Kurti%')
            ->first();

        if ($meeshoKurti) {
            $this->appendMissingColumns($meeshoKurti, [
                ['ref' => 'U', 'label' => 'Wrong/Defective Returns Price (₹)', 'need' => 'RECOMMENDED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'DEFECTIVE_PRICE_RUPEES'],
                ['ref' => 'V', 'label' => 'Generic Name', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'GENERIC_NAME', 'fixed_value' => 'Kurti With Dupatta & Bottomwear'],
                ['ref' => 'W', 'label' => 'Net Quantity (N)', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'NET_QUANTITY', 'fixed_value' => 'Single'],
                ['ref' => 'X', 'label' => 'Bottom Type', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'BOTTOM_TYPE', 'fixed_value' => 'Salwar'],
                ['ref' => 'Y', 'label' => 'Fit/ Shape', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'FIT_SHAPE', 'fixed_value' => 'Straight'],
                ['ref' => 'Z', 'label' => 'Length', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'KURTA_LENGTH', 'fixed_value' => 'Calf Length'],
                ['ref' => 'AA', 'label' => 'Neck', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'NECKLINE', 'fixed_value' => 'Round'],
                ['ref' => 'AB', 'label' => 'Print or Pattern Type', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'PATTERN', 'fixed_value' => 'Ethnic Motif'],
                ['ref' => 'AC', 'label' => 'Sleeve Length', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'SLEEVES', 'fixed_value' => 'Three-Quarter Sleeves'],
                ['ref' => 'AD', 'label' => 'Stitch Type', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'STITCH_TYPE', 'fixed_value' => 'Stitched'],
                ['ref' => 'AE', 'label' => 'Occasion', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'OCCASION', 'fixed_value' => 'Festive'],
                ['ref' => 'AF', 'label' => 'Ornamentation / Work', 'need' => 'OPTIONAL', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'ORNAMENTATION'],
                ['ref' => 'AG', 'label' => 'Product Description', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'DESCRIPTION'],
                ['ref' => 'AH', 'label' => 'Manufacturer / Packer / Importer', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'MANUFACTURER_DETAILS'],
            ]);
        }

        $meeshoBedsheet = MarketplaceTemplate::firstOrCreate(
            ['platform' => 'MEESHO', 'name' => 'Meesho Bedsheets (12776)'],
            [
                'file_name' => 'bedsheets_meesho.xlsx',
                'sheet_name' => 'Bedsheets-Fill this',
                'version' => 1,
            ]
        );

        $this->appendMissingColumns($meeshoBedsheet, [
            ['ref' => 'A', 'label' => 'Product ID / SKU', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'SKU'],
            ['ref' => 'B', 'label' => 'Product Name / Title', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'TITLE'],
            ['ref' => 'C', 'label' => 'Style Code / Group ID', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'STYLE_CODE'],
            ['ref' => 'D', 'label' => 'Color', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'COLOR'],
            ['ref' => 'E', 'label' => 'Bedsheet Size / Variation', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'VARIANT', 'source' => 'SIZE'],
            ['ref' => 'F', 'label' => 'Selling Price (₹)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'PRICE_RUPEES'],
            ['ref' => 'G', 'label' => 'Wrong/Defective Returns Price (₹)', 'need' => 'RECOMMENDED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'DEFECTIVE_PRICE_RUPEES'],
            ['ref' => 'H', 'label' => 'MRP (₹)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'MRP_RUPEES'],
            ['ref' => 'I', 'label' => 'Inventory', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'STOCK'],
            ['ref' => 'J', 'label' => 'GST (%)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'PRODUCT', 'source' => 'GST_PERCENT'],
            ['ref' => 'K', 'label' => 'HSN ID', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'HSN', 'fixed_value' => '6304'],
            ['ref' => 'L', 'label' => 'Net Weight (Grams)', 'need' => 'REQUIRED', 'kind' => 'NUMBER', 'scope' => 'VARIANT', 'source' => 'WEIGHT_GRAMS'],
            ['ref' => 'M', 'label' => 'Image 1 (Front)', 'need' => 'REQUIRED', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_1'],
            ['ref' => 'N', 'label' => 'Image 2', 'need' => 'RECOMMENDED', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_2'],
            ['ref' => 'O', 'label' => 'Image 3', 'need' => 'OPTIONAL', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_3'],
            ['ref' => 'P', 'label' => 'Image 4', 'need' => 'OPTIONAL', 'kind' => 'URL', 'scope' => 'PRODUCT', 'source' => 'IMAGE_4'],
            ['ref' => 'Q', 'label' => 'Fabric', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'FABRIC'],
            ['ref' => 'R', 'label' => 'Type (Flat / Fitted)', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'BEDSHEET_TYPE', 'fixed_value' => 'Flat Sheets'],
            ['ref' => 'S', 'label' => 'Dimensions (inches)', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'BEDSHEET_DIMENSIONS'],
            ['ref' => 'T', 'label' => 'Thread Count', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'THREAD_COUNT'],
            ['ref' => 'U', 'label' => 'No. Of Pillow Covers', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'PILLOW_COVERS', 'fixed_value' => '2'],
            ['ref' => 'V', 'label' => 'Print or Pattern Type', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'PATTERN', 'fixed_value' => 'Floral'],
            ['ref' => 'W', 'label' => 'Care Instructions', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'WASH_CARE'],
            ['ref' => 'X', 'label' => 'Generic Name', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'GENERIC_NAME', 'fixed_value' => 'Bedsheets'],
            ['ref' => 'Y', 'label' => 'Net Quantity (N)', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'NET_QUANTITY', 'fixed_value' => '1'],
            ['ref' => 'Z', 'label' => 'Country of Origin', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'COUNTRY_OF_ORIGIN', 'fixed_value' => 'India'],
            ['ref' => 'AA', 'label' => 'Brand Name', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'BRAND', 'fixed_value' => 'Dhansree'],
            ['ref' => 'AB', 'label' => 'Product Description', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'DESCRIPTION'],
            ['ref' => 'AC', 'label' => 'Manufacturer / Packer / Importer', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'MANUFACTURER_DETAILS'],
        ]);

        $flipkart = MarketplaceTemplate::where('platform', 'FLIPKART')->first();
        if ($flipkart) {
            $this->appendMissingColumns($flipkart, [
                ['ref' => 'S', 'label' => 'Pattern', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'PATTERN'],
                ['ref' => 'T', 'label' => 'Neck', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'NECKLINE'],
                ['ref' => 'U', 'label' => 'Sleeve Length', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'SLEEVES'],
                ['ref' => 'V', 'label' => 'Description', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'DESCRIPTION'],
                ['ref' => 'W', 'label' => 'Search Keywords', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'KEYWORDS'],
                ['ref' => 'X', 'label' => 'Key Features', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'KEY_FEATURES'],
                ['ref' => 'Y', 'label' => 'Wash Care', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'WASH_CARE'],
                ['ref' => 'Z', 'label' => 'Country of Origin', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'COUNTRY_OF_ORIGIN', 'fixed_value' => 'India'],
            ]);
        }

        $amazon = MarketplaceTemplate::where('platform', 'AMAZON')->first();
        if ($amazon) {
            $this->appendMissingColumns($amazon, [
                ['ref' => 'R', 'label' => 'Brand Name', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'BRAND', 'fixed_value' => 'Dhansree'],
                ['ref' => 'S', 'label' => 'Product Description', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'DESCRIPTION'],
                ['ref' => 'T', 'label' => 'Bullet Points / Key Features', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'KEY_FEATURES'],
                ['ref' => 'U', 'label' => 'Search Terms / Keywords', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'KEYWORDS'],
                ['ref' => 'V', 'label' => 'Care Instructions', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'WASH_CARE'],
                ['ref' => 'W', 'label' => 'Package Contents', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'PACKAGE_CONTENTS'],
                ['ref' => 'X', 'label' => 'Generic Name', 'need' => 'RECOMMENDED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'GENERIC_NAME'],
                ['ref' => 'Y', 'label' => 'Manufacturer', 'need' => 'REQUIRED', 'kind' => 'TEXT', 'scope' => 'PRODUCT', 'source' => 'MANUFACTURER_NAME', 'fixed_value' => 'Dhansree'],
            ]);
        }
    }

    /**
     * Append missing columns to a template without reordering existing columns.
     *
     * @param array<int, array<string, mixed>> $columns
     */
    private function appendMissingColumns(MarketplaceTemplate $template, array $columns): void
    {
        $maxPosition = (int) ($template->columns()->max('position') ?? -1);
        $nextPos = $maxPosition + 1;

        foreach ($columns as $col) {
            $exists = MarketplaceTemplateColumn::where('template_id', $template->id)
                ->where('label', $col['label'])
                ->exists();
            if ($exists) {
                continue;
            }
            MarketplaceTemplateColumn::create(array_merge([
                'template_id' => $template->id,
                'position' => $nextPos++,
            ], $col));
        }
    }

    /**
     * Get all active marketplace templates.
     */
    public function getTemplates(): Collection
    {
        $this->ensureStandardTemplates();
        return MarketplaceTemplate::withCount('marketplaceTemplateColumns')
            ->orderBy('id')
            ->get();
    }

    /**
     * Resolve listing rows for a template and filter.
     */
    public function resolveListing(int $templateId, array $filters = []): array
    {
        $this->ensureStandardTemplates();

        $template = MarketplaceTemplate::with('columns')->findOrFail($templateId);
        $columns = $template->columns;

        $storeSettings = StoreSettings::current();
        $siteUrl = rtrim((string) config('app.url', 'https://dhansree.com'), '/');

        // Query active products matching filters
        $query = Product::with([
            'category',
            'productAttributes',
            'variants' => fn($q) => $q->whereNull('archived_at')->orderBy('position')->with(['optionValues', 'inventoryLevels']),
            'options' => fn($q) => $q->orderBy('position')->with(['values']),
            'images' => fn($q) => $q->orderBy('position')->with(['productImageVariants', 'productImageOptionValues']),
        ])->where('status', '!=', ProductStatus::ARCHIVED);

        if (!empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if (!empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                  ->orWhere('slug', 'like', "%{$term}%")
                  ->orWhereHas('variants', fn($vq) => $vq->where('sku', 'like', "%{$term}%"));
            });
        }

        $products = $query->orderBy('name')->get();

        // Eager load custom marketplace values
        $productIds = $products->pluck('id')->all();
        $variantIds = $products->flatMap->variants->pluck('id')->all();
        $colIds = $columns->pluck('id')->all();

        $customProductValues = ProductMarketplaceValue::whereIn('product_id', $productIds)
            ->whereIn('column_id', $colIds)
            ->get()
            ->groupBy('product_id');

        $customVariantValues = VariantMarketplaceValue::whereIn('variant_id', $variantIds)
            ->whereIn('column_id', $colIds)
            ->get()
            ->groupBy('variant_id');

        $rows = [];
        $totalVariantsCount = 0;
        $readyVariantsCount = 0;
        $isBedsheetTemplate = str_contains(strtolower($template->name), 'bedsheet');
        $sellerName = trim((string) ($storeSettings->store_name ?: 'Dhansree'));
        $sellerAddr = trim((string) ($storeSettings->address_line1 ?: 'C-197 Murlipura Scheme, Jaipur, Rajasthan'));
        $sellerPin = trim((string) ($storeSettings->postal_code ?: '302039'));
        $manufacturerDetails = trim($sellerName . ', ' . $sellerAddr . (str_contains($sellerAddr, $sellerPin) ? '' : ', ' . $sellerPin));

        foreach ($products as $product) {
            $prodCustoms = $customProductValues->get($product->id)?->keyBy('column_id') ?? collect();

            // Extract attributes (from AI generator / product specs editor)
            $specs = $product->productAttributes->keyBy(fn($a) => strtolower(trim((string) $a->label)));
            $attrVal = static fn(string ...$keys): ?string => collect($keys)
                ->map(fn($k) => $specs->get(strtolower($k))?->value)
                ->first(fn($v) => $v !== null && trim((string) $v) !== '');

            $fabric = $attrVal('fabric') ?? 'Cotton';
            $care = $attrVal('wash care', 'care instructions') ?? ($isBedsheetTemplate ? 'Hand and Machine Wash' : 'Hand Wash Separately');
            $origin = $attrVal('country of origin') ?? 'India';
            $packageContents = $attrVal('package contents', 'set includes') ?? ($product->name . ' Set');
            $cleanDesc = trim((string) html_entity_decode(strip_tags(str_replace(
                ['<br>', '<br/>', '<br />', '</p>', '</li>'],
                ["\n", "\n", "\n", "\n", "\n"],
                (string) ($product->description ?: $product->short_description ?: $product->name)
            ))));
            $cleanDesc = preg_replace("/\n{3,}/", "\n\n", $cleanDesc) ?? $cleanDesc;

            $colorOption = $product->options->first(fn($o) => in_array(strtolower($o->name), ['color', 'colour']));
            $sizeOption = $product->options->first(fn($o) => in_array(strtolower($o->name), ['size']));

            $styleCode = $product->variants->first()?->sku
                ? preg_replace('/-[A-Z0-9]+$/', '', $product->variants->first()->sku)
                : strtoupper(Str::slug($product->name, ''));

            foreach ($product->variants as $variant) {
                $totalVariantsCount++;
                $varCustoms = $customVariantValues->get($variant->id)?->keyBy('column_id') ?? collect();

                // Color & size
                $color = $colorOption ? ($variant->optionValues->firstWhere('option_id', $colorOption->id)?->value ?? '') : '';
                $size = $sizeOption ? ($variant->optionValues->firstWhere('option_id', $sizeOption->id)?->value ?? '') : $variant->display_option_label;
                if (!$color && $product->variants->count() === 1) {
                    $color = $attrVal('color') ?? 'Standard';
                }

                // Images: prioritize images pinned to this variant or color
                $matchedImages = $product->images->filter(function ($img) use ($variant, $colorOption) {
                    if ($img->productImageVariants->contains('variant_id', $variant->id)) {
                        return true;
                    }
                    if ($colorOption) {
                        $cVal = $variant->optionValues->firstWhere('option_id', $colorOption->id);
                        if ($cVal && $img->productImageOptionValues->contains('option_value_id', $cVal->id)) {
                            return true;
                        }
                    }
                    return false;
                })->values();

                if ($matchedImages->isEmpty()) {
                    $matchedImages = $product->images;
                }

                $cells = [];
                $isReady = true;
                $missingFields = [];
                $spRupees = round($variant->price_rupees, 2);
                $returnDiscount = $isBedsheetTemplate ? 16 : 36;
                $defectiveRupees = $spRupees > ($returnDiscount + 50)
                    ? max(1, round($spRupees - $returnDiscount, 0))
                    : max(1, round($spRupees * 0.95, 0));

                foreach ($columns as $column) {
                    // Check manual override
                    $val = '';
                    if ($column->scope === 'VARIANT') {
                        $val = $varCustoms->get($column->id)?->value ?? '';
                    } else {
                        $val = $prodCustoms->get($column->id)?->value ?? '';
                    }

                    if ($val === '') {
                        $val = match ($column->source) {
                            'SKU' => $variant->sku,
                            'TITLE' => $product->name,
                            'STYLE_CODE' => $styleCode,
                            'BRAND' => $product->brand ?: ($column->fixed_value ?: 'Dhansree'),
                            'COLOR' => $color,
                            'SIZE' => $size,
                            'PRICE_RUPEES' => (string) $spRupees,
                            'DEFECTIVE_PRICE_RUPEES' => (string) $defectiveRupees,
                            'MRP_RUPEES' => (string) round($variant->mrp_rupees ?: $variant->price_rupees, 2),
                            'STOCK' => (string) max(0, $variant->inventoryLevels->sum('on_hand') - $variant->inventoryLevels->sum('reserved')),
                            'GST_PERCENT' => (string) (($product->gst_rate_bps ?? $storeSettings->default_gst_rate_bps ?? 500) / 100),
                            'HSN' => $product->hsn_code ?: ($column->fixed_value ?: ($isBedsheetTemplate ? '6304' : '6204')),
                            'WEIGHT_GRAMS' => (string) ($variant->weight_grams ?? ($isBedsheetTemplate ? 850 : 350)),
                            'WEIGHT_KG' => number_format(($variant->weight_grams ?? ($isBedsheetTemplate ? 850 : 350)) / 1000, 2),
                            'IMAGE_1' => $this->absoluteImageUrl($matchedImages->get(0)?->url ?? $product->primary_image_url, $siteUrl),
                            'IMAGE_2' => $this->absoluteImageUrl($matchedImages->get(1)?->url ?? $product->images->get(1)?->url, $siteUrl),
                            'IMAGE_3' => $this->absoluteImageUrl($matchedImages->get(2)?->url ?? $product->images->get(2)?->url, $siteUrl),
                            'IMAGE_4' => $this->absoluteImageUrl($matchedImages->get(3)?->url ?? $product->images->get(3)?->url, $siteUrl),
                            'FABRIC' => $fabric,
                            'WASH_CARE' => $care,
                            'COUNTRY_OF_ORIGIN' => $origin,
                            'PACKAGE_CONTENTS' => $packageContents,
                            'DESCRIPTION' => $cleanDesc,
                            'GENERIC_NAME' => $attrVal('generic name') ?? ($column->fixed_value ?: ($isBedsheetTemplate ? 'Bedsheets' : 'Kurti With Dupatta & Bottomwear')),
                            'NET_QUANTITY' => $attrVal('net quantity') ?? ($column->fixed_value ?: ($isBedsheetTemplate ? '1' : 'Single')),
                            'BOTTOM_TYPE' => $attrVal('bottom type') ?? ($column->fixed_value ?: 'Salwar'),
                            'FIT_SHAPE' => $attrVal('style') ?? ($column->fixed_value ?: 'Straight'),
                            'KURTA_LENGTH' => $attrVal('kurta length') ?? ($column->fixed_value ?: 'Calf Length'),
                            'NECKLINE' => $attrVal('neckline') ?? ($column->fixed_value ?: 'Round'),
                            'PATTERN' => $attrVal('pattern', 'craft / print') ?? ($column->fixed_value ?: ($isBedsheetTemplate ? 'Floral' : 'Ethnic Motif')),
                            'SLEEVES' => $attrVal('sleeves') ?? ($column->fixed_value ?: 'Three-Quarter Sleeves'),
                            'STITCH_TYPE' => $attrVal('stitch type') ?? ($column->fixed_value ?: 'Stitched'),
                            'ORNAMENTATION' => $attrVal('ornamentation') ?? ($column->fixed_value ?? ''),
                            'BEDSHEET_TYPE' => $attrVal('bedsheet type') ?? ($column->fixed_value ?: 'Flat Sheets'),
                            'BEDSHEET_DIMENSIONS' => $attrVal('dimensions (inches)', 'bedsheet size') ?? ($column->fixed_value ?: ''),
                            'THREAD_COUNT' => $attrVal('thread count') ?? ($column->fixed_value ?: '180'),
                            'PILLOW_COVERS' => $attrVal('pillow covers') ?? ($column->fixed_value ?: '2'),
                            'KEYWORDS' => $attrVal('search keywords') ?? ($column->fixed_value ?: ''),
                            'KEY_FEATURES' => $attrVal('key features') ?? ($column->fixed_value ?: ''),
                            'MANUFACTURER_NAME' => $sellerName,
                            'MANUFACTURER_DETAILS' => $manufacturerDetails,
                            'VARIATION_THEME' => 'SizeColor',
                            'OCCASION' => $attrVal('occasion') ?? ($column->fixed_value ?: 'Festive'),
                            'IDEAL_FOR' => $attrVal('ideal for') ?? ($column->fixed_value ?: 'Women'),
                            'PACK_OF' => $column->fixed_value ?: '1',
                            'DEPARTMENT' => $attrVal('ideal for') ?? ($column->fixed_value ?: 'Women'),
                            'KEYWORD' => $attrVal('search keywords') ?? ($column->fixed_value ?: 'kurtas'),
                            default => $column->fixed_value ?? '',
                        };
                    }

                    if ($column->need === 'REQUIRED' && trim((string) $val) === '') {
                        $isReady = false;
                        $missingFields[] = $column->label;
                    }

                    $cells[] = $val;
                }

                if ($isReady) {
                    $readyVariantsCount++;
                }

                $rows[] = [
                    'variant_id' => $variant->id,
                    'product_id' => $product->id,
                    'sku' => $variant->sku,
                    'product_name' => $product->name,
                    'color' => $color,
                    'size' => $size,
                    'cells' => $cells,
                    'is_ready' => $isReady,
                    'missing' => $missingFields,
                ];
            }
        }

        return [
            'template' => $template,
            'columns' => $columns,
            'rows' => $rows,
            'total_rows' => count($rows),
            'ready_count' => $readyVariantsCount,
            'total_count' => $totalVariantsCount,
        ];
    }

    /**
     * Generate CSV content for download.
     */
    public function generateCsv(int $templateId, array $filters = []): string
    {
        $listing = $this->resolveListing($templateId, $filters);
        $columns = $listing['columns'];
        $rows = $listing['rows'];

        $fp = fopen('php://memory', 'r+');
        // UTF-8 BOM so Excel opens Hindi/English characters cleanly
        fprintf($fp, chr(0xEF) . chr(0xBB) . chr(0xBF));

        // Header row
        $headers = $columns->pluck('label')->all();
        fputcsv($fp, $headers);

        // Data rows
        foreach ($rows as $row) {
            fputcsv($fp, $row['cells']);
        }

        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return (string) $csv;
    }

    /**
     * Generate Tab-Separated Text for one-click copy to Excel/Sheets.
     */
    public function generateTsv(int $templateId, array $filters = []): string
    {
        $listing = $this->resolveListing($templateId, $filters);
        $columns = $listing['columns'];
        $rows = $listing['rows'];

        $lines = [];
        $lines[] = implode("\t", $columns->pluck('label')->map(fn($l) => str_replace(["\t", "\n", "\r"], ' ', $l))->all());

        foreach ($rows as $row) {
            $lines[] = implode("\t", array_map(fn($c) => str_replace(["\t", "\n", "\r"], ' ', (string) $c), $row['cells']));
        }

        return implode("\n", $lines);
    }

    /**
     * Resolve absolute JPEG-compatible image URL for external marketplace crawlers (Meesho, Flipkart, Amazon).
     */
    public static function marketplaceImageUrl(?string $url, string $siteUrl = 'https://dhansree.com'): string
    {
        if (empty($url)) {
            return '';
        }

        $cleanSite = rtrim($siteUrl, '/');
        if (str_contains($cleanSite, 'localhost') || str_contains($cleanSite, '127.0.0.1')) {
            $cleanSite = 'https://dhansree.com';
        }

        $resolved = trim($url);
        if (!str_starts_with($resolved, 'http://') && !str_starts_with($resolved, 'https://')) {
            $resolved = $cleanSite . '/' . ltrim($resolved, '/');
        } else {
            $host = strtolower((string) (parse_url($resolved, PHP_URL_HOST) ?? ''));
            $path = (string) (parse_url($resolved, PHP_URL_PATH) ?? '');
            if ($host === 'localhost' || $host === '127.0.0.1' || (str_contains($host, 'assets.dhansree.com') && str_starts_with($path, '/media/'))) {
                $resolved = $cleanSite . $path;
            }
        }

        // Convert .webp/.png to .jpeg served dynamically by our /media/{path} converter route
        return (string) preg_replace('/\.(webp|png)(\?.*)?$/i', '.jpeg$2', $resolved);
    }

    /**
     * Resolve absolute image URL for marketplaces to fetch.
     */
    private function absoluteImageUrl(?string $url, string $siteUrl): string
    {
        return self::marketplaceImageUrl($url, $siteUrl);
    }
}
