#!/usr/bin/env python3
import sys
import os
import re
import json
import zipfile
import tempfile
import subprocess
import xml.etree.ElementTree as ET


NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'
NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'


def convert_to_xlsx(src_path, out_dir):
    ext = os.path.splitext(src_path)[1].lower()
    if ext == '.xlsx':
        return src_path
    profile_dir = tempfile.mkdtemp(prefix='lo_parse_')
    try:
        subprocess.run(
            [
                'soffice',
                f'-env:UserInstallation=file://{profile_dir}',
                '--headless',
                '--convert-to',
                'xlsx',
                '--outdir',
                out_dir,
                src_path,
            ],
            check=True,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
        )
    finally:
        import shutil
        shutil.rmtree(profile_dir, ignore_errors=True)
    base = os.path.splitext(os.path.basename(src_path))[0] + '.xlsx'
    return os.path.join(out_dir, base)


def col_letters_to_index(ref):
    m = re.match(r'^([A-Z]+)', ref or '')
    if not m:
        return 0
    idx = 0
    for ch in m.group(1):
        idx = idx * 26 + (ord(ch) - ord('A') + 1)
    return idx


def read_xlsx_rows(xlsx_path):
    with zipfile.ZipFile(xlsx_path, 'r') as zf:
        shared_strings = []
        if 'xl/sharedStrings.xml' in zf.namelist():
            root = ET.fromstring(zf.read('xl/sharedStrings.xml'))
            for si in root.findall(f'{{{NS_MAIN}}}si'):
                parts = [t.text or '' for t in si.iter(f'{{{NS_MAIN}}}t')]
                shared_strings.append(''.join(parts))

        wb_root = ET.fromstring(zf.read('xl/workbook.xml'))
        rels_root = ET.fromstring(zf.read('xl/_rels/workbook.xml.rels'))
        rel_map = {}
        for rel in rels_root:
            rid = rel.attrib.get('Id')
            target = rel.attrib.get('Target', '')
            if target.startswith('/'):
                target = target.lstrip('/')
            elif not target.startswith('xl/'):
                target = 'xl/' + target
            rel_map[rid] = target

        sheets = []
        for sh in wb_root.findall(f'.//{{{NS_MAIN}}}sheet'):
            name = sh.attrib.get('name', '')
            rid = sh.attrib.get(f'{{{NS_REL}}}id')
            target = rel_map.get(rid)
            if target and target in zf.namelist():
                sheets.append((name, target))

        chosen_target = None
        for name, target in sheets:
            nl = name.lower()
            if 'dropdown' in nl or 'summary' in nl or 'instruction' in nl or 'help' in nl:
                continue
            chosen_target = target
            break
        if chosen_target is None and sheets:
            chosen_target = sheets[0][1]
        if chosen_target is None:
            return []

        ws_root = ET.fromstring(zf.read(chosen_target))
        rows_out = []
        for row_el in ws_root.findall(f'.//{{{NS_MAIN}}}row'):
            row_dict = {}
            max_c = 0
            for cell_el in row_el.findall(f'{{{NS_MAIN}}}c'):
                c_idx = col_letters_to_index(cell_el.attrib.get('r', ''))
                if c_idx <= 0:
                    c_idx = max_c + 1
                max_c = max(max_c, c_idx)
                ctype = cell_el.attrib.get('t', '')
                val = None
                if ctype == 'inlineStr':
                    is_el = cell_el.find(f'{{{NS_MAIN}}}is')
                    if is_el is not None:
                        val = ''.join(t.text or '' for t in is_el.iter(f'{{{NS_MAIN}}}t'))
                else:
                    v_el = cell_el.find(f'{{{NS_MAIN}}}v')
                    if v_el is not None and v_el.text is not None:
                        raw = v_el.text
                        if ctype == 's':
                            s_idx = int(raw)
                            val = shared_strings[s_idx] if 0 <= s_idx < len(shared_strings) else raw
                        elif ctype in ('str', 'b', 'e'):
                            val = raw
                        else:
                            try:
                                num = float(raw)
                                val = int(num) if num.is_integer() else num
                            except ValueError:
                                val = raw
                row_dict[c_idx] = val
            rows_out.append(row_dict)
        return rows_out


def parse_flipkart_listings(excel_path):
    if not os.path.exists(excel_path):
        raise FileNotFoundError(f'File not found: {excel_path}')

    with tempfile.TemporaryDirectory() as td:
        xlsx_path = convert_to_xlsx(excel_path, td)
        raw_rows = read_xlsx_rows(xlsx_path)

        if not raw_rows:
            return {'rows': []}

        header_row = raw_rows[0]
        headers = {}
        for c_idx, val in header_row.items():
            if val is not None and str(val).strip():
                headers[str(val).strip().lower()] = c_idx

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
        for row_dict in raw_rows[1:]:
            sku_val = row_dict.get(c_sku)
            title_val = row_dict.get(c_title) if c_title else None
            if sku_val is None or str(sku_val).strip() == '':
                continue
            sku_str = str(sku_val).strip()
            title_str = str(title_val or '').strip()
            if (
                sku_str.lower() in ('seller sku id', 'seller sku', 'sku', 'your identifier for a product')
                or title_str.lower() in ('product title', 'title of your product as on flipkart.com')
            ):
                continue

            status_str = str((row_dict.get(c_status) if c_status else None) or 'ACTIVE').strip()
            if status_str.lower() in ('listing status', 'status of your product'):
                continue

            rows.append({
                'title': title_str,
                'sku': sku_str,
                'sub_category': str((row_dict.get(c_subcat) if c_subcat else None) or '').strip(),
                'fsn': str((row_dict.get(c_fsn) if c_fsn else None) or '').strip(),
                'listing_id': str((row_dict.get(c_lid) if c_lid else None) or '').strip(),
                'listing_status': status_str,
                'mrp': row_dict.get(c_mrp) if c_mrp else None,
                'selling_price': row_dict.get(c_sp) if c_sp else None,
                'stock': row_dict.get(c_stock) if c_stock else None,
                'weight_kg': row_dict.get(c_weight) if c_weight else None,
                'hsn': str((row_dict.get(c_hsn) if c_hsn else None) or '').strip(),
            })

        return {'rows': rows}


if __name__ == '__main__':
    if len(sys.argv) < 2:
        print('Usage: parse_flipkart_listings.py <file.xls>', file=sys.stderr)
        sys.exit(1)
    result = parse_flipkart_listings(sys.argv[1])
    print(json.dumps(result, ensure_ascii=False))
