#!/usr/bin/env python3
import sys
import os
import json
import tempfile
import subprocess
import openpyxl


def convert_to_xlsx(src_path, out_dir):
    ext = os.path.splitext(src_path)[1].lower()
    if ext == '.xlsx':
        return src_path
    subprocess.run(
        ['soffice', '--headless', '--convert-to', 'xlsx', '--outdir', out_dir, src_path],
        check=True,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
    )
    base = os.path.splitext(os.path.basename(src_path))[0] + '.xlsx'
    return os.path.join(out_dir, base)


def parse_flipkart_listings(excel_path):
    if not os.path.exists(excel_path):
        raise FileNotFoundError(f'File not found: {excel_path}')

    with tempfile.TemporaryDirectory() as td:
        xlsx_path = convert_to_xlsx(excel_path, td)
        wb = openpyxl.load_workbook(xlsx_path, data_only=True)

        ws = None
        for name in wb.sheetnames:
            nl = name.lower()
            if 'dropdown' in nl or 'summary' in nl or 'instruction' in nl or 'help' in nl:
                continue
            sheet = wb[name]
            if sheet.max_row >= 2:
                ws = sheet
                break
        if ws is None:
            ws = wb[wb.sheetnames[0]]

        headers = {}
        for c in range(1, ws.max_column + 1):
            val = ws.cell(1, c).value
            if val is not None and str(val).strip():
                headers[str(val).strip().lower()] = c

        def col_for(*candidates):
            for cand in candidates:
                cl = cand.lower()
                if cl in headers:
                    return headers[cl]
            for cand in candidates:
                cl = cand.lower()
                for h_txt, c_idx in headers.items():
                    if cl in h_txt:
                        return c_idx
            return None

        c_title = col_for('Product Title', 'Title', 'Model Name')
        c_sku = col_for('Seller SKU Id', 'Seller SKU ID', 'SKU')
        c_subcat = col_for('Sub-category', 'Subcategory', 'Vertical')
        c_fsn = col_for('Flipkart Serial Number', 'FSN')
        c_lid = col_for('Listing ID')
        c_status = col_for('Listing Status', 'Status')
        c_mrp = col_for('MRP')
        c_sp = col_for('Your Selling Price', 'Selling Price')
        c_stock = col_for('System Stock count', 'Stock')
        c_weight = col_for('Package Weight - Weight of the package in Kgs', 'Package Weight', 'Weight')
        c_hsn = col_for('Harmonized System Nomenclature - HSN', 'HSN')

        if c_sku is None:
            raise ValueError('Could not locate Seller SKU Id column in uploaded Flipkart file.')

        rows = []
        for r in range(2, ws.max_row + 1):
            sku_val = ws.cell(r, c_sku).value
            title_val = ws.cell(r, c_title).value if c_title else None
            if sku_val is None or str(sku_val).strip() == '':
                continue
            sku_str = str(sku_val).strip()
            title_str = str(title_val or '').strip()
            # Skip template header / help description row
            if (
                sku_str.lower() in ('seller sku id', 'seller sku', 'sku', 'your identifier for a product')
                or title_str.lower() in ('product title', 'title of your product as on flipkart.com')
            ):
                continue

            def cell_val(c_idx):
                if c_idx is None:
                    return None
                return ws.cell(r, c_idx).value

            status_str = str(cell_val(c_status) or 'ACTIVE').strip()
            if status_str.lower() in ('listing status', 'status of your product'):
                continue

            rows.append({
                'title': title_str,
                'sku': sku_str,
                'sub_category': str(cell_val(c_subcat) or '').strip(),
                'fsn': str(cell_val(c_fsn) or '').strip(),
                'listing_id': str(cell_val(c_lid) or '').strip(),
                'listing_status': status_str,
                'mrp': cell_val(c_mrp),
                'selling_price': cell_val(c_sp),
                'stock': cell_val(c_stock),
                'weight_kg': cell_val(c_weight),
                'hsn': str(cell_val(c_hsn) or '').strip(),
            })

        return {'rows': rows}


if __name__ == '__main__':
    if len(sys.argv) < 2:
        print('Usage: parse_flipkart_listings.py <file.xls>', file=sys.stderr)
        sys.exit(1)
    result = parse_flipkart_listings(sys.argv[1])
    print(json.dumps(result, ensure_ascii=False))
