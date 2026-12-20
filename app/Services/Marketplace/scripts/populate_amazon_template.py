#!/usr/bin/env python3
import sys
import os
import re
import json
import shutil
import zipfile
import tempfile
import xml.etree.ElementTree as ET


NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'
NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'
NS_XML = 'http://www.w3.org/XML/1998/namespace'

ET.register_namespace('', NS_MAIN)
ET.register_namespace('r', NS_REL)


def col_index_to_letters(idx):
    letters = []
    n = idx
    while n > 0:
        n, rem = divmod(n - 1, 26)
        letters.append(chr(65 + rem))
    return ''.join(reversed(letters))


def col_letters_to_index(ref):
    m = re.match(r'^([A-Z]+)', ref or '')
    if not m:
        return 0
    idx = 0
    for ch in m.group(1):
        idx = idx * 26 + (ord(ch) - ord('A') + 1)
    return idx


def xml_safe_str(val):
    s = str(val or '')
    s = s.replace('×', 'x').replace('–', '-').replace('—', '-')
    s = re.sub(r'[\x00-\x08\x0b\x0c\x0e-\x1f]', ' ', s)
    s = re.sub(r'[^\x20-\x7E\u00A0-\u024F\u20B9]+', ' ', s)
    return re.sub(r'\s{2,}', ' ', s).strip()


def sanitize_amazon_title(title, max_repeat=2, limit=200):
    s = xml_safe_str(title)
    if not s:
        return ''
    tokens = s.split(' ')
    counts = {}
    kept = []
    for tok in tokens:
        if not tok:
            continue
        subwords = [w for w in re.findall(r"[a-z0-9]+", tok.lower()) if len(w) >= 2]
        if subwords and any(counts.get(w, 0) >= max_repeat for w in subwords):
            if tok.endswith(')') and kept and not kept[-1].endswith(')'):
                kept[-1] = kept[-1].rstrip(' ,-') + ')'
            continue
        for w in subwords:
            counts[w] = counts.get(w, 0) + 1
        kept.append(tok)
    out = ' '.join(kept)
    out = re.sub(r'\b(with|and|for)\s+(?=[,.)]|$|\()', '', out, flags=re.I)
    out = re.sub(r'\s+([,.)])', r'\1', out)
    out = re.sub(r'\(\s*,?\s*', '(', out)
    out = re.sub(r'\s*,\s*\)', ')', out)
    out = re.sub(r'\(\s*\)', '', out)
    out = re.sub(r'\s{2,}', ' ', out).strip(' ,-')
    return out[:limit].strip()


def normalize_amz_suit_color_map(raw_color):
    allowed = [
        'Beige', 'Black', 'Blue', 'Bronze', 'Brown', 'Clear', 'Gold', 'Green',
        'Grey', 'Metallic', 'Multicolor', 'Off White', 'Orange', 'Pink',
        'Purple', 'Red', 'Silver', 'Turquoise', 'White', 'Yellow',
    ]
    sl = str(raw_color or '').strip().lower()
    for a in allowed:
        if sl == a.lower():
            return a
    if 'off white' in sl or 'off-white' in sl or 'cream' in sl or 'ivory' in sl:
        return 'Off White'
    if 'gray' in sl or 'grey' in sl:
        return 'Grey'
    if 'teal' in sl or 'aqua' in sl or 'turquoise' in sl:
        return 'Turquoise'
    if 'maroon' in sl or 'rust' in sl or 'wine' in sl or 'red' in sl:
        return 'Red'
    if 'magenta' in sl or 'peach' in sl or 'rose' in sl or 'pink' in sl:
        return 'Pink'
    if 'mustard' in sl or 'lime' in sl or 'yellow' in sl:
        return 'Yellow'
    if 'navy' in sl or 'sky' in sl or 'blue' in sl:
        return 'Blue'
    if 'mint' in sl or 'olive' in sl or 'green' in sl:
        return 'Green'
    if 'lavender' in sl or 'violet' in sl or 'purple' in sl:
        return 'Purple'
    if 'brown' in sl or 'chocolate' in sl or 'coffee' in sl:
        return 'Brown'
    if 'orange' in sl:
        return 'Orange'
    if 'black' in sl:
        return 'Black'
    if 'white' in sl:
        return 'White'
    if 'gold' in sl:
        return 'Gold'
    if 'silver' in sl:
        return 'Silver'
    return 'Multicolor'


def normalize_amz_bedsheet_color(raw_color):
    allowed = [
        'Beige', 'Black', 'Blue', 'Brown', 'Cream', 'Gold', 'Gray', 'Green',
        'Multicolor', 'Orange', 'Peach', 'Pink', 'Purple', 'Red', 'Teal',
        'White', 'Yellow',
    ]
    sl = str(raw_color or '').strip().lower()
    for a in allowed:
        if sl == a.lower():
            return a
    if 'off white' in sl or 'off-white' in sl or 'cream' in sl or 'ivory' in sl:
        return 'Cream'
    if 'grey' in sl or 'gray' in sl:
        return 'Gray'
    if 'maroon' in sl or 'red' in sl or 'rust' in sl:
        return 'Red'
    if 'peach' in sl:
        return 'Peach'
    if 'pink' in sl:
        return 'Pink'
    if 'teal' in sl:
        return 'Teal'
    if 'blue' in sl or 'navy' in sl:
        return 'Blue'
    if 'green' in sl:
        return 'Green'
    if 'yellow' in sl or 'mustard' in sl:
        return 'Yellow'
    if 'purple' in sl:
        return 'Purple'
    if 'orange' in sl:
        return 'Orange'
    if 'brown' in sl:
        return 'Brown'
    if 'white' in sl:
        return 'White'
    if 'black' in sl:
        return 'Black'
    return 'Multicolor'


def normalize_amz_apparel_size(raw_size):
    s = str(raw_size or '').strip().upper()
    s = re.sub(r'\s+', ' ', s)
    mapping = {
        'XS': 'XS (x_s)',
        '2XS': '2XS (2x_s)',
        'XXS': '2XS (2x_s)',
        '3XS': '3XS (3x_s)',
        'XXXS': '3XS (3x_s)',
        'S': 'S (s)',
        'SMALL': 'S (s)',
        'M': 'M (m)',
        'MEDIUM': 'M (m)',
        'L': 'L (l)',
        'LARGE': 'L (l)',
        'XL': 'XL',
        'XXL': '2XL (2x_l)',
        'XXLL': '2XL (2x_l)',
        '2XL': '2XL (2x_l)',
        '3XL': '3XL',
        'XXXL': '3XL',
        '4XL': '4XL',
        '5XL': '5XL',
        'FREE SIZE': 'Free Size',
        'FREE': 'Free Size',
        'STANDARD': 'Free Size',
        'ONE SIZE': 'One Size',
    }
    return mapping.get(s, 'Free Size')


def normalize_amz_bedsheet_size(raw_size, ctx_text=''):
    ctx = f"{raw_size} {ctx_text}".lower()
    if 'super king' in ctx or '120' in ctx or ('100' in ctx and '108' in ctx):
        return 'Super King'
    if 'king' in ctx or '108x108' in ctx or '108 x 108' in ctx:
        return 'King (U.K. Standard)'
    if 'queen' in ctx:
        return 'Queen (U.K. Standard)'
    if 'double' in ctx or '90x108' in ctx or '90 x 108' in ctx or '90x100' in ctx:
        return 'Double'
    if 'single' in ctx or '60x90' in ctx:
        return 'Single'
    if 'cot' in ctx or 'crib' in ctx:
        return 'Cot'
    return 'Double'


def normalize_amz_material(raw_mat, is_bedsheet=False):
    sl = str(raw_mat or '').lower()
    if 'cotton blend' in sl or 'blend' in sl:
        return 'Cotton Blend'
    if 'polycotton' in sl or 'poly cotton' in sl:
        return 'Polycotton'
    if 'linen blend' in sl:
        return 'Linen Blend'
    if 'linen' in sl:
        return 'Linen'
    if 'rayon' in sl:
        return 'Rayon'
    if 'silk blend' in sl and not is_bedsheet:
        return 'Silk Blend'
    if 'art silk' in sl and not is_bedsheet:
        return 'Art Silk'
    if 'silk' in sl:
        return 'Silk'
    if 'polyester' in sl:
        return 'Polyester'
    if 'microfib' in sl and is_bedsheet:
        return 'Microfibre'
    if 'wool' in sl:
        return 'Wool'
    return 'Cotton'


def normalize_amz_fabric_type(material_val):
    m = material_val or 'Cotton'
    if m == 'Polycotton':
        return '60% Cotton, 40% Polyester'
    if m == 'Cotton Blend':
        return '80% Cotton, 20% Polyester'
    return f'100% {m}'


def normalize_amz_pattern(raw_pat, is_bedsheet=False):
    sl = str(raw_pat or '').lower()
    if 'solid' in sl or 'plain' in sl:
        return 'Solid'
    if 'floral' in sl or 'flower' in sl or 'phool' in sl or 'gulmohar' in sl or 'gulnaar' in sl:
        return 'Floral'
    if 'paisley' in sl:
        return 'Paisley'
    if 'geometric' in sl or 'mandala' in sl:
        return 'Geometric'
    if 'chevron' in sl or 'zig' in sl:
        return 'Chevron'
    if 'check' in sl:
        return 'Checkered'
    if 'strip' in sl or 'lining' in sl:
        return 'Striped'
    if 'polka' in sl:
        return 'Polka Dots'
    if 'animal' in sl or 'elephant' in sl or 'gajraj' in sl or 'peacock' in sl:
        return 'Animal Print'
    if 'leaf' in sl and is_bedsheet:
        return 'Leaf'
    if 'abstract' in sl and is_bedsheet:
        return 'Abstract'
    if 'ikat' in sl and is_bedsheet:
        return 'Ikat'
    return 'Floral'


def normalize_amz_suit_style(attrs, title_text):
    ctx = f"{attrs.get('style', '')} {title_text}".lower()
    mapping = [
        ('anarkali', 'Anarkali'),
        ('angrakha', 'Angrakha'),
        ('a-line', 'A-Line'),
        ('aline', 'A-Line'),
        ('sharara', 'Sharara'),
        ('gharara', 'Gharara'),
        ('palazzo', 'Palazzo'),
        ('patiala', 'Patiala'),
        ('empire', 'Empire'),
        ('pleated', 'Pleated'),
        ('asymmetric', 'Asymmetric'),
        ('tiered', 'Layered and Tiered'),
    ]
    for needle, val in mapping:
        if needle in ctx:
            return val
    return 'Regular'


def normalize_amz_bottom_style(attrs, title_text):
    ctx = f"{attrs.get('bottom type', '')} {title_text}".lower()
    for needle, val in [
        ('palazzo', 'Palazzo'),
        ('plazzo', 'Palazzo'),
        ('sharara', 'Sharara'),
        ('churidar', 'Churidar'),
        ('patiala', 'Patiala'),
        ('dhoti', 'Dhoti'),
        ('skirt', 'Skirt'),
        ('straight', 'Straight'),
    ]:
        if needle in ctx:
            return val
    return 'Pants'


def normalize_amz_length_desc(attrs, title_text):
    ctx = f"{attrs.get('kurta length', '')} {attrs.get('length', '')} {title_text}".lower()
    if 'floor' in ctx:
        return 'Floor Length'
    if 'ankle' in ctx or 'anarkali' in ctx or 'gown' in ctx:
        return 'Ankle Length'
    if 'full length' in ctx:
        return 'Full Length'
    if 'knee' in ctx:
        return 'Knee Length'
    if 'mid-thigh' in ctx or 'mid thigh' in ctx:
        return 'Mid-thigh'
    if 'waist length' in ctx:
        return 'Waist Length'
    if 'short kurta' in ctx or 'short kurti' in ctx:
        return 'Short Length'
    return 'Calf Length'


def normalize_amz_design_name(attrs, title_text):
    ctx = f"{attrs.get('craft / print', '')} {attrs.get('work', '')} {attrs.get('pattern', '')} {title_text}".lower()
    if 'embroid' in ctx or 'chikan' in ctx or 'mirror' in ctx:
        return 'Embroidered'
    if 'embellish' in ctx or 'sequin' in ctx or 'zari' in ctx or 'gota' in ctx or 'handwork' in ctx:
        return 'Embellished'
    if 'woven' in ctx or 'jacquard' in ctx or 'banarasi' in ctx:
        return 'Woven'
    if 'solid' in ctx or 'plain' in ctx:
        return 'Solid'
    return 'Printed'


def normalize_amz_care(raw_care):
    sl = str(raw_care or '').lower()
    if 'dry clean' in sl:
        return 'Dry Clean Only'
    if 'machine' in sl and 'hand' not in sl:
        return 'Machine Wash'
    return 'Hand Wash Only'


def normalize_amz_sleeve_length(attrs, title_text):
    ctx = f"{attrs.get('sleeve length description', '')} {attrs.get('sleeves', '')} {attrs.get('sleeve length', '')} {attrs.get('sleeve styling', '')} {title_text}".lower()
    if 'sleeveless' in ctx or 'no sleeve' in ctx or 'strap' in ctx:
        return 'Sleeveless'
    if 'short sleeve' in ctx or 'cap sleeve' in ctx:
        return 'Short Sleeve'
    if 'half sleeve' in ctx or 'elbow' in ctx:
        return 'Half Sleeve'
    if 'bracelet' in ctx:
        return 'Bracelet Sleeve'
    if 'long sleeve' in ctx or 'full sleeve' in ctx or 'churidar sleeve' in ctx:
        return 'Long Sleeve'
    if '3/4' in ctx or '3-4' in ctx or 'three-quarter' in ctx or 'three quarter' in ctx:
        return '3/4 Sleeve'
    return '3/4 Sleeve'


def normalize_amz_sleeve_type(attrs, title_text):
    ctx = f"{attrs.get('sleeve type', '')} {attrs.get('sleeve styling', '')} {attrs.get('sleeves', '')} {title_text}".lower()
    mapping = [
        ('balloon', 'Balloon Sleeve'),
        ('batwing', 'Batwing Sleeve'),
        ('kaftan', 'Batwing Sleeve'),
        ('bell', 'Bell Sleeve'),
        ('bishop', 'Bishop Sleeve'),
        ('butterfly', 'Butterfly Sleeve'),
        ('cap sleeve', 'Cap Sleeve'),
        ('cape', 'Cape Sleeve'),
        ('cold shoulder', 'Cold Shoulder Sleeve'),
        ('cold-shoulder', 'Cold Shoulder Sleeve'),
        ('dolman', 'Dolman Sleeve'),
        ('flutter', 'Flutter Sleeve'),
        ('flare', 'Bell Sleeve'),
        ('gather', 'Gathered Sleeve'),
        ('kimono', 'Kimono Sleeve'),
        ('lantern', 'Lantern Sleeve'),
        ('puff', 'Puff Sleeve'),
        ('raglan', 'Raglan Sleeve'),
        ('ruffle', 'Ruffle Sleeve'),
        ('frill', 'Ruffle Sleeve'),
        ('split', 'Split Sleeve'),
        ('tulip', 'Tulip Sleeve'),
        ('cuff', 'Cuff Sleeve'),
    ]
    for needle, val in mapping:
        if needle in ctx:
            return val
    return 'Cuff Sleeve'


def normalize_amz_neck_style(attrs, title_text):
    ctx = f"{attrs.get('neck style', '')} {attrs.get('neckline', '')} {title_text}".lower()
    mapping = [
        ('asymmetric', 'Asymmetric Neck'),
        ('angrakha', 'Asymmetric Neck'),
        ('boat', 'Boat Neck'),
        ('cowl', 'Cowl Neck'),
        ('halter', 'Halter Neck'),
        ('high neck', 'High Neck'),
        ('mandarin', 'High Neck'),
        ('stand collar', 'High Neck'),
        ('chinese collar', 'High Neck'),
        ('collar', 'Notch Neck'),
        ('jewel', 'Jewel Neck'),
        ('keyhole', 'Keyhole Neck'),
        ('leaf', 'Leaf Neck'),
        ('paan', 'Leaf Neck'),
        ('notch', 'Notch Neck'),
        ('off shoulder', 'Off Shoulder Neck'),
        ('one shoulder', 'One Shoulder Neck'),
        ('plunging', 'Plunging Neck'),
        ('scallop', 'Scallop Neck'),
        ('scoop', 'Scoop Neck'),
        ('split', 'Split Neck'),
        ('square', 'Square Neck'),
        ('sweetheart', 'Sweetheart Neck'),
        ('u neck', 'U Neck'),
        ('u-neck', 'U Neck'),
        ('v neck', 'V Neck'),
        ('v-neck', 'V Neck'),
        ('crew', 'Crew Neck'),
        ('round', 'Crew Neck'),
    ]
    for needle, val in mapping:
        if needle in ctx:
            return val
    return 'Crew Neck'


def normalize_amz_embellishment_features(attrs, title_text):
    ctx = f"{attrs.get('embellishment feature', '')} {attrs.get('ornamentation', '')} {attrs.get('craft / print', '')} {attrs.get('pattern', '')} {attrs.get('work', '')} {title_text}".lower()
    mapping = [
        ('mirror', 'Mirror Work'),
        ('sequin', 'Sequin'),
        ('sitara', 'Sequin'),
        ('lace', 'Lace'),
        ('crochet', 'Lace'),
        ('gota', 'Lace'),
        ('bead', 'Bead'),
        ('pearl', 'Bead'),
        ('moti', 'Bead'),
        ('tassel', 'Tassel'),
        ('latkan', 'Tassel'),
        ('rhinestone', 'Rhinestone'),
        ('kundan', 'Rhinestone'),
        ('stone', 'Rhinestone'),
        ('glitter', 'Glitter'),
        ('zari', 'Glitter'),
        ('fringe', 'Fringe'),
        ('bow', 'Bow'),
        ('piping', 'Piping'),
    ]
    found = []
    for needle, val in mapping:
        if needle in ctx and val not in found:
            found.append(val)
        if len(found) >= 2:
            break
    return found or ['Piping']


def normalize_amz_number_of_packs(attrs, title_text):
    raw_packs = str(attrs.get('number of packs') or '').strip()
    m = re.search(r'(\d+)', raw_packs)
    if m and 1 <= int(m.group(1)) <= 100:
        return int(m.group(1))
    m_title = re.search(r'\bpack\s+of\s+(\d+)\b', str(title_text or ''), re.I)
    if m_title and 1 <= int(m_title.group(1)) <= 100:
        return int(m_title.group(1))
    return 1


def normalize_amz_chest_size_inches(raw_size, attrs):
    s = re.sub(r'\s+', ' ', str(raw_size or '').strip().upper())
    size_map = {
        '3XS': 30, 'XXXS': 30,
        '2XS': 32, 'XXS': 32,
        'XS': 34,
        'S': 36, 'SMALL': 36,
        'M': 38, 'MEDIUM': 38,
        'L': 40, 'LARGE': 40,
        'XL': 42,
        '2XL': 44, 'XXL': 44, 'XXLL': 44,
        '3XL': 46, 'XXXL': 46,
        '4XL': 48,
        '5XL': 50,
    }
    if s in size_map:
        return size_map[s]
    raw_chest = str(attrs.get('chest size') or '').strip()
    m = re.search(r'(\d{2}(?:\.\d+)?)', raw_chest)
    if m:
        val = float(m.group(1))
        if 24 <= val <= 70:
            return int(val) if val.is_integer() else val
    return 40


def resolve_bedsheet_cm(attrs, size_label, *sources):
    for src in sources:
        if not src:
            continue
        m = re.search(r'(\d{2,3})\s*[x×*]\s*(\d{2,3})', str(src))
        if m:
            a, b = int(m.group(1)), int(m.group(2))
            if 40 <= a <= 150 and 50 <= b <= 150:
                return int(round(a * 2.54)), int(round(b * 2.54))
            if a > 120 and b > 140:
                return a, b
    defaults = {
        'Single': (152, 229),
        'Double': (229, 254),
        'Queen (U.K. Standard)': (229, 254),
        'King (U.K. Standard)': (254, 274),
        'Super King': (274, 274),
        'Cot': (110, 140),
    }
    return defaults.get(size_label, (229, 254))


def extract_bullets(key_features, desc, fallback_list):
    bullets = []
    if key_features:
        for part in re.split(r'\s*::\s*|\r?\n', str(key_features)):
            clean = xml_safe_str(part)
            if clean and len(clean) >= 6:
                bullets.append(clean[:480])
    if len(bullets) < 3 and desc:
        for sent in re.split(r'(?<=[.!?])\s+', xml_safe_str(desc)):
            s = sent.strip()
            if len(s) >= 20 and s not in bullets:
                bullets.append(s[:480])
            if len(bullets) >= 5:
                break
    for fb in fallback_list:
        if len(bullets) >= 5:
            break
        if fb not in bullets:
            bullets.append(fb)
    return bullets[:5]


def sanitize_generic_keyword(raw_kw, fallback_kw):
    s = xml_safe_str(str(raw_kw or fallback_kw).replace('::', ' ').replace(',', ' '))
    s = re.sub(r'\s+', ' ', s).strip()
    # Amazon limits generic_keyword to 249 bytes
    encoded = s.encode('utf-8')[:240]
    return encoded.decode('utf-8', errors='ignore').rsplit(' ', 1)[0] or s[:200]


def populate_amazon_template(xlsm_path, json_path):
    if not os.path.exists(xlsm_path):
        print(f"Error: Template file does not exist: {xlsm_path}", file=sys.stderr)
        sys.exit(1)
    if not os.path.exists(json_path):
        print(f"Error: Payload JSON does not exist: {json_path}", file=sys.stderr)
        sys.exit(1)

    with open(json_path, 'r', encoding='utf-8') as f:
        payload = json.load(f)

    product_list = payload.get('products') or []
    requested_kind = str(payload.get('template_kind', 'salwar_suit')).lower()
    is_bedsheet = requested_kind == 'bedsheet'
    brand_override = xml_safe_str(payload.get('brand_override') or '')
    shipping_template = xml_safe_str(payload.get('shipping_template') or 'Migrated Template') or 'Migrated Template'
    if not product_list:
        print("Error: No products in payload", file=sys.stderr)
        sys.exit(1)

    with zipfile.ZipFile(xlsm_path, 'r') as zin:
        wb_root = ET.fromstring(zin.read('xl/workbook.xml'))
        rels_root = ET.fromstring(zin.read('xl/_rels/workbook.xml.rels'))
        rel_map = {r.attrib.get('Id'): r.attrib.get('Target', '') for r in rels_root}

        template_target = None
        for sh in wb_root.findall(f'.//{{{NS_MAIN}}}sheet'):
            if sh.attrib.get('name', '').strip().lower() == 'template':
                target = rel_map.get(sh.attrib.get(f'{{{NS_REL}}}id'), '').lstrip('/')
                if not target.startswith('xl/'):
                    target = 'xl/' + target
                template_target = target
                break
        if not template_target:
            print("Error: 'Template' worksheet not found in Amazon .xlsm file", file=sys.stderr)
            sys.exit(1)

        ss_root = ET.fromstring(zin.read('xl/sharedStrings.xml'))
        shared_strings = []
        string_to_idx = {}
        for si in ss_root.findall(f'{{{NS_MAIN}}}si'):
            txt = ''.join(t.text or '' for t in si.iter(f'{{{NS_MAIN}}}t'))
            idx = len(shared_strings)
            shared_strings.append(txt)
            if txt not in string_to_idx:
                string_to_idx[txt] = idx

        def get_ss_idx(txt):
            s = str(txt)
            if s in string_to_idx:
                return string_to_idx[s]
            idx = len(shared_strings)
            shared_strings.append(s)
            string_to_idx[s] = idx
            si = ET.SubElement(ss_root, f'{{{NS_MAIN}}}si')
            t_el = ET.SubElement(si, f'{{{NS_MAIN}}}t')
            if s != s.strip() or '\n' in s:
                t_el.set(f'{{{NS_XML}}}space', 'preserve')
            t_el.text = s
            return idx

        tpl_root = ET.fromstring(zin.read(template_target))
        sheet_data = tpl_root.find(f'{{{NS_MAIN}}}sheetData')
        if sheet_data is None:
            print("Error: sheetData missing in Template worksheet", file=sys.stderr)
            sys.exit(1)

        existing_rows = sheet_data.findall(f'{{{NS_MAIN}}}row')
        row5_map = {}
        max_col = 1
        for row_el in list(existing_rows):
            r_num = int(row_el.attrib.get('r', '0') or 0)
            if r_num == 5:
                for c_el in row_el.findall(f'{{{NS_MAIN}}}c'):
                    c_idx = col_letters_to_index(c_el.attrib.get('r', ''))
                    max_col = max(max_col, c_idx)
                    v_el = c_el.find(f'{{{NS_MAIN}}}v')
                    if v_el is not None and v_el.text is not None:
                        if c_el.attrib.get('t') == 's':
                            key = shared_strings[int(v_el.text)]
                        else:
                            key = v_el.text
                        key = str(key or '').strip()
                        if key:
                            row5_map[key] = c_idx
            elif r_num >= 7:
                sheet_data.remove(row_el)

        # Fallback key index lookups
        def find_col(*exact_keys):
            for k in exact_keys:
                if k in row5_map:
                    return row5_map[k]
            return None

        rows_to_write = []
        seen_titles = {}

        for item in product_list:
            prod = item.get('product') or {}
            variants = item.get('variants') or []
            global_imgs = item.get('images') or []
            attrs = {str(k).lower(): str(v) for k, v in (item.get('attributes') or prod.get('attributes') or {}).items() if v not in (None, '')}
            if not variants:
                continue

            product_type = 'BED_LINEN_SET' if is_bedsheet else 'SALWAR_SUIT_SET'
            prod_brand = xml_safe_str(prod.get('brand') or 'Dhansree') or 'Dhansree'
            brand_name = brand_override or prod_brand
            raw_title = xml_safe_str(prod.get('name') or ('Dhansree Cotton Bedsheet Set' if is_bedsheet else 'Dhansree Women Kurta Suit Set'))[:200]
            title_dedup_key = f"{brand_name.lower()}||{' '.join(raw_title.lower().split())}"
            if title_dedup_key in seen_titles:
                seen_titles[title_dedup_key] += 1
                first_sku = xml_safe_str(variants[0].get('sku') or '')
                style_val = xml_safe_str(prod.get('style_code') or '')
                m_des = re.search(r'(?:^|[-_\d])(D\d+)(?:[-_]|$)', f"{style_val} {first_sku}", flags=re.I)
                if m_des:
                    diff_token = f"Design {m_des.group(1).upper()}"
                elif style_val and '-' not in style_val and len(style_val) <= 20:
                    diff_token = style_val
                else:
                    diff_token = f"Design {seen_titles[title_dedup_key]}"
                base_room = max(40, 200 - len(diff_token) - 3)
                raw_title = xml_safe_str(f"{raw_title[:base_room].rstrip()} ({diff_token})")[:200]
            else:
                seen_titles[title_dedup_key] = 1
            model_name_val = xml_safe_str(re.sub(r'^(dhansree|dhanshree)\s+', '', raw_title, flags=re.I))[:80] or xml_safe_str(prod.get('style_code') or raw_title)[:80]
            desc = xml_safe_str(prod.get('description') or raw_title)[:1950]

            fallback_bullets = (
                [
                    'Crafted from soft breathable pure cotton fabric for everyday bedroom coziness.',
                    'Set includes 1 flat double/king bedsheet and 2 matching pillow covers.',
                    'Vibrant colour-fast traditional prints suitable for all-season home decor.',
                    'Easy gentle hand wash or mild machine wash maintenance.',
                ]
                if is_bedsheet
                else [
                    'Crafted from comfortable breathable ethnic fabric ideal for casual and festive wear.',
                    'Thoughtfully tailored kurta set paired with coordinated bottom wear for effortless styling.',
                    'Versatile traditional design suitable for family gatherings, celebrations, and office wear.',
                    'Gentle hand wash recommended to retain fabric sheen and detailing.',
                ]
            )
            bullets = extract_bullets(prod.get('key_features', ''), desc, fallback_bullets)
            keywords = sanitize_generic_keyword(
                prod.get('keywords', ''),
                'cotton bedsheet double king pillow cover set' if is_bedsheet else 'women ethnic kurta suit set dupatta cotton'
            )

            material_val = normalize_amz_material(attrs.get('fabric') or attrs.get('material') or 'Cotton', is_bedsheet=is_bedsheet)
            fabric_type_val = normalize_amz_fabric_type(material_val)
            pattern_val = normalize_amz_pattern(attrs.get('craft / print') or attrs.get('pattern') or raw_title, is_bedsheet=is_bedsheet)
            length_desc_val = normalize_amz_length_desc(attrs, raw_title)
            design_name_val = normalize_amz_design_name(attrs, raw_title)
            care_val = normalize_amz_care(attrs.get('wash care') or attrs.get('care instructions') or '')
            sleeve_len_val = normalize_amz_sleeve_length(attrs, raw_title)
            sleeve_type_val = normalize_amz_sleeve_type(attrs, raw_title)
            neck_style_val = normalize_amz_neck_style(attrs, raw_title)
            embellishment_vals = normalize_amz_embellishment_features(attrs, raw_title)
            packs_val = normalize_amz_number_of_packs(attrs, raw_title)
            hsn_code = xml_safe_str(prod.get('hsn') or ('630221' if is_bedsheet else '6211'))

            gst_bps = int(prod.get('gst_rate_bps') or 500)
            if gst_bps == 0:
                tax_code = 'A_GEN_EXEMPT'
            elif gst_bps <= 500:
                tax_code = 'A_GEN_REDUCED'
            elif gst_bps <= 1200:
                tax_code = 'A_GEN_STANDARD'
            else:
                tax_code = 'A_GEN_PEAK'

            browse_node = (
                'Home & Kitchen > Home Furnishing > Bedding & Linen > Bedsheets & Pillowcases > Sheet & Pillowcase Sets (1380448031)'
                if is_bedsheet
                else 'Clothing & Accessories > Women > Ethnic Wear > Salwar Suits (3723380031)'
            )

            has_parent = len(variants) > 1
            parent_sku = xml_safe_str(f"DS-AMZ-P{prod.get('id', 1)}")[:40]
            prepped_bedsheet_keys = []
            bedsheet_needs_set_name = False
            if is_bedsheet and has_parent:
                seen_cs = set()
                seen_set_names = set()
                for v_i, var in enumerate(variants):
                    rc = var.get('brand_color') or var.get('color') or prod.get('color') or 'Multicolor'
                    rs = var.get('raw_size') or var.get('size') or 'Double'
                    ac = normalize_amz_bedsheet_color(rc)
                    asz = normalize_amz_bedsheet_size(rs, f"{raw_title} {prod.get('dimensions', '')}")
                    if (ac, asz) in seen_cs:
                        bedsheet_needs_set_name = True
                    seen_cs.add((ac, asz))
                    cand = xml_safe_str(var.get('brand_color') or var.get('color') or var.get('sku') or f"Design {v_i + 1}")[:40]
                    if not cand or cand in seen_set_names:
                        cand = xml_safe_str(f"{cand or 'Design'}-{v_i + 1}")[:40]
                    seen_set_names.add(cand)
                    prepped_bedsheet_keys.append((ac, asz, cand))
            variation_theme = ('COLOR/SIZE/SET_NAME' if bedsheet_needs_set_name else 'COLOR/SIZE') if is_bedsheet else 'SIZE/COLOR'

            unique_global_imgs = []
            for u in global_imgs:
                if u and u not in unique_global_imgs:
                    unique_global_imgs.append(u)

            def common_product_cells(title_val, main_img, extra_imgs):
                cells = {}
                def put(key, val, as_num=False):
                    if val is None or str(val).strip() == '':
                        return
                    col = find_col(key)
                    if col is not None:
                        cells[col] = (val if as_num else xml_safe_str(val), as_num)

                put('product_type#1.value', product_type)
                put('::record_action', 'Create or Replace (Full Update)')
                put('item_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', sanitize_amazon_title(title_val))
                put('brand[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', brand_name)
                put('recommended_browse_nodes[marketplace_id=A21TJRUUN4KGV]#1.value', browse_node)
                put('manufacturer[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', prod_brand)
                put('rtip_manufacturer_contact_information#1.value', 'Dhansree, C-197 Murlipura Scheme, Jaipur, Rajasthan - 302039')
                put('importer_contact_information[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Dhansree, C-197 Murlipura Scheme, Jaipur, Rajasthan - 302039')
                put('packer_contact_information[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Dhansree, C-197 Murlipura Scheme, Jaipur, Rajasthan - 302039')
                put('product_description[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', desc)
                for b_idx, b_val in enumerate(bullets, 1):
                    put(f'bullet_point[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#{b_idx}.value', b_val)
                put('generic_keyword[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', keywords)
                put('material[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', material_val)
                put('fabric_type[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', fabric_type_val)
                put('pattern[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', pattern_val)
                put('care_instructions[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', care_val)
                put('country_of_origin[marketplace_id=A21TJRUUN4KGV]#1.value', 'India')
                put('supplier_declared_dg_hz_regulation[marketplace_id=A21TJRUUN4KGV]#1.value', 'Not Applicable')
                put('batteries_required[marketplace_id=A21TJRUUN4KGV]#1.value', 'No')
                put('external_product_information[marketplace_id=A21TJRUUN4KGV]#1.entity', 'HSN Code')
                put('external_product_information[marketplace_id=A21TJRUUN4KGV]#1.value', hsn_code)
                put('main_product_image_locator[marketplace_id=A21TJRUUN4KGV]#1.media_location', main_img)
                for img_i, img_url in enumerate(extra_imgs[:8], 1):
                    put(f'other_product_image_locator_{img_i}[marketplace_id=A21TJRUUN4KGV]#1.media_location', img_url)

                if is_bedsheet:
                    put('item_type_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Bedsheet Set')
                    put('style[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Traditional')
                    put('weave_type[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Percale')
                    put('included_components[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Flat Sheet')
                    put('included_components[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#2.value', 'Pillowcase')
                    put('number_of_items[marketplace_id=A21TJRUUN4KGV]#1.value', 3, as_num=True)
                    put('number_of_pieces[marketplace_id=A21TJRUUN4KGV]#1.value', 3, as_num=True)
                    put('number_of_packs[marketplace_id=A21TJRUUN4KGV]#1.value', packs_val, as_num=True)
                    put('pillowcase_quantity[marketplace_id=A21TJRUUN4KGV]#1.value', 2, as_num=True)
                    tc_digits = ''.join(ch for ch in str(attrs.get('thread count', '144')) if ch.isdigit()) or '144'
                    put('thread[marketplace_id=A21TJRUUN4KGV]#1.count#1.value', int(tc_digits), as_num=True)
                    if material_val == 'Cotton':
                        put('percent_cotton[marketplace_id=A21TJRUUN4KGV]#1.value', 100, as_num=True)
                    put('compliance_bed_linen_set_components[marketplace_id=A21TJRUUN4KGV]#1.value', 'Bed Sheet and Pillow Case')
                    put('compliance_weave_type[marketplace_id=A21TJRUUN4KGV]#1.value', 'Woven')
                    put('compliance_outer_surface_material[marketplace_id=A21TJRUUN4KGV]#1.value', 'Cotton' if material_val == 'Cotton' else 'Other Textile')
                    put('compliance_manufacturing_method[marketplace_id=A21TJRUUN4KGV]#1.value', 'Power Looms')
                    put('compliance_is_printed[marketplace_id=A21TJRUUN4KGV]#1.value', 'No' if pattern_val == 'Solid' else 'Yes')
                    put('compliance_is_handmade[marketplace_id=A21TJRUUN4KGV]#1.value', 'No')
                    put('compliance_dyeing_technique[marketplace_id=A21TJRUUN4KGV]#1.value', 'Other Than Hand-Printed Batik')
                    put('compliance_printing_method[marketplace_id=A21TJRUUN4KGV]#1.value', 'Other')
                else:
                    put('item_type_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Salwar Suit Set')
                    put('department[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Womens')
                    put('target_gender[marketplace_id=A21TJRUUN4KGV]#1.value', 'Female')
                    put('age_range_description[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Adult')
                    put('style[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', normalize_amz_suit_style(attrs, raw_title))
                    put('bottom_style[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', normalize_amz_bottom_style(attrs, raw_title))
                    put('fit_type[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Regular')
                    put('special_size_type[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Standard')
                    put('occasion_type[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'Ceremony' if 'festive' in raw_title.lower() or 'party' in raw_title.lower() else 'Casual')
                    put('included_components[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', 'With Dupatta' if 'dupatta' in raw_title.lower() else 'Kurta')
                    put('number_of_items[marketplace_id=A21TJRUUN4KGV]#1.value', 3 if 'dupatta' in raw_title.lower() else 2, as_num=True)
                    put('number_of_packs[marketplace_id=A21TJRUUN4KGV]#1.value', packs_val, as_num=True)
                    put('sleeve[marketplace_id=A21TJRUUN4KGV]#1.length_description#1.value', sleeve_len_val)
                    put('sleeve[marketplace_id=A21TJRUUN4KGV]#1.type[language_tag=en_IN]#1.value', sleeve_type_val)
                    put('neck[marketplace_id=A21TJRUUN4KGV]#1.neck_style[language_tag=en_IN]#1.value', neck_style_val)
                    for emb_i, emb_val in enumerate(embellishment_vals[:5], 1):
                        put(f'embellishment_feature[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#{emb_i}.value', emb_val)

                return cells

            if has_parent:
                p_main = unique_global_imgs[0] if unique_global_imgs else ''
                p_cells = common_product_cells(raw_title, p_main, unique_global_imgs[1:])
                def p_put(key, val, as_num=False):
                    if val is None or str(val).strip() == '':
                        return
                    col = find_col(key)
                    if col is not None:
                        p_cells[col] = (val if as_num else xml_safe_str(val), as_num)

                p_put('contribution_sku#1.value', parent_sku)
                p_put('parentage_level[marketplace_id=A21TJRUUN4KGV]#1.value', 'Parent')
                p_put('variation_theme#1.name', variation_theme)
                p_put('skip_offer[marketplace_id=A21TJRUUN4KGV]#1.value', 'Yes')
                p_put('amzn1.volt.ca.product_id_type', 'GTIN Exempt')
                p_put('model_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', model_name_val)
                if is_bedsheet:
                    p_put('model_number[marketplace_id=A21TJRUUN4KGV]#1.value', xml_safe_str(prod.get('style_code') or parent_sku)[:40])
                rows_to_write.append(p_cells)

            for v_idx, var in enumerate(variants):
                sku = xml_safe_str(var.get('sku') or f"DS-AMZ-{prod.get('id', 1)}-{v_idx}")[:40]
                sp = float(var.get('price') or 999)
                mrp = max(sp, float(var.get('mrp') or round(sp * 1.4)))
                stock = max(0, int(round(float(var.get('stock') or 10))))
                wt_grams = max(50, int(round(float(var.get('weight_kg') or (0.85 if is_bedsheet else 0.25)) * 1000)))

                var_imgs = var.get('images') or unique_global_imgs
                unique_var_imgs = []
                for u in var_imgs:
                    if u and u not in unique_var_imgs:
                        unique_var_imgs.append(u)
                v_main = unique_var_imgs[0] if unique_var_imgs else (unique_global_imgs[0] if unique_global_imgs else '')
                v_extra = unique_var_imgs[1:]

                raw_color = var.get('brand_color') or var.get('color') or prod.get('color') or 'Multicolor'
                raw_size = var.get('raw_size') or var.get('size') or ('Double' if is_bedsheet else 'Free Size')

                bedsheet_set_name = None
                if is_bedsheet:
                    if prepped_bedsheet_keys:
                        amz_color, amz_size, bedsheet_set_name = prepped_bedsheet_keys[v_idx]
                    else:
                        amz_color = normalize_amz_bedsheet_color(raw_color)
                        amz_size = normalize_amz_bedsheet_size(raw_size, f"{raw_title} {prod.get('dimensions', '')}")
                    suffix_parts = [amz_size]
                    if var.get('brand_color') and str(var.get('brand_color')) not in suffix_parts:
                        suffix_parts.append(str(var.get('brand_color')))
                    child_title = xml_safe_str(f"{raw_title} ({', '.join(suffix_parts)})" if has_parent else raw_title)[:200]
                else:
                    amz_color_map = normalize_amz_suit_color_map(raw_color)
                    amz_color_val = xml_safe_str(raw_color)[:50] or amz_color_map
                    amz_size_val = normalize_amz_apparel_size(raw_size)
                    child_title = xml_safe_str(f"{raw_title} ({amz_color_val}, {raw_size})" if has_parent else raw_title)[:200]

                c_cells = common_product_cells(child_title, v_main, v_extra)

                def c_put(key, val, as_num=False):
                    if val is None or str(val).strip() == '':
                        return
                    col = find_col(key)
                    if col is not None:
                        c_cells[col] = (val if as_num else xml_safe_str(val), as_num)

                c_put('contribution_sku#1.value', sku)
                if has_parent:
                    c_put('parentage_level[marketplace_id=A21TJRUUN4KGV]#1.value', 'Child')
                    c_put('child_parent_sku_relationship[marketplace_id=A21TJRUUN4KGV]#1.parent_sku', parent_sku)
                    c_put('variation_theme#1.name', variation_theme)

                part_or_model = xml_safe_str(var.get('style_code') or sku)[:40]
                c_put('skip_offer[marketplace_id=A21TJRUUN4KGV]#1.value', 'No')
                c_put('amzn1.volt.ca.product_id_type', 'GTIN Exempt')
                c_put('model_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', model_name_val)
                if is_bedsheet:
                    c_put('model_number[marketplace_id=A21TJRUUN4KGV]#1.value', part_or_model)
                c_put('part_number[marketplace_id=A21TJRUUN4KGV]#1.value', part_or_model)
                c_put('condition_type[marketplace_id=A21TJRUUN4KGV]#1.value', 'New')
                c_put('product_tax_code#1.value', tax_code)
                c_put('merchant_shipping_group[marketplace_id=A21TJRUUN4KGV]#1.value', shipping_template)
                c_put('fulfillment_availability#1.fulfillment_channel_code', 'Fulfillment by Merchant (Default)')
                c_put('fulfillment_availability#1.quantity', stock, as_num=True)
                c_put('fulfillment_availability#1.lead_time_to_ship_max_days', 2, as_num=True)
                c_put('purchasable_offer[marketplace_id=A21TJRUUN4KGV][audience=ALL]#1.our_price#1.schedule#1.value_with_tax', round(sp, 2), as_num=True)
                c_put('purchasable_offer[marketplace_id=A21TJRUUN4KGV][audience=ALL]#1.maximum_retail_price#1.schedule#1.value_with_tax', round(mrp, 2), as_num=True)
                c_put('unit_count[marketplace_id=A21TJRUUN4KGV]#1.value', 1, as_num=True)
                c_put('unit_count[marketplace_id=A21TJRUUN4KGV]#1.type[language_tag=en_IN].value', 'Count')

                c_put('item_weight[marketplace_id=A21TJRUUN4KGV]#1.value', wt_grams, as_num=True)
                c_put('item_weight[marketplace_id=A21TJRUUN4KGV]#1.unit', 'Grams')
                c_put('item_package_weight[marketplace_id=A21TJRUUN4KGV]#1.value', wt_grams, as_num=True)
                c_put('item_package_weight[marketplace_id=A21TJRUUN4KGV]#1.unit', 'Grams')
                c_put('item_package_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.value', 32 if is_bedsheet else 30, as_num=True)
                c_put('item_package_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit', 'Centimeters')
                c_put('item_package_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.value', 26 if is_bedsheet else 25, as_num=True)
                c_put('item_package_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.unit', 'Centimeters')
                c_put('item_package_dimensions[marketplace_id=A21TJRUUN4KGV]#1.height.value', 6 if is_bedsheet else 4, as_num=True)
                c_put('item_package_dimensions[marketplace_id=A21TJRUUN4KGV]#1.height.unit', 'Centimeters')

                if is_bedsheet:
                    w_cm, l_cm = resolve_bedsheet_cm(attrs, amz_size, prod.get('dimensions', ''), raw_title)
                    c_put('color[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', amz_color)
                    c_put('size[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', amz_size)
                    if bedsheet_needs_set_name and bedsheet_set_name:
                        c_put('set_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', bedsheet_set_name)
                    c_put('item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.value', l_cm, as_num=True)
                    c_put('item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit', 'Centimetres')
                    c_put('item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.value', w_cm, as_num=True)
                    c_put('item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.unit', 'Centimetres')
                    c_put('item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.height.value', 2, as_num=True)
                    c_put('item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.height.unit', 'Centimetres')
                    c_put('flat_sheet_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.value', l_cm, as_num=True)
                    c_put('flat_sheet_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit', 'Centimeters')
                    c_put('flat_sheet_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.value', w_cm, as_num=True)
                    c_put('flat_sheet_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.unit', 'Centimeters')
                    c_put('pillowcase_width[marketplace_id=A21TJRUUN4KGV]#1.value', 46, as_num=True)
                    c_put('pillowcase_width[marketplace_id=A21TJRUUN4KGV]#1.unit', 'Centimetres')
                    c_put('pillowcase_length[marketplace_id=A21TJRUUN4KGV]#1.value', 69, as_num=True)
                    c_put('pillowcase_length[marketplace_id=A21TJRUUN4KGV]#1.unit', 'Centimetres')
                else:
                    chest_inches = normalize_amz_chest_size_inches(raw_size, attrs)
                    c_put('color[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.standardized_values#1', amz_color_map)
                    c_put('color[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', amz_color_val)
                    if amz_size_val not in ('Free Size', 'One Size'):
                        c_put('apparel_size[marketplace_id=A21TJRUUN4KGV]#1.size_system', 'IN')
                        c_put('apparel_size[marketplace_id=A21TJRUUN4KGV]#1.size_class', 'Alpha')
                    c_put('apparel_size[marketplace_id=A21TJRUUN4KGV]#1.size', amz_size_val)
                    c_put('chest[marketplace_id=A21TJRUUN4KGV]#1.size#1.value', chest_inches, as_num=True)
                    c_put('chest[marketplace_id=A21TJRUUN4KGV]#1.size#1.unit', 'Inches')
                    c_put('item_length_description[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', length_desc_val)
                    c_put('design_name[marketplace_id=A21TJRUUN4KGV][language_tag=en_IN]#1.value', design_name_val)
                    c_put('item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.value', 30, as_num=True)
                    c_put('item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.length.unit', 'Centimetres')
                    c_put('item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.value', 25, as_num=True)
                    c_put('item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.width.unit', 'Centimetres')
                    c_put('item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.height.value', 3, as_num=True)
                    c_put('item_dimensions[marketplace_id=A21TJRUUN4KGV]#1.height.unit', 'Centimetres')

                rows_to_write.append(c_cells)

        # Build XML <row r="7+"> elements
        current_row_num = 7
        for cell_map in rows_to_write:
            row_el = ET.SubElement(sheet_data, f'{{{NS_MAIN}}}row')
            row_el.set('r', str(current_row_num))
            for col_idx in sorted(cell_map.keys()):
                val, is_num = cell_map[col_idx]
                c_ref = f"{col_index_to_letters(col_idx)}{current_row_num}"
                c_el = ET.SubElement(row_el, f'{{{NS_MAIN}}}c')
                c_el.set('r', c_ref)
                if is_num:
                    v_el = ET.SubElement(c_el, f'{{{NS_MAIN}}}v')
                    v_el.text = str(val)
                else:
                    c_el.set('t', 's')
                    v_el = ET.SubElement(c_el, f'{{{NS_MAIN}}}v')
                    v_el.text = str(get_ss_idx(val))
            current_row_num += 1

        last_row = max(6, current_row_num - 1)
        dim_el = tpl_root.find(f'{{{NS_MAIN}}}dimension')
        if dim_el is not None:
            dim_el.set('ref', f"A1:{col_index_to_letters(max_col)}{last_row}")

        ss_root.set('count', str(len(shared_strings)))
        ss_root.set('uniqueCount', str(len(shared_strings)))

        new_ss_bytes = ET.tostring(ss_root, encoding='utf-8', xml_declaration=True)
        new_tpl_bytes = ET.tostring(tpl_root, encoding='utf-8', xml_declaration=True)

        tmp_out = xlsm_path + '.tmp'
        with zipfile.ZipFile(xlsm_path, 'r') as z_in, zipfile.ZipFile(tmp_out, 'w', compression=zipfile.ZIP_DEFLATED) as z_out:
            for item_info in z_in.infolist():
                if item_info.filename == 'xl/sharedStrings.xml':
                    z_out.writestr(item_info, new_ss_bytes)
                elif item_info.filename == template_target:
                    z_out.writestr(item_info, new_tpl_bytes)
                else:
                    z_out.writestr(item_info, z_in.read(item_info.filename))

    shutil.move(tmp_out, xlsm_path)
    print("SUCCESS")


if __name__ == '__main__':
    if len(sys.argv) < 3:
        print("Usage: populate_amazon_template.py <template.xlsm> <product_data.json>", file=sys.stderr)
        sys.exit(1)
    populate_amazon_template(sys.argv[1], sys.argv[2])
