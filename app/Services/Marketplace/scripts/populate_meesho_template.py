#!/usr/bin/env python3
import json
import os
import re
import shutil
import subprocess
import sys
import time
import uno
from com.sun.star.beans import PropertyValue


KURTI_SIZE_CHART = {
    'XXS': {'bust': '32', 'waist': '26', 'shoulder': '13.5', 'top_len': '42', 'bottom_len': '37', 'bottom_waist': '26', 'dupatta_len': '2.25'},
    'XS': {'bust': '34', 'waist': '28', 'shoulder': '14', 'top_len': '43', 'bottom_len': '38', 'bottom_waist': '28', 'dupatta_len': '2.25'},
    'S': {'bust': '36', 'waist': '30', 'shoulder': '14.5', 'top_len': '44', 'bottom_len': '38', 'bottom_waist': '30', 'dupatta_len': '2.25'},
    'M': {'bust': '38', 'waist': '32', 'shoulder': '15', 'top_len': '44', 'bottom_len': '39', 'bottom_waist': '32', 'dupatta_len': '2.25'},
    'L': {'bust': '40', 'waist': '34', 'shoulder': '15.5', 'top_len': '45', 'bottom_len': '39', 'bottom_waist': '34', 'dupatta_len': '2.25'},
    'XL': {'bust': '42', 'waist': '36', 'shoulder': '16', 'top_len': '45', 'bottom_len': '40', 'bottom_waist': '36', 'dupatta_len': '2.25'},
    'XXL': {'bust': '44', 'waist': '38', 'shoulder': '16.5', 'top_len': '46', 'bottom_len': '40', 'bottom_waist': '38', 'dupatta_len': '2.25'},
    'XXXL': {'bust': '46', 'waist': '40', 'shoulder': '17', 'top_len': '46', 'bottom_len': '40', 'bottom_waist': '40', 'dupatta_len': '2.25'},
    '3XL': {'bust': '46', 'waist': '40', 'shoulder': '17', 'top_len': '46', 'bottom_len': '40', 'bottom_waist': '40', 'dupatta_len': '2.25'},
    '4XL': {'bust': '48', 'waist': '42', 'shoulder': '17.5', 'top_len': '46', 'bottom_len': '41', 'bottom_waist': '42', 'dupatta_len': '2.25'},
    'FREE SIZE': {'bust': '40', 'waist': '34', 'shoulder': '15', 'top_len': '44', 'bottom_len': '39', 'bottom_waist': '34', 'dupatta_len': '2.25'},
}

COLOR_SYNONYMS = {
    'rani': 'Pink', 'rani pink': 'Pink', 'baby pink': 'Pink', 'rose': 'Pink', 'magenta': 'Pink',
    'crimson': 'Red', 'wine': 'Maroon', 'burgundy': 'Maroon',
    'indigo': 'Navy Blue', 'royal blue': 'Blue', 'sky blue': 'Aqua Blue', 'dark blue': 'Navy Blue',
    'haldi': 'Yellow', 'haldi yellow': 'Yellow', 'lemon': 'Lemon Yellow',
    'off white': 'Cream', 'off-white': 'Cream', 'ivory': 'Cream',
    'lavender': 'Lavendar', 'lilac': 'Purple', 'violet': 'Purple',
    'gray': 'Grey', 'charcoal': 'Grey', 'silver grey': 'Grey',
    'sea green': 'Mint Green', 'pista': 'Mint Green', 'emerald': 'Green', 'mehndi': 'Olive',
}

FABRIC_SYNONYMS = {
    'pure cotton': 'Cotton', '100% cotton': 'Cotton', '60x60 cotton': 'Cotton', 'cotton 60x60': 'Cotton',
    'jaipuri cotton': 'Cotton', 'cambric cotton': 'Cotton Cambric', 'malmal': 'Mulmul',
    'muslin': 'Kora Muslin', 'cotton mulmul': 'Mulmul', 'rayon': 'Viscose Rayon',
    'poly cotton': 'Polycotton', 'poly-cotton': 'Polycotton', 'glaze cotton': 'Glace Cotton',
    'linen cotton': 'Cotton Linen', 'silk cotton': 'Cotton Silk', 'silk blend': 'Art Silk',
}


def header_title(cell_text):
    for line in str(cell_text or '').splitlines():
        clean = line.strip()
        if clean:
            return clean
    return ''


def read_validation_lists(doc):
    lists = {}
    if not doc.Sheets.hasByName('Validation Sheet'):
        return lists
    val_ws = doc.Sheets.getByName('Validation Sheet')
    # Scan up to 70 columns and 2300 rows using getDataArray for instant reading
    max_cols = 70
    col_end = max_cols - 1
    try:
        rows = val_ws.getCellRangeByPosition(0, 2, col_end, 2299).getDataArray()
    except Exception:
        return lists

    for col_idx in range(max_cols):
        opts = []
        seen = set()
        for row in rows:
            val = row[col_idx]
            s = str(val).strip() if val not in (None, '') else ''
            # LibreOffice getDataArray may turn numeric strings into floats like 18.0
            if isinstance(val, float) and val.is_integer():
                s = str(int(val))
            if s and s not in seen:
                seen.add(s)
                opts.append(s)
        if opts:
            lists[col_idx] = opts
    return lists


def match_valid(valid_opts, raw_val, synonyms=None, fallback=None):
    raw_str = str(raw_val or '').strip()
    if not valid_opts:
        return raw_str if raw_str else (fallback or '')

    lookup = {opt.lower(): opt for opt in valid_opts}

    def try_resolve(candidate):
        c = str(candidate or '').strip()
        if not c:
            return None
        if c.lower() in lookup:
            return lookup[c.lower()]
        if synonyms and c.lower() in synonyms:
            mapped = synonyms[c.lower()]
            if mapped.lower() in lookup:
                return lookup[mapped.lower()]
        # Partial match if concise
        c_low = c.lower()
        for opt_low, opt in lookup.items():
            if c_low == opt_low or (len(c_low) >= 4 and c_low in opt_low):
                return opt
        return None

    res = try_resolve(raw_str)
    if res:
        return res

    if fallback:
        fb = try_resolve(fallback)
        if fb:
            return fb

    return valid_opts[0]


def match_hsn(valid_opts, raw_hsn, fallback_prefix):
    clean = re.sub(r'\D', '', str(raw_hsn or ''))
    if not valid_opts:
        return clean or fallback_prefix
    if clean in valid_opts:
        return clean
    if clean:
        for opt in valid_opts:
            if opt.startswith(clean) or clean.startswith(opt):
                return opt
    for opt in valid_opts:
        if opt.startswith(fallback_prefix):
            return opt
    return valid_opts[0]


def resolve_kurti_variation(valid_opts, raw_size):
    s = str(raw_size or '').strip().upper()
    aliases = {
        '2XL': 'XXL', '3XL': 'XXXL', 'FREE': 'Free Size', 'FREE SIZE': 'Free Size',
        'STANDARD': 'Free Size', 'ONE SIZE': 'Free Size',
    }
    s = aliases.get(s, s)
    return match_valid(valid_opts, s, fallback='Free Size')


def sanitize_meesho_text(text, is_title=False):
    s = str(text or '')
    s = s.replace('×', 'x').replace('–', '-').replace('—', '-')
    # Strip markdown bold/italic asterisks and emojis/non-ASCII symbols
    s = re.sub(r'\*{1,3}', '', s)
    s = re.sub(r'[^\x20-\x7E]+', ' ', s)
    # Replace Meesho Error/trademark triggers and Warning keywords cleanly
    replacements = [
        (r'\bdhanshree\b', 'Dhansree'),
        (r'\bgajraj\b', 'Royal Elephant'),
        (r'\bcentury[-\s]+old\b', 'heritage'),
        (r'\bcenturies\b', 'generations'),
        (r'\bcentury\b', 'heritage'),
        (r'\b(?:amazon|flipkart|myntra|ajio|meesho|nykaa|tatacliq|jiomart|snapdeal|shopclues|paytm)\b', ''),
        (r'\b(?:bombay\s+dyeing|raymond|welspun|trident|swayam|fabindia)\b', ''),
        (r'\byoungtre(?:\s+by\s+nature)?\b', ''),
        (r'\bnature[-\s]+inspired\b', 'botanical-inspired'),
        (r'\bnature\b', 'botanical charm'),
        (r'\belegant\b', 'graceful'),
        (r'\belegance\b', 'grace'),
        (r'\bcomfort\b', 'coziness'),
        (r'\beveryday\b', 'daily'),
        (r'\bcare\b', 'wash'),
        (r'\bivory\b', 'cream'),
        (r'\bartistry\b', 'craftsmanship'),
        (r'\bcolors\b', 'shades'),
        (r'\bmaroon\b', 'crimson'),
        (r'\ban\s+attractive\b', 'a lovely'),
        (r'\ban\s+appealing\b', 'a pleasing'),
        (r'\ban\s+ethnic\b', 'a traditional'),
        (r'\ban\s+authentic\b', 'a genuine'),
        (r'\ban\s+intricate\b', 'a detailed'),
        (r'\ban\b', 'the'),
    ]
    for pattern, repl in replacements:
        s = re.sub(pattern, repl, s, flags=re.IGNORECASE)
    s = re.sub(r'\s{2,}', ' ', s).strip(' ,;:-')
    return s[:150] if is_title else s


def parse_bedsheet_dims(*sources):
    for src in sources:
        m = re.search(r'(\d{2,3})\s*[x×*]\s*(\d{2,3})', str(src or ''), flags=re.IGNORECASE)
        if m:
            a, b = int(m.group(1)), int(m.group(2))
            if 20 <= a <= 200 and 20 <= b <= 200:
                return min(a, b), max(a, b)
    return None, None


def resolve_bedsheet_variation(valid_opts, raw_size, product_name=''):
    s = str(raw_size or '').strip().lower()
    p = str(product_name or '').strip().lower()
    if 'king' in s:
        return match_valid(valid_opts, 'King', fallback='Double')
    if 'queen' in s:
        return match_valid(valid_opts, 'Queen', fallback='Double')
    if 'single' in s:
        return match_valid(valid_opts, 'Single', fallback='Double')
    if 'crib' in s or 'baby' in s:
        return match_valid(valid_opts, 'Crib', fallback='Double')
    if 'double' in s:
        return match_valid(valid_opts, 'Double', fallback='Double')

    if 'super king' in p or 'king size' in p or 'jumbo' in p:
        return match_valid(valid_opts, 'King', fallback='Double')
    if 'queen' in p:
        return match_valid(valid_opts, 'Queen', fallback='Double')
    if 'double' in p:
        return match_valid(valid_opts, 'Double', fallback='Double')
    if 'single' in p:
        return match_valid(valid_opts, 'Single', fallback='Double')

    w, l = parse_bedsheet_dims(raw_size, product_name)
    if l is not None:
        if l >= 105:
            return match_valid(valid_opts, 'King', fallback='Double')
        if l >= 96 and w and w >= 88:
            return match_valid(valid_opts, 'Queen', fallback='Double')
        if w and w <= 72:
            return match_valid(valid_opts, 'Single', fallback='Double')
    return match_valid(valid_opts, 'Double', fallback='Double')


def resolve_bedsheet_dimensions(valid_opts, raw_dim, variation, w_num, l_num):
    if raw_dim and str(raw_dim).strip():
        matched = match_valid(valid_opts, raw_dim, fallback=None)
        if matched and (not valid_opts or matched != valid_opts[0] or str(raw_dim).strip().lower() == matched.lower()):
            return matched

    v = variation.lower()
    if l_num and l_num >= 112:
        for pref in ('108*112-(King)', '110*108-(King)', '108*108-(King)'):
            res = match_valid(valid_opts, pref, fallback=None)
            if res and res.lower() == pref.lower():
                return res
    if v == 'king':
        return match_valid(valid_opts, '108*108-(King)', fallback='108*108-(King)')
    if v == 'queen':
        return match_valid(valid_opts, '100*90-(Queen)', fallback='100*90-(Queen)')
    if v == 'single':
        return match_valid(valid_opts, '60*90-(Single)', fallback='60*90-(Single)')
    if v == 'crib':
        return match_valid(valid_opts, '44*68-(Single)', fallback='Others')
    return match_valid(valid_opts, '90*100-(Double)', fallback='90*100-(Double)')


def resolve_bedsheet_size_col(valid_opts, variation):
    v = variation.lower()
    if v == 'king':
        return match_valid(valid_opts, 'Double King', fallback='Double King')
    if v == 'queen':
        return match_valid(valid_opts, 'Double Queen', fallback='Double Queen')
    if v == 'single':
        return match_valid(valid_opts, 'Single', fallback='Single')
    if v == 'crib':
        return match_valid(valid_opts, 'Crib', fallback='Crib')
    return match_valid(valid_opts, 'Double King', fallback='Double Queen')


def set_cell(sheet, col_idx, row_idx, value, as_number=False):
    cell = sheet.getCellByPosition(col_idx, row_idx)
    if value is None or str(value).strip() == '':
        cell.setString('')
        return
    if as_number:
        try:
            cell.setValue(float(value))
            return
        except Exception:
            pass
    cell.setString(str(value))


def find_fill_sheet(doc, requested_kind):
    names = [doc.Sheets.getByIndex(i).getName() for i in range(doc.Sheets.getCount())]
    for i, name in enumerate(names):
        low = name.lower()
        if 'fill this' in low:
            return doc.Sheets.getByIndex(i), ('bedsheet' if 'bedsheet' in low else 'kurti')
    for i, name in enumerate(names):
        low = name.lower()
        if any(skip in low for skip in ['instruction', 'example', 'validation', 'return', 'summary', 'faq']):
            continue
        return doc.Sheets.getByIndex(i), ('bedsheet' if requested_kind == 'bedsheet' else 'kurti')
    return (doc.Sheets.getByIndex(1) if doc.Sheets.getCount() > 1 else doc.Sheets.getByIndex(0)), requested_kind


def populate_meesho_template(excel_path, json_path):
    if not os.path.exists(excel_path):
        print(f"Error: Excel file does not exist: {excel_path}", file=sys.stderr)
        sys.exit(1)
    if not os.path.exists(json_path):
        print(f"Error: JSON file does not exist: {json_path}", file=sys.stderr)
        sys.exit(1)

    with open(json_path, 'r', encoding='utf-8') as f:
        payload = json.load(f)

    product_list = payload.get('products') or []
    requested_kind = payload.get('template_kind', 'kurti')
    seller = payload.get('seller', {})
    if not product_list:
        print("Error: No products in payload", file=sys.stderr)
        sys.exit(1)

    pipe_name = f"meesho_pop_{os.getpid()}_{int(time.time() * 1000)}"
    temp_user_dir = f"/tmp/lo_meesho_{os.getpid()}_{int(time.time() * 1000)}"
    cmd = [
        "libreoffice",
        f"-env:UserInstallation=file://{temp_user_dir}",
        "--headless",
        "--nologo",
        "--nofirststartwizard",
        f"--accept=pipe,name={pipe_name};urp;",
    ]
    env = os.environ.copy()
    env["HOME"] = "/tmp"
    proc = subprocess.Popen(cmd, cwd="/tmp", env=env)
    time.sleep(2.5)

    try:
        local_ctx = uno.getComponentContext()
        resolver = local_ctx.ServiceManager.createInstanceWithContext(
            "com.sun.star.bridge.UnoUrlResolver", local_ctx
        )
        ctx = None
        for _ in range(15):
            try:
                ctx = resolver.resolve(f"uno:pipe,name={pipe_name};urp;StarOffice.ComponentContext")
                break
            except Exception:
                time.sleep(0.4)
        if ctx is None:
            raise RuntimeError("Timed out connecting to headless LibreOffice")

        desktop = ctx.ServiceManager.createInstanceWithContext("com.sun.star.frame.Desktop", ctx)
        prop = PropertyValue()
        prop.Name = "Hidden"
        prop.Value = True

        doc = desktop.loadComponentFromURL(uno.systemPathToFileUrl(os.path.abspath(excel_path)), "_blank", 0, (prop,))
        doc.lockControllers()
        doc.enableAutomaticCalculation(False)

        sheet, detected_kind = find_fill_sheet(doc, requested_kind)
        valid_lists = read_validation_lists(doc)

        # Build column map from Row 3 (index 2)
        headers_row = sheet.getCellRangeByPosition(0, 2, 65, 2).getDataArray()[0]
        col_map = {}
        for idx, val in enumerate(headers_row):
            title = header_title(val)
            if title:
                col_map[title.lower()] = idx

        current_row = 4  # Row 5 in Excel (rows 1-4 are instructions/headers/links)

        mfr_name = seller.get('company_name') or 'Dhansree'
        mfr_addr = seller.get('address') or 'C-197 Murlipura Scheme, Jaipur, Rajasthan'
        mfr_pin = str(seller.get('pincode') or '302039')

        style_registry = {}
        group_registry = {}

        for prod_idx, item in enumerate(product_list):
            prod = item.get('product', {})
            variants = item.get('variants', [])
            global_imgs = item.get('images', [])
            raw_attrs = item.get('attributes')
            attrs = raw_attrs if isinstance(raw_attrs, dict) else {}
            if not variants:
                continue

            product_name = sanitize_meesho_text(prod.get('name', 'Dhansree Product'), is_title=True) or 'Dhansree Product'
            brand_text = str(prod.get('brand', 'Dhansree') or 'Dhansree')
            desc_text = sanitize_meesho_text(prod.get('description', '') or product_name, is_title=False) or product_name
            gst_pct = str(int(float(prod.get('gst_percent', 5))))
            prod_bedsheet_canonical = None

            for var_idx, var in enumerate(variants):
                r = current_row
                current_row += 1

                sp = float(var.get('price', 999))
                discount = float(var.get('return_discount', 16 if detected_kind == 'bedsheet' else 36))
                wrong_return_price = max(1.0, round(sp - discount, 0)) if sp > discount + 50 else max(1.0, round(sp * 0.95, 0))
                mrp = max(sp + 1, float(var.get('mrp', round(sp * 1.4))))
                weight_gms = max(50, int(round(float(var.get('weight_grams', 350)))))
                stock = max(1, int(round(float(var.get('stock', 10)))))
                sku = str(var.get('sku', f"DS-{prod.get('id', 1)}-{var_idx}"))
                base_style_code = str(var.get('style_code', prod.get('style_code', f"DS-{prod.get('id', 1)}")))

                var_imgs = var.get('images') or global_imgs or []
                clean_imgs = []
                for u in var_imgs:
                    if u and u not in clean_imgs:
                        clean_imgs.append(u)

                def put(title, val, as_number=False):
                    idx = col_map.get(title.lower())
                    if idx is not None:
                        set_cell(sheet, idx, r, val, as_number=as_number)

                def put_valid(title, raw_val, synonyms=None, fallback=None):
                    idx = col_map.get(title.lower())
                    if idx is not None:
                        matched = match_valid(valid_lists.get(idx), raw_val, synonyms=synonyms, fallback=fallback)
                        set_cell(sheet, idx, r, matched, as_number=False)
                        return matched
                    return raw_val

                # Resolve variation & attribute signature first so Style ID uniqueness/consistency is guaranteed
                if detected_kind == 'bedsheet':
                    var_idx_col = col_map.get('variation')
                    raw_bedsheet_size = var.get('size') or attrs.get('bedsheet size') or product_name
                    variation_val = resolve_bedsheet_variation(
                        valid_lists.get(var_idx_col, []),
                        raw_bedsheet_size,
                        product_name
                    )

                    main_color_raw = var.get('color') or attrs.get('color') or prod.get('color') or 'Multicolor'
                    color_idx = col_map.get('color')
                    main_color_val = match_valid(valid_lists.get(color_idx, []), main_color_raw, synonyms=COLOR_SYNONYMS, fallback='Multicolor') if color_idx is not None else main_color_raw

                    sec_color_idx = col_map.get('secondary color')
                    sec_color_raw = attrs.get('secondary color') or main_color_val
                    sec_color_val = match_valid(valid_lists.get(sec_color_idx, []), sec_color_raw, synonyms=COLOR_SYNONYMS, fallback='White') if sec_color_idx is not None else sec_color_raw

                    if prod_bedsheet_canonical is None:
                        dim_idx = col_map.get('dimensions (inches)')
                        dim_w, dim_l = parse_bedsheet_dims(var.get('size'), attrs.get('dimensions (inches)'), attrs.get('bedsheet size'), product_name)
                        dim_raw = attrs.get('dimensions (inches)') or ''
                        dim_val = resolve_bedsheet_dimensions(valid_lists.get(dim_idx, []), dim_raw, variation_val, dim_w, dim_l)

                        sz_idx = col_map.get('size')
                        size_col_val = resolve_bedsheet_size_col(valid_lists.get(sz_idx, []), variation_val)

                        p_len = re.sub(r'[^\d.]', '', str(attrs.get('bedsheet length') or '')) or (str(dim_l) if dim_l else ('108' if variation_val == 'King' else ('100' if variation_val == 'Queen' else '90')))
                        p_wid = re.sub(r'[^\d.]', '', str(attrs.get('bedsheet width') or '')) or (str(dim_w) if dim_w else ('108' if variation_val == 'King' else '90'))
                        prod_bedsheet_canonical = (dim_val, size_col_val, p_len, p_wid, dim_idx, sz_idx)
                    else:
                        dim_val, size_col_val, p_len, p_wid, dim_idx, sz_idx = prod_bedsheet_canonical

                    row_attr_sig = (main_color_val.lower(), sec_color_val.lower(), dim_val.lower(), size_col_val.lower(), str(p_len), str(p_wid))
                    row_group_key = (prod_idx,)
                else:
                    var_idx_col = col_map.get('variation')
                    variation_val = resolve_kurti_variation(valid_lists.get(var_idx_col, []), var.get('size') or 'Free Size')
                    kurta_color_raw = var.get('color') or attrs.get('color') or prod.get('color') or 'Multicolor'
                    row_attr_sig = (kurta_color_raw.lower(),)
                    row_group_key = (prod_idx,)

                if row_group_key not in group_registry:
                    next_group_num = len(group_registry) + 1
                    group_registry[row_group_key] = f"Group {next_group_num:02d}" if next_group_num <= 30 else ''
                group_label = group_registry[row_group_key]

                # Ensure every row in a Style ID has a unique Variation AND identical product-level attributes
                chosen_style_code = base_style_code
                existing_state = style_registry.get(chosen_style_code)
                needs_split = existing_state is not None and (
                    variation_val.lower() in existing_state['vars']
                    or (detected_kind == 'bedsheet' and existing_state['attr_sig'] != row_attr_sig)
                )
                if needs_split:
                    candidate = sku
                    cand_state = style_registry.get(candidate)
                    if cand_state is not None and (
                        variation_val.lower() in cand_state['vars']
                        or (detected_kind == 'bedsheet' and cand_state['attr_sig'] != row_attr_sig)
                    ):
                        suffix_n = var_idx + 1
                        while f"{base_style_code}-V{suffix_n}" in style_registry:
                            suffix_n += 1
                        candidate = f"{base_style_code}-V{suffix_n}"
                    chosen_style_code = candidate

                if chosen_style_code not in style_registry:
                    style_registry[chosen_style_code] = {'vars': set(), 'attr_sig': row_attr_sig}
                style_registry[chosen_style_code]['vars'].add(variation_val.lower())

                # Common fields across Kurti and Bedsheets
                put('Product Name', product_name)
                put('Meesho Price', round(sp, 0), as_number=True)
                put('Wrong/Defective Returns Price', wrong_return_price, as_number=True)
                put('MRP', round(mrp, 0), as_number=True)
                put_valid('GST %', gst_pct, fallback='5')
                hsn_idx = col_map.get('hsn id')
                if hsn_idx is not None:
                    hsn_val = match_hsn(valid_lists.get(hsn_idx), prod.get('hsn'), '6304' if detected_kind == 'bedsheet' else '6204')
                    set_cell(sheet, hsn_idx, r, hsn_val)
                put('Net Weight (gms)', weight_gms, as_number=True)
                put('Inventory', stock, as_number=True)
                put_valid('Country of Origin', attrs.get('country of origin') or 'India', fallback='India')

                put('Manufacturer Name', mfr_name)
                put('Manufacturer Address', mfr_addr)
                put('Manufacturer Pincode', mfr_pin)
                put('Packer Name', mfr_name)
                put('Packer Address', mfr_addr)
                put('Packer Pincode', mfr_pin)
                put('Importer Name', mfr_name)
                put('Importer Address', mfr_addr)
                put('Importer Pincode', mfr_pin)

                put('Image 1 (Front)', clean_imgs[0] if len(clean_imgs) > 0 else '')
                put('Image 2', clean_imgs[1] if len(clean_imgs) > 1 else '')
                put('Image 3', clean_imgs[2] if len(clean_imgs) > 2 else '')
                put('Image 4', clean_imgs[3] if len(clean_imgs) > 3 else '')
                put('Product ID / Style ID', chosen_style_code)
                put('SKU ID', sku)
                put('Brand Name', brand_text)
                if group_label:
                    put_valid('Group ID', group_label, fallback='Group 01')
                else:
                    put('Group ID', '')
                put('Product Description', desc_text)

                # Registered brand dropdown: only fill if brand exists verbatim in Meesho's Brand dropdown
                brand_idx = col_map.get('brand')
                if brand_idx is not None:
                    opts = valid_lists.get(brand_idx, [])
                    exact_brand = next((b for b in opts if b.lower() == brand_text.lower()), '')
                    set_cell(sheet, brand_idx, r, exact_brand)

                if detected_kind == 'bedsheet':
                    if var_idx_col is not None:
                        set_cell(sheet, var_idx_col, r, variation_val)

                    care_raw = attrs.get('wash care') or 'Hand and Machine Wash'
                    care_syn = {
                        'hand wash': 'Normal Hand Wash Only',
                        'normal hand wash': 'Normal Hand Wash Only',
                        'hand wash separately': 'Normal Hand Wash Only',
                        'machine wash': 'Machine Wash Only',
                        'gentle machine wash': 'Hand and Machine Wash',
                        'dry clean': 'Dry Clean Only',
                    }
                    put_valid('Care Instructions', care_raw, synonyms=care_syn, fallback='Hand and Machine Wash')

                    if color_idx is not None:
                        set_cell(sheet, color_idx, r, main_color_val)
                    if sec_color_idx is not None:
                        set_cell(sheet, sec_color_idx, r, sec_color_val)
                    if dim_idx is not None:
                        set_cell(sheet, dim_idx, r, dim_val)

                    put_valid('Fabric', attrs.get('fabric') or 'Cotton', synonyms=FABRIC_SYNONYMS, fallback='Cotton')
                    put_valid('Generic Name', attrs.get('generic name') or 'Bedsheets', fallback='Bedsheets')
                    put_valid('Ideal For', attrs.get('ideal for') or 'Adult', fallback='Adult')
                    put_valid('Ideal Season', attrs.get('ideal season') or 'Summer', fallback='Summer')
                    put_valid('Net Quantity (N)', attrs.get('net quantity') or '1', fallback='1')

                    pillow_raw = re.sub(r'\D', '', str(attrs.get('pillow covers') or '2')) or '2'
                    put_valid('No. Of Pillow Covers', pillow_raw, fallback='2')

                    occ_syn = {'daily': 'Others', 'festive': 'Others', 'festive wear': 'Others', 'bedroom': 'Others', 'home': 'Others'}
                    put_valid('Occassion Type', attrs.get('occasion') or 'Others', synonyms=occ_syn, fallback='Others')

                    pat_raw = attrs.get('craft / print') or attrs.get('pattern') or 'Floral'
                    pat_syn = {'abstract': 'Abstrast', 'jaipuri print': 'Jaipuri', 'sanganeri': 'Floral', 'bagru': 'Ethnic Motifs', 'handblock': 'Jaipuri'}
                    put_valid('Print or Pattern Type', pat_raw, synonyms=pat_syn, fallback='Floral')

                    put_valid('Product Dimension Unit', 'inch', fallback='inch')
                    put('Product Length', float(p_len), as_number=True)
                    put('Product Width', float(p_wid), as_number=True)

                    put_valid('Quality', attrs.get('quality') or 'Fine', fallback='Fine')
                    if sz_idx is not None:
                        set_cell(sheet, sz_idx, r, size_col_val)

                    tc_raw = re.sub(r'\D', '', str(attrs.get('thread count') or '180')) or '180'
                    put_valid('Thread Count', tc_raw, fallback='180')

                    type_syn = {'flat bedsheet': 'Flat Sheets', 'flat': 'Flat Sheets', 'fitted bedsheet': 'Fitted Bedsheets', 'fitted': 'Fitted Bedsheets', 'elastic': 'Elastic Bedsheets'}
                    put_valid('Type', attrs.get('bedsheet type') or 'Flat Sheets', synonyms=type_syn, fallback='Flat Sheets')

                else:
                    # Kurti With Dupatta & Bottomwear
                    if var_idx_col is not None:
                        set_cell(sheet, var_idx_col, r, variation_val)
                    kurti_var = variation_val

                    kurta_color = var.get('color') or attrs.get('color') or prod.get('color') or 'Multicolor'
                    bottom_color = attrs.get('bottom color') or kurta_color
                    dupatta_raw = attrs.get('dupatta') or ''
                    has_no_dupatta = 'no dupatta' in dupatta_raw.lower() or 'without dupatta' in dupatta_raw.lower()
                    dupatta_color = 'No Dupatta' if has_no_dupatta else (attrs.get('dupatta color') or kurta_color)

                    kurta_fabric = attrs.get('fabric') or 'Cotton'
                    bottom_fabric = attrs.get('bottom fabric') or kurta_fabric
                    dupatta_fabric = 'No Dupatta' if has_no_dupatta else (attrs.get('dupatta fabric') or kurta_fabric)

                    bottom_syn = {'ankle pant': 'Pants', 'pant': 'Pants', 'trouser': 'Trousers', 'palazzo': 'Palazzos', 'farshi salwar': 'Salwar'}
                    put_valid('Bottom Type', attrs.get('bottom type') or 'Salwar', synonyms=bottom_syn, fallback='Pants')
                    put_valid('Bottomwear Color', bottom_color, synonyms=COLOR_SYNONYMS, fallback='Multicolor')
                    put_valid('Bottomwear Fabric', bottom_fabric, synonyms=FABRIC_SYNONYMS, fallback='Cotton')
                    put_valid('Dupatta Color', dupatta_color, synonyms=COLOR_SYNONYMS, fallback='Multicolor')
                    put_valid('Dupatta Fabric', dupatta_fabric, synonyms=FABRIC_SYNONYMS, fallback='Cotton')

                    style_syn = {'anarkali kurta set': 'Anarkali', 'straight kurta set': 'Straight', 'farshi salwar suit set': 'Straight', 'kurta set': 'Straight'}
                    put_valid('Fit/ Shape', attrs.get('style') or 'Straight', synonyms=style_syn, fallback='Straight')
                    put_valid('Generic Name', attrs.get('generic name') or 'Kurti With Dupatta & Bottomwear', fallback='Kurti With Dupatta & Bottomwear')
                    put_valid('Kurta Color', kurta_color, synonyms=COLOR_SYNONYMS, fallback='Multicolor')
                    put_valid('Kurta Fabric', kurta_fabric, synonyms=FABRIC_SYNONYMS, fallback='Cotton')

                    put_valid('Length', attrs.get('kurta length') or 'Calf Length', fallback='Calf Length')
                    neck_syn = {'round neck': 'Round', 'v neck': 'V-neck', 'v-neck': 'V-neck', 'mandarin collar': 'Mandarin', 'sweetheart': 'Stylised'}
                    put_valid('Neck', attrs.get('neckline') or 'Round', synonyms=neck_syn, fallback='Round')
                    put_valid('Net Quantity (N)', attrs.get('net quantity') or 'Single', fallback='Single')

                    occ_syn = {'festive wear': 'Festive', 'daily wear': 'Daily', 'party wear': 'Party', 'office wear': 'Office', 'casual': 'Daily'}
                    put_valid('Occasion', attrs.get('occasion') or 'Festive', synonyms=occ_syn, fallback='Festive')

                    pat_syn = {'ajrakh print': 'Ajrakh', 'floral print': 'Floral', 'bandhani print': 'Bandhani', 'ethnic motifs': 'Ethnic Motif', 'printed': 'Floral', 'embroidery': 'Embellished'}
                    put_valid('Print or Pattern Type', attrs.get('pattern') or 'Floral', synonyms=pat_syn, fallback='Ethnic Motif')

                    slv_syn = {'3/4 sleeve': 'Three-Quarter Sleeves', '3/4th sleeves': 'Three-Quarter Sleeves', 'full sleeves': 'Long Sleeves', 'half sleeves': 'Short Sleeves'}
                    put_valid('Sleeve Length', attrs.get('sleeves') or 'Three-Quarter Sleeves', synonyms=slv_syn, fallback='Three-Quarter Sleeves')
                    put_valid('Stitch Type', attrs.get('stitch type') or 'Stitched', fallback='Stitched')

                    chart_key = kurti_var.upper()
                    if chart_key not in KURTI_SIZE_CHART:
                        chart_key = 'FREE SIZE'
                    chart = KURTI_SIZE_CHART[chart_key]
                    put_valid('Bottom Length Size', chart['bottom_len'], fallback='39')
                    put_valid('Bottom Waist Size', chart['bottom_waist'], fallback='32')
                    put_valid('Bust Size', chart['bust'], fallback='38')
                    put_valid('Dupatta Length Size', chart['dupatta_len'], fallback='2.25')
                    put_valid('Kurta Waist Size', chart['waist'], fallback='32')
                    put_valid('Shoulder Size', chart['shoulder'], fallback='15')
                    put_valid('Top Length Size', chart['top_len'], fallback='44')

                    # Optional enrichment columns
                    put_valid('Ornamentation', attrs.get('ornamentation') or 'Embroidered', fallback='Not Applicable')
                    put_valid('Pattern', 'Printed' if 'print' in str(attrs.get('pattern') or '').lower() else 'Embroidered', fallback='Printed')
                    default_set_type = 'Kurta with Bottomwear' if has_no_dupatta else 'Kurta with Dupatta and Bottomwear'
                    put_valid('Set Type', attrs.get('set type') or default_set_type, fallback=default_set_type)
                    put_valid('Sleeve Styling', attrs.get('sleeve styling') or 'Regular', fallback='Regular')

        # Clear any leftover rows after our entries
        for r_clean in range(current_row, current_row + 40):
            if str(sheet.getCellByPosition(3, r_clean).getString()).strip():
                for c_clean in range(len(headers_row)):
                    sheet.getCellByPosition(c_clean, r_clean).setString('')

        doc.enableAutomaticCalculation(True)
        doc.unlockControllers()
        doc.store()
        doc.close(True)
        print(f"SUCCESS:{detected_kind}")

    finally:
        try:
            proc.terminate()
            proc.wait(timeout=3)
        except Exception:
            try:
                proc.kill()
            except Exception:
                pass
        time.sleep(0.3)
        if 'temp_user_dir' in locals() and os.path.exists(temp_user_dir):
            shutil.rmtree(temp_user_dir, ignore_errors=True)


if __name__ == '__main__':
    if len(sys.argv) < 3:
        print("Usage: populate_meesho_template.py <template.xlsx> <product_data.json>", file=sys.stderr)
        sys.exit(1)
    populate_meesho_template(sys.argv[1], sys.argv[2])
