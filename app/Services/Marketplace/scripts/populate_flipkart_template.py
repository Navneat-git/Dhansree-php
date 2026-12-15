#!/usr/bin/env python3
import sys
import os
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
        empty_streak = 0
        max_col = 0
        for col in range(150):
            h_txt = sheet.getCellByPosition(col, 0).getString().strip()
            if h_txt:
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

            for prod_item in product_list:
                prod_info = prod_item.get('product', {})
                variants = prod_item.get('variants', [])
                images = prod_item.get('images', [])
                attrs = prod_info.get('attributes', {}) or {}

                if not variants:
                    continue

                unique_global_imgs = []
                for u in images:
                    if u and u not in unique_global_imgs:
                        unique_global_imgs.append(u)

                model_name = prod_info.get('name', 'Pure Cotton Printed Bedsheet with Pillow Covers')
                brand_name = prod_info.get('brand', 'Dhanshree Trends')
                desc = prod_info.get('description', '')
                if not desc or len(desc) < 30:
                    desc = (
                        f"Refresh your bedroom with {model_name}, crafted from soft breathable fabric with fine "
                        f"prints and colourfast finish. Designed for everyday comfort with matching pillow covers."
                    )

                keywords = prod_info.get('keywords', 'cotton bedsheet::double bedsheet with pillow covers::printed bedsheet::dhansree home linen::king size cotton bedsheet')
                key_features = prod_info.get('key_features', 'Soft & Breathable Fabric::Includes Matching Pillow Covers::Colorfast & Easy Wash Care::Generous Fit for Everyday Comfort')
                hsn_code = prod_info.get('hsn', '630221')

                fabric_val = find_attr(attrs, ['Fabric', 'Material', 'Bedsheet Fabric'], 'Cotton')
                craft_val = find_attr(attrs, ['Craft / Print', 'Pattern', 'Print'], 'Printed')
                type_val = find_attr(attrs, ['Bedsheet Type', 'Type'], 'Flat')
                wash_val = find_attr(attrs, ['Wash Care', 'Fabric Care'], 'Hand Wash, Gentle Machine Wash')
                thread_val = find_attr(attrs, ['Thread Count'], '144')
                pillow_val = find_attr(attrs, ['Pillow Covers', 'Number of Pillow Covers'], '2')
                set_val = find_attr(attrs, ['Set Includes', 'Package Contents', 'Sales Package'], '1 Bedsheet, 2 Pillow Covers')
                ideal_val = find_attr(attrs, ['Ideal For'], 'Adult')
                sec_color = find_attr(attrs, ['Secondary Color'], '')
                origin_val = find_attr(attrs, ['Country of Origin'], 'India')

                for idx, variant in enumerate(variants):
                    r = current_row
                    current_row += 1

                    sku = variant.get('sku', f"DS-BS-{prod_info.get('id', 0)}-{idx}")
                    size = variant.get('size', find_attr(attrs, ['Bedsheet Variation', 'Bedsheet Size'], 'Double'))
                    mrp = float(variant.get('mrp', variant.get('price', 1999) * 1.5))
                    sp = float(variant.get('price', 1499))
                    stock = float(variant.get('stock', 10))
                    weight_kg = float(variant.get('weight_kg', 0.85))
                    var_style_code = variant.get('style_code', prod_info.get('style_code', f"DSBS-{prod_info.get('id', 1)}"))
                    var_color = variant.get('color', prod_info.get('color', 'Multicolor'))
                    var_brand_color = variant.get('brand_color', var_color)

                    var_images = variant.get('images', images) or images
                    unique_var_images = []
                    for u in var_images:
                        if u and u not in unique_var_images:
                            unique_var_images.append(u)

                    var_main_img = unique_var_images[0] if len(unique_var_images) > 0 else (unique_global_imgs[0] if len(unique_global_imgs) > 0 else "")
                    extra_imgs = [unique_var_images[i] if len(unique_var_images) > i else "" for i in range(1, 6)]

                    for col, h in headers.items():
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
                        elif "delivery charge" in h:
                            cell.setValue(0.0)
                        elif "length" in h and "bedsheet" not in h and "pillow" not in h and "mattress" not in h:
                            cell.setValue(32.0)
                        elif "breadth" in h and "bedsheet" not in h and "pillow" not in h and "mattress" not in h:
                            cell.setValue(26.0)
                        elif "height" in h and "bedsheet" not in h and "pillow" not in h and "mattress" not in h:
                            cell.setValue(6.0)
                        elif "weight" in h:
                            cell.setValue(weight_kg)
                        elif h == "hsn" or h.startswith("hsn "):
                            cell.setString(hsn_code)
                        elif "luxury cess" in h:
                            cell.setValue(0.0)
                        elif "country of origin" in h:
                            cell.setString(origin_val or "India")
                        elif "manufacturer details" in h or "packer details" in h:
                            cell.setString("Dhanshree Trends, Surat, Gujarat")
                        elif "brand color" in h:
                            cell.setString(var_brand_color)
                        elif "secondary color" in h:
                            cell.setString(sec_color)
                        elif h == "color" or " color" in h or h.startswith("color "):
                            cell.setString(var_color)
                        elif h == "brand" or h.startswith("brand "):
                            cell.setString(brand_name)
                        elif "style code" in h:
                            cell.setString(var_style_code)
                        elif "model name" in h or "model number" in h or "product title" in h:
                            cell.setString(model_name)
                        elif h == "size" or h.startswith("size "):
                            cell.setString(size)
                        elif "bedsheet type" in h or h == "type" or h.startswith("type "):
                            cell.setString(type_val)
                        elif "fabric" in h or "material" in h:
                            if "care" in h or "wash" in h:
                                cell.setString(wash_val)
                            else:
                                cell.setString(fabric_val)
                        elif "care" in h or "wash" in h:
                            cell.setString(wash_val)
                        elif "pattern" in h or "craft" in h:
                            cell.setString(craft_val)
                        elif "thread count" in h:
                            digits = ''.join(ch for ch in thread_val if ch.isdigit())
                            if digits:
                                cell.setValue(float(digits))
                            else:
                                cell.setString(thread_val)
                        elif "pillow cover" in h:
                            digits = ''.join(ch for ch in pillow_val if ch.isdigit())
                            if "number" in h and digits:
                                cell.setValue(float(digits))
                            else:
                                cell.setString(pillow_val)
                        elif "sales package" in h or "package" in h:
                            cell.setString(set_val)
                        elif "ideal for" in h:
                            cell.setString(ideal_val)
                        elif "main image" in h:
                            cell.setString(var_main_img)
                        elif "swatch image" in h:
                            cell.setString(var_main_img)
                        elif "other image" in h:
                            img_idx = 0
                            for n in range(1, 6):
                                if str(n) in h:
                                    img_idx = n - 1
                                    break
                            cell.setString(extra_imgs[img_idx] if img_idx < len(extra_imgs) else "")
                        elif "description" in h:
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

        # Clear any leftover rows after our variants (up to row 100)
        clean_cols = max(max_col, 75)
        for r_clean in range(current_row, max(current_row + 25, 80)):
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
