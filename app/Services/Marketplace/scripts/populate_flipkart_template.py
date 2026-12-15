#!/usr/bin/env python3
import sys
import os
import re
import json
import time
import subprocess
import shutil
import uno
from com.sun.star.beans import PropertyValue

def populate_flipkart_template(excel_path, json_path):
    if not os.path.exists(excel_path):
        print(f"Error: Excel file does not exist: {excel_path}", file=sys.stderr)
        sys.exit(1)

    if not os.path.exists(json_path):
        print(f"Error: JSON file does not exist: {json_path}", file=sys.stderr)
        sys.exit(1)

    with open(json_path, 'r', encoding='utf-8') as f:
        payload = json.load(f)

    if 'products' in payload and isinstance(payload['products'], list) and len(payload['products']) > 0:
        product_list = payload['products']
    elif 'product' in payload:
        product_list = [payload]
    else:
        product_list = []

    total_variants_count = sum(len(p.get('variants', [])) for p in product_list)
    if total_variants_count == 0:
        print("Error: No variants found in payload", file=sys.stderr)
        sys.exit(1)

    pipe_name = f"fk_pop_pipe_{os.getpid()}_{int(time.time() * 1000)}"
    temp_user_dir = f"/tmp/lo_pop_{os.getpid()}_{int(time.time() * 1000)}"
    user_dir = f"file://{temp_user_dir}"
    cmd = [
        "libreoffice",
        f"-env:UserInstallation={user_dir}",
        "--headless",
        "--nologo",
        "--nofirststartwizard",
        f"--accept=pipe,name={pipe_name};urp;"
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
        ctx = resolver.resolve(f"uno:pipe,name={pipe_name};urp;StarOffice.ComponentContext")
        smgr = ctx.ServiceManager
        desktop = smgr.createInstanceWithContext("com.sun.star.frame.Desktop", ctx)

        file_url = uno.systemPathToFileUrl(os.path.abspath(excel_path))
        prop = PropertyValue()
        prop.Name = "Hidden"
        prop.Value = True

        doc = desktop.loadComponentFromURL(file_url, "_blank", 0, (prop,))
        doc.lockControllers()
        doc.enableAutomaticCalculation(False)

        template_kind = str(payload.get('template_kind', 'kurti')).lower()

        # Determine target sheet
        sheet = None
        preferred_names = (
            ["bedsheet", "bedsheets", "bed_sheet", "bed_sheets", "bed_linen"]
            if template_kind == "bedsheet"
            else ["salwar_kurta_dupatta", "kurta_salwar_dupatta", "women_kurta"]
        )
        for name in preferred_names:
            if doc.Sheets.hasByName(name):
                sheet = doc.Sheets.getByName(name)
                break

        if not sheet:
            # Look for catalog sheet (avoid metadata/guide sheets)
            for i in range(doc.Sheets.getCount()):
                s = doc.Sheets.getByIndex(i)
                s_name = s.getName().lower()
                if any(x in s_name for x in ["summary", "index", "dropdown", "faq", "guideline", "version", "system", "help", "instruction"]):
                    continue
                sheet = s
                break

        if not sheet:
            sheet = doc.Sheets.getByIndex(2) if doc.Sheets.getCount() >= 3 else doc.Sheets.getByIndex(0)

        sheet_name_lower = sheet.getName().lower()
        is_bedsheet_sheet = (
            template_kind == "bedsheet"
            or "bedsheet" in sheet_name_lower
            or "bed_sheet" in sheet_name_lower
        )

        # Inspect row 0 headers to auto-detect column positions & bedsheet templates
        headers = {}
        raw_headers = {}
        empty_streak = 0
        max_col = 0
        for col in range(150):
            h_txt = sheet.getCellByPosition(col, 0).getString().strip()
            if h_txt:
                raw_headers[col] = h_txt
                headers[col] = h_txt.lower()
                max_col = max(max_col, col + 1)
                empty_streak = 0
            else:
                empty_streak += 1
                if empty_streak >= 10 and col > 40:
                    break

        if any("bedsheet" in h or "pillow" in h or "thread count" in h for h in headers.values()):
            is_bedsheet_sheet = True

        current_row = 4

        if is_bedsheet_sheet and headers:
            def find_attr(attrs, keys, default=""):
                if not isinstance(attrs, dict):
                    return default
                lowered = {str(k).lower(): v for k, v in attrs.items() if v not in (None, "")}
                for key in keys:
                    if key.lower() in lowered:
                        return str(lowered[key.lower()])
                return default

            def strip_brand(text, brand_str):
                s = str(text or "")
                tokens = ["dhanshree trends", "dhansree trends", "dhanshree", "dhansree"]
                if brand_str and brand_str.strip():
                    tokens.append(brand_str.strip())
                for tok in sorted(set(tokens), key=len, reverse=True):
                    s = re.sub(r'(?i)\b' + re.escape(tok) + r'\b[-_\s:–—]*', '', s)
                s = re.sub(r'\s{2,}', ' ', s).strip(' -–—_:|,')
                return s

            def normalize_fk_bedsheet_size(raw_sz, text_ctx):
                ctx = f"{raw_sz} {text_ctx}".lower()
                if "super king" in ctx or "120" in ctx or ("100" in ctx and "108" in ctx):
                    return "Super King"
                if "king" in ctx or "108x108" in ctx or "108 x 108" in ctx:
                    return "King"
                if "queen" in ctx:
                    return "Queen"
                if "double" in ctx or "90x108" in ctx or "90 x 108" in ctx or "90x100" in ctx:
                    return "Double"
                if "single" in ctx or "60x90" in ctx:
                    return "Single"
                if "crib" in ctx:
                    return "Crib"
                return "Double"

            def resolve_sheet_cm(attrs, fk_size, *sources):
                for src in sources:
                    if not src:
                        continue
                    m = re.search(r'(\d{2,3})\s*[xX×*]\s*(\d{2,3})', str(src))
                    if m:
                        a, b = int(m.group(1)), int(m.group(2))
                        if 40 <= a <= 150 and 50 <= b <= 150:
                            return int(round(a * 2.54)), int(round(b * 2.54))
                        if a > 120 and b > 140:
                            return a, b
                w_attr = find_attr(attrs, ['Bedsheet Width'], '')
                l_attr = find_attr(attrs, ['Bedsheet Length'], '')
                w_digits = ''.join(ch for ch in w_attr if ch.isdigit())
                l_digits = ''.join(ch for ch in l_attr if ch.isdigit())
                if w_digits and l_digits:
                    w_val, l_val = int(w_digits), int(l_digits)
                    w_cm = int(round(w_val * 2.54)) if w_val <= 140 else w_val
                    l_cm = int(round(l_val * 2.54)) if l_val <= 140 else l_val
                    return w_cm, l_cm
                defaults = {
                    'Single': (152, 229),
                    'Double': (229, 254),
                    'Queen': (229, 254),
                    'King': (254, 274),
                    'Super King': (274, 274),
                    'Crib': (110, 140),
                }
                return defaults.get(fk_size, (229, 254))

            for prod_item in product_list:
                prod_info = prod_item.get('product', {})
                variants = prod_item.get('variants', [])
                images = prod_item.get('images', [])
                attrs = prod_item.get('attributes') or prod_info.get('attributes') or {}

                if not variants:
                    continue

                unique_global_imgs = []
                for u in images:
                    if u and u not in unique_global_imgs:
                        unique_global_imgs.append(u)

                raw_model_name = prod_info.get('name', 'Pure Cotton Printed Bedsheet with Pillow Covers')
                brand_name = prod_info.get('brand', 'Dhansree')
                model_name_clean = strip_brand(raw_model_name, brand_name) or raw_model_name
                if len(model_name_clean) > 80:
                    model_name_clean = model_name_clean[:80].rsplit(' ', 1)[0].strip(' -–—') or model_name_clean[:80]

                desc = prod_info.get('description', '')
                if not desc or len(desc) < 30:
                    desc = (
                        f"Refresh your bedroom with {raw_model_name}, crafted from soft breathable fabric with fine "
                        f"prints and colourfast finish. Designed for everyday comfort with matching pillow covers."
                    )

                keywords = prod_info.get('keywords', 'cotton bedsheet::double bedsheet with pillow covers::printed bedsheet::dhansree home linen::king size cotton bedsheet')
                key_features = prod_info.get('key_features', 'Soft & Breathable Fabric::Includes Matching Pillow Covers::Colorfast & Easy Wash Care::Generous Fit for Everyday Comfort')
                hsn_code = prod_info.get('hsn', '630221')

                def normalize_fk_material(raw_mat):
                    allowed_mats = [
                        'Bamboo Cotton', 'Bamboo', 'Cotton Blend', 'Linen Cotton', 'Pure Linen',
                        'Polycotton', 'Microfiber', 'Polyester', 'Flannel', 'Fleece', 'Linen',
                        'Satin', 'Silk', 'Tencel', 'Velvet', 'Viscose', 'Woolen', 'PVC', 'Cotton',
                    ]
                    s = str(raw_mat or '').strip()
                    sl = s.lower()
                    for m in allowed_mats:
                        if sl == m.lower():
                            return m
                    if 'bamboo' in sl and 'cotton' in sl:
                        return 'Bamboo Cotton'
                    if 'bamboo' in sl:
                        return 'Bamboo'
                    if 'cotton blend' in sl or 'blend' in sl:
                        return 'Cotton Blend'
                    if 'polycotton' in sl or 'poly cotton' in sl:
                        return 'Polycotton'
                    if 'linen' in sl and 'cotton' in sl:
                        return 'Linen Cotton'
                    if 'pure linen' in sl:
                        return 'Pure Linen'
                    if 'linen' in sl:
                        return 'Linen'
                    for m in ['Microfiber', 'Polyester', 'Flannel', 'Fleece', 'Satin', 'Silk', 'Tencel', 'Velvet', 'Viscose']:
                        if m.lower() in sl:
                            return m
                    if 'wool' in sl:
                        return 'Woolen'
                    if 'pvc' in sl:
                        return 'PVC'
                    if 'cotton' in sl:
                        return 'Cotton'
                    return 'Cotton'

                def normalize_fk_pattern(raw_pat, title_ctx=''):
                    allowed_pats = [
                        '3D Printed', '7D Digital', 'Abstract', 'Animal', 'Applique', 'Cartoon',
                        'Checkered', 'Damask', 'Embroidered', 'Floral', 'Geometric', 'Glow in the Dark',
                        'Jaipuri Prints', 'Mandala', 'Motifs', 'Paisley', 'Polka', 'Printed',
                        'Self Design', 'Solid', 'Striped', 'Text Print',
                    ]
                    s = str(raw_pat or '').strip()
                    sl = s.lower()
                    for p in allowed_pats:
                        if sl == p.lower():
                            return p
                    ctx = sl
                    if '3d' in ctx:
                        return '3D Printed'
                    if '7d' in ctx or 'digital' in ctx:
                        return '7D Digital'
                    if 'mandala' in ctx:
                        return 'Mandala'
                    if 'jaipur' in ctx or 'sanganer' in ctx or 'bagru' in ctx or 'block print' in ctx:
                        return 'Jaipuri Prints'
                    if 'floral' in ctx or 'flower' in ctx or 'gulmohar' in ctx or 'gulnaar' in ctx:
                        return 'Floral'
                    if 'paisley' in ctx:
                        return 'Paisley'
                    if 'motif' in ctx or 'elephant' in ctx or 'gajraj' in ctx:
                        return 'Motifs'
                    if 'animal' in ctx:
                        return 'Animal'
                    if 'embroider' in ctx:
                        return 'Embroidered'
                    if 'applique' in ctx:
                        return 'Applique'
                    if 'abstract' in ctx:
                        return 'Abstract'
                    if 'cartoon' in ctx:
                        return 'Cartoon'
                    if 'check' in ctx:
                        return 'Checkered'
                    if 'damask' in ctx:
                        return 'Damask'
                    if 'geometric' in ctx:
                        return 'Geometric'
                    if 'polka' in ctx:
                        return 'Polka'
                    if 'self design' in ctx:
                        return 'Self Design'
                    if 'solid' in ctx or 'plain' in ctx:
                        return 'Solid'
                    if 'strip' in ctx:
                        return 'Striped'
                    if 'text' in ctx:
                        return 'Text Print'
                    return 'Printed'

                tax_code = 'GST_APPAREL'

                fabric_val = normalize_fk_material(find_attr(attrs, ['Fabric', 'Material', 'Bedsheet Fabric'], 'Cotton'))
                craft_val = normalize_fk_pattern(find_attr(attrs, ['Craft / Print', 'Pattern', 'Print'], 'Printed'), raw_model_name)
                raw_type = find_attr(attrs, ['Bedsheet Type', 'Type'], 'Flat')
                fk_type = 'Fitted' if 'fitted' in raw_type.lower() else 'Flat'
                wash_val = find_attr(attrs, ['Wash Care', 'Fabric Care'], 'Hand Wash, Gentle Machine Wash')
                thread_val = find_attr(attrs, ['Thread Count'], '144')
                pillow_raw = find_attr(attrs, ['Pillow Covers', 'Number of Pillow Covers'], '2')
                pillow_digits = ''.join(ch for ch in pillow_raw if ch.isdigit())
                pillow_count = int(pillow_digits) if pillow_digits else 2

                set_raw = find_attr(attrs, ['Set Includes', 'Package Contents', 'Sales Package'], '')
                ideal_raw = find_attr(attrs, ['Ideal For'], 'Adults').lower()
                if 'kid' in ideal_raw or 'child' in ideal_raw:
                    ideal_val = 'Kids'
                elif 'infant' in ideal_raw or 'baby' in ideal_raw:
                    ideal_val = 'Infants'
                else:
                    ideal_val = 'Adults'

                sec_color = find_attr(attrs, ['Secondary Color'], '')
                origin_val = find_attr(attrs, ['Country of Origin'], 'India')

                for idx, variant in enumerate(variants):
                    r = current_row
                    current_row += 1

                    sku = variant.get('sku', f"DS-BS-{prod_info.get('id', 0)}-{idx}")
                    raw_sz = variant.get('size', '')
                    fk_size = normalize_fk_bedsheet_size(
                        raw_sz,
                        f"{variant.get('raw_size', '')} {raw_model_name} {prod_info.get('dimensions', '')} {find_attr(attrs, ['Bedsheet Variation', 'Bedsheet Size', 'Dimensions (Inches)'], '')}"
                    )
                    width_cm, length_cm = resolve_sheet_cm(
                        attrs,
                        fk_size,
                        prod_info.get('dimensions', ''),
                        find_attr(attrs, ['Dimensions (Inches)', 'Bedsheet Size'], ''),
                        variant.get('raw_size', ''),
                        raw_model_name,
                    )

                    if set_raw:
                        parts = [p.strip() for p in re.split(r'\s*(?:,|::|\+|&)\s*', set_raw) if p.strip()]
                        items_included = '::'.join(parts) if parts else f"1 {fk_size} Bedsheet::{pillow_count} Pillow Covers"
                    else:
                        items_included = f"1 {fk_size} Bedsheet::{pillow_count} Pillow Covers"

                    mrp = float(variant.get('mrp', variant.get('price', 1999) * 1.5))
                    sp = float(variant.get('price', 1499))
                    stock = float(variant.get('stock', 10))
                    weight_kg = float(variant.get('weight_kg', 0.85))
                    weight_grams = float(max(100, round(weight_kg * 1000)))

                    raw_style = variant.get('style_code', prod_info.get('style_code', f"BS-{prod_info.get('id', 1)}-{idx+1}"))
                    model_number_clean = strip_brand(raw_style, brand_name) or f"BS-{prod_info.get('id', 1)}-{idx+1}"
                    if len(model_number_clean) > 64:
                        model_number_clean = model_number_clean[:64].strip(' -_')

                    var_color = variant.get('color', prod_info.get('color', 'Multicolor'))
                    var_brand_color = variant.get('brand_color', var_color)

                    var_images = variant.get('images', images) or images
                    unique_var_images = []
                    for u in var_images:
                        if u and u not in unique_var_images:
                            unique_var_images.append(u)

                    var_main_img = unique_var_images[0] if len(unique_var_images) > 0 else (unique_global_imgs[0] if len(unique_global_imgs) > 0 else "")
                    extra_imgs = [unique_var_images[i] if len(unique_var_images) > i else "" for i in range(1, 6)]

                    for c_status in range(2, 6):
                        sheet.getCellByPosition(c_status, r).setString("")

                    for col, h in headers.items():
                        raw_h = raw_headers.get(col, h)
                        cell = sheet.getCellByPosition(col, r)

                        if "seller sku" in h:
                            cell.setString(sku)
                        elif "group id" in h:
                            cell.setString(f"GRP_DS_{prod_info.get('id', 1)}")
                        elif "listing status" in h:
                            cell.setString("Active")
                        elif "mrp" in h:
                            cell.setValue(mrp)
                        elif "selling price" in h:
                            cell.setValue(sp)
                        elif "fullfilment by" in h or "fulfillment by" in h:
                            cell.setString("Seller")
                        elif "procurement type" in h:
                            cell.setString("instock")
                        elif "procurement sla" in h:
                            cell.setValue(2.0)
                        elif h == "stock" or h.startswith("stock "):
                            cell.setValue(stock)
                        elif "shipping provider" in h:
                            cell.setString("Flipkart")
                        elif "delivery charge" in h or "handling fee" in h:
                            cell.setValue(0.0)
                        elif raw_h == "Length (CM)" or (col < 30 and "length" in h):
                            cell.setValue(32.0)
                        elif raw_h == "Breadth (CM)" or (col < 30 and "breadth" in h):
                            cell.setValue(26.0)
                        elif raw_h == "Height (CM)" or (col < 30 and "height" in h):
                            cell.setValue(6.0)
                        elif raw_h == "Weight (KG)" or (col < 30 and "weight" in h):
                            cell.setValue(weight_kg)
                        elif h == "total weight (g)":
                            cell.setValue(weight_grams)
                        elif h == "hsn" or h.startswith("hsn "):
                            cell.setString(hsn_code)
                        elif "luxury cess" in h:
                            cell.setValue(0.0)
                        elif "country of origin" in h:
                            cell.setString(origin_val or "India")
                        elif "manufacturer details" in h or "packer details" in h:
                            cell.setString("Dhanshree Trends, Surat, Gujarat")
                        elif "tax code" in h:
                            cell.setString(tax_code)
                        elif "minimum order quantity" in h:
                            cell.setValue(1.0)
                        elif "brand color" in h:
                            cell.setString(var_brand_color)
                        elif "secondary color" in h:
                            cell.setString(sec_color)
                        elif h == "color" or h.startswith("color "):
                            cell.setString(var_color)
                        elif h == "brand" or h.startswith("brand "):
                            cell.setString(brand_name)
                        elif "model name" in h or "product title" in h:
                            cell.setString(model_name_clean)
                        elif "model number" in h or "style code" in h:
                            cell.setString(model_number_clean)
                        elif h == "size" or h.startswith("size "):
                            cell.setString(fk_size)
                        elif "bedsheet type" in h or h == "type" or h.startswith("type "):
                            cell.setString(fk_type)
                        elif "items included" in h or "sales package" in h:
                            cell.setString(items_included)
                        elif "number of bedsheets" in h or "number of contents" in h:
                            cell.setValue(1.0)
                        elif h == "width (cm)":
                            cell.setString("NA" if fk_type == "Fitted" else str(width_cm))
                        elif h == "length (cm)":
                            cell.setString("NA" if fk_type == "Fitted" else str(length_cm))
                        elif "fitted sheet depth" in h:
                            cell.setString("25" if fk_type == "Fitted" else "NA")
                        elif "fitted sheet width" in h:
                            cell.setString(str(width_cm) if fk_type == "Fitted" else "NA")
                        elif "fitted sheet length" in h:
                            cell.setString(str(length_cm) if fk_type == "Fitted" else "NA")
                        elif "pillow cover width" in h:
                            cell.setValue(46.0)
                        elif "pillow cover length" in h:
                            cell.setValue(69.0)
                        elif "number of pillow covers" in h:
                            cell.setValue(float(pillow_count))
                        elif h == "washable":
                            cell.setString("Yes")
                        elif "fabric care" in h or "wash care" in h:
                            cell.setString(wash_val)
                        elif h in ("fabric", "material", "bedsheet fabric") or "material" in h or "fabric" in h:
                            cell.setString(fabric_val)
                        elif "pattern" in h or "craft" in h:
                            cell.setString(craft_val)
                        elif "thread count" in h:
                            digits = ''.join(ch for ch in thread_val if ch.isdigit())
                            if digits:
                                cell.setValue(float(digits))
                            else:
                                cell.setString(thread_val)
                        elif "ideal for" in h:
                            cell.setString(ideal_val)
                        elif "main image" in h or "swatch image" in h:
                            cell.setString(var_main_img)
                        elif "other image" in h:
                            img_idx = 0
                            for n in range(1, 6):
                                if str(n) in h:
                                    img_idx = n - 1
                                    break
                            cell.setString(extra_imgs[img_idx] if img_idx < len(extra_imgs) else "")
                        elif h == "description":
                            cell.setString(desc)
                        elif "search keywords" in h or "keyword" in h:
                            cell.setString(keywords)
                        elif "key features" in h:
                            cell.setString(key_features)
                        elif "net quantity" in h or "pack of" in h:
                            cell.setValue(1.0)
        else:
            for prod_item in product_list:
                prod_info = prod_item.get('product', {})
                variants = prod_item.get('variants', [])
                images = prod_item.get('images', [])

                if not variants:
                    continue

                unique_global_imgs = []
                for u in images:
                    if u and u not in unique_global_imgs:
                        unique_global_imgs.append(u)

                model_name = prod_info.get('name', 'Cotton Flex Khadi Suit Set with Dupatta')
                brand_name = prod_info.get('brand', 'Dhanshree Trends')
                desc = prod_info.get('description', '')
                if not desc or len(desc) < 30:
                    desc = (f"Upgrade your ethnic wardrobe with this elegant {model_name}, beautifully designed with intricate "
                            f"craftsmanship and premium fabric. Perfect for festive celebrations, family gatherings, and everyday elegance. "
                            f"Features comfortable breathable fabric with matching bottom and dupatta for an effortless style.")

                keywords = prod_info.get('keywords', 'women kurta set::anarkali suit set with dupatta::cotton printed kurta pant set::dhansree ethnic wear::festive party wear suit set')
                key_features = prod_info.get('key_features', 'Premium Pure Cotton 60x60 Breathable Fabric::Authentic Jaipur Handcrafted Detailing::Comfortable All-Day Fit with Matching Bottom::Dupatta with Elegant Borders and Styling::Ideal for Festive, Casual and Everyday Wear')

                for idx, variant in enumerate(variants):
                    r = current_row
                    current_row += 1

                    sku = variant.get('sku', f"DS-SKU-{prod_info.get('id', 0)}-{idx}")
                    size = variant.get('size', 'Free Size')
                    mrp = float(variant.get('mrp', variant.get('price', 1999) * 1.5))
                    sp = float(variant.get('price', 1499))
                    stock = float(variant.get('stock', 10))
                    weight_kg = float(variant.get('weight_kg', 0.25))

                    sheet.getCellByPosition(0, r).setString("")
                    sheet.getCellByPosition(1, r).setString("")
                    sheet.getCellByPosition(2, r).setString("")
                    sheet.getCellByPosition(3, r).setString("")
                    sheet.getCellByPosition(4, r).setString("")
                    sheet.getCellByPosition(5, r).setString("")
                    sheet.getCellByPosition(6, r).setString(sku)
                    sheet.getCellByPosition(7, r).setString(f"GRP_DS_{prod_info.get('id', 1)}")
                    sheet.getCellByPosition(8, r).setString("")
                    sheet.getCellByPosition(9, r).setString("")
                    sheet.getCellByPosition(10, r).setString("Active")
                    sheet.getCellByPosition(11, r).setValue(mrp)
                    sheet.getCellByPosition(12, r).setValue(sp)
                    sheet.getCellByPosition(13, r).setString("Seller")
                    sheet.getCellByPosition(14, r).setString("instock")
                    sheet.getCellByPosition(15, r).setValue(2.0)
                    sheet.getCellByPosition(16, r).setValue(stock)
                    sheet.getCellByPosition(17, r).setString("Flipkart")
                    sheet.getCellByPosition(18, r).setValue(0.0)
                    sheet.getCellByPosition(19, r).setValue(0.0)
                    sheet.getCellByPosition(20, r).setValue(0.0)
                    sheet.getCellByPosition(21, r).setValue(30.0)
                    sheet.getCellByPosition(22, r).setValue(25.0)
                    sheet.getCellByPosition(23, r).setValue(4.0)
                    sheet.getCellByPosition(24, r).setValue(weight_kg)
                    sheet.getCellByPosition(25, r).setString(prod_info.get('hsn', '6204'))
                    sheet.getCellByPosition(26, r).setValue(0.0)
                    sheet.getCellByPosition(27, r).setString("India")
                    sheet.getCellByPosition(28, r).setString("Dhanshree Trends, Surat, Gujarat")
                    sheet.getCellByPosition(29, r).setString("Dhanshree Trends, Surat, Gujarat")
                    sheet.getCellByPosition(30, r).setString("")
                    sheet.getCellByPosition(31, r).setString("GST_APPAREL")
                    sheet.getCellByPosition(32, r).setValue(1.0)
                    sheet.getCellByPosition(33, r).setString(brand_name)
                    sheet.getCellByPosition(34, r).setString("Women")
                    sheet.getCellByPosition(35, r).setString("3/4 Sleeve")
                    sheet.getCellByPosition(36, r).setString("Kurta, Trouser/Pant & Dupatta Set")
                    sheet.getCellByPosition(37, r).setString("Festive & Party")
                    sheet.getCellByPosition(38, r).setString("Embroidered")
                    sheet.getCellByPosition(39, r).setString("Yes")
                    sheet.getCellByPosition(40, r).setString("Straight")
                    sheet.getCellByPosition(41, r).setString("Cotton")
                    sheet.getCellByPosition(42, r).setString("Ethnic Wear")
                    sheet.getCellByPosition(43, r).setString(size)
                    var_style_code = variant.get('style_code', prod_info.get('style_code', f"DSICF-{prod_info.get('id', 1)}"))
                    var_color = variant.get('color', prod_info.get('color', 'Multicolor'))
                    var_brand_color = variant.get('brand_color', variant.get('color', prod_info.get('brand_color', 'Multicolor')))

                    # Variant-specific images (strictly unique, no duplicates across columns)
                    var_images = variant.get('images', images)
                    if not var_images:
                        var_images = images

                    unique_var_images = []
                    for u in var_images:
                        if u and u not in unique_var_images:
                            unique_var_images.append(u)

                    var_main_img = unique_var_images[0] if len(unique_var_images) > 0 else (unique_global_imgs[0] if len(unique_global_imgs) > 0 else "")
                    var_img_1 = unique_var_images[1] if len(unique_var_images) > 1 else ""
                    var_img_2 = unique_var_images[2] if len(unique_var_images) > 2 else ""
                    var_img_3 = unique_var_images[3] if len(unique_var_images) > 3 else ""
                    var_img_4 = unique_var_images[4] if len(unique_var_images) > 4 else ""

                    sheet.getCellByPosition(44, r).setString("Regular")
                    sheet.getCellByPosition(45, r).setString(var_style_code)
                    sheet.getCellByPosition(46, r).setString(var_color)
                    sheet.getCellByPosition(47, r).setString(var_brand_color)
                    sheet.getCellByPosition(48, r).setString(var_main_img)
                    sheet.getCellByPosition(49, r).setString(var_img_1)
                    sheet.getCellByPosition(50, r).setString(var_img_2)
                    sheet.getCellByPosition(51, r).setString(var_img_3)
                    sheet.getCellByPosition(52, r).setString(var_img_4)
                    sheet.getCellByPosition(53, r).setString(var_main_img)
                    sheet.getCellByPosition(54, r).setString("Kurta")
                    sheet.getCellByPosition(55, r).setString("Trouser")
                    sheet.getCellByPosition(56, r).setString("Round Neck")
                    sheet.getCellByPosition(57, r).setString("Cotton")
                    sheet.getCellByPosition(58, r).setString("Cotton")
                    sheet.getCellByPosition(59, r).setString(var_color)
                    sheet.getCellByPosition(60, r).setString(model_name)
                    sheet.getCellByPosition(61, r).setString("Hand Wash, Gentle Machine Wash")
                    sheet.getCellByPosition(62, r).setString("")
                    sheet.getCellByPosition(63, r).setString("Ethnic Motifs")
                    sheet.getCellByPosition(64, r).setString("Regular Sleeves")
                    sheet.getCellByPosition(65, r).setString("Laces")
                    sheet.getCellByPosition(66, r).setString("Yoke")
                    sheet.getCellByPosition(67, r).setString("Mirror Work")
                    sheet.getCellByPosition(68, r).setString(f"{model_name} with Fine Handcrafted Detailing")
                    sheet.getCellByPosition(69, r).setString(desc)
                    sheet.getCellByPosition(70, r).setString(keywords)
                    sheet.getCellByPosition(71, r).setString(key_features)
                    sheet.getCellByPosition(72, r).setString("")
                    sheet.getCellByPosition(73, r).setValue(3.0)
                    sheet.getCellByPosition(74, r).setString("")

        # Clear any leftover rows after our variants (up to row 200)
        clean_cols = max(max_col, 75)
        for r_clean in range(current_row, max(current_row + 50, 200)):
            has_row_data = any(
                sheet.getCellByPosition(c_chk, r_clean).getString().strip()
                for c_chk in range(min(15, clean_cols))
            )
            if has_row_data:
                for c_clean in range(clean_cols):
                    sheet.getCellByPosition(c_clean, r_clean).setString("")

        doc.enableAutomaticCalculation(True)
        doc.unlockControllers()
        doc.store()
        doc.close(True)
        print("SUCCESS")

    finally:
        try:
            proc.terminate()
            proc.wait(timeout=3)
        except Exception:
            try:
                proc.kill()
            except Exception:
                pass
        time.sleep(0.5)
        if 'temp_user_dir' in locals() and os.path.exists(temp_user_dir):
            shutil.rmtree(temp_user_dir, ignore_errors=True)

if __name__ == '__main__':
    if len(sys.argv) < 3:
        print("Usage: populate_flipkart_template.py <template.xls> <product_data.json>", file=sys.stderr)
        sys.exit(1)
    populate_flipkart_template(sys.argv[1], sys.argv[2])
