#!/usr/bin/env python3
"""
glulando.de — PPTX Parser v2.0
v2.0: Robuste Bild-Extraktion mit Pillow-Fallback wenn LibreOffice fehlt
v1.1: Erkennt PPTX-Sektionen als Module, bessere Titel-Extraktion
Usage: python3 parse-pptx.py <input.pptx> <output_dir>
Output: JSON array to stdout
"""

import sys, json, os, subprocess, shutil

def parse_pptx(pptx_path, output_dir):
    try:
        from pptx import Presentation
    except ImportError:
        print("WARN: python-pptx nicht installiert, Fallback auf ZIP-Parser", file=sys.stderr)
        return extract_text_only(pptx_path, output_dir)

    prs = Presentation(pptx_path)
    sections = extract_sections(prs)
    slides = []
    for i, slide in enumerate(prs.slides):
        slide_data = {
            'slide_number': i + 1, 'title': '', 'text': '',
            'notes': '', 'module': sections.get(i, None), 'image_file': None
        }
        if slide.shapes.title:
            slide_data['title'] = slide.shapes.title.text.strip()
        texts = []
        for shape in slide.shapes:
            if hasattr(shape, 'text') and shape.text.strip():
                texts.append(shape.text.strip())
        slide_data['text'] = '\n'.join(texts)
        if not slide_data['title'] and texts:
            slide_data['title'] = texts[0][:80]
        if slide.has_notes_slide and slide.notes_slide.notes_text_frame:
            slide_data['notes'] = slide.notes_slide.notes_text_frame.text.strip()
        slides.append(slide_data)

    if not sections:
        slides = auto_assign_modules(slides)

    # Slide-Bilder: LibreOffice > Pillow-Fallback
    ok = export_slide_images_libreoffice(pptx_path, output_dir, slides)
    if not ok:
        print("WARN: LibreOffice fehlgeschlagen, Pillow-Fallback", file=sys.stderr)
        export_slide_images_pillow(prs, output_dir, slides)

    return slides


def find_libreoffice():
    """Suche nach LibreOffice Binary"""
    for cmd in ['libreoffice', 'soffice', '/usr/bin/libreoffice', '/usr/bin/soffice']:
        if shutil.which(cmd):
            return cmd
    return None


def export_slide_images_libreoffice(pptx_path, output_dir, slides):
    """Slide-Bilder via LibreOffice PDF-Export + pdftoppm"""
    lo = find_libreoffice()
    if not lo:
        print("WARN: LibreOffice nicht gefunden", file=sys.stderr)
        return False

    if not shutil.which('pdftoppm'):
        print("WARN: pdftoppm nicht gefunden (apt install poppler-utils)", file=sys.stderr)
        return False

    try:
        pdf_name = os.path.splitext(os.path.basename(pptx_path))[0] + '.pdf'
        pdf_path = os.path.join(output_dir, pdf_name)

        r = subprocess.run(
            [lo, '--headless', '--convert-to', 'pdf', '--outdir', output_dir, pptx_path],
            capture_output=True, timeout=120, text=True
        )
        if r.returncode != 0:
            print(f"WARN: LibreOffice exit {r.returncode}: {r.stderr[:200]}", file=sys.stderr)
            return False

        if not os.path.exists(pdf_path):
            print(f"WARN: PDF nicht erstellt: {pdf_path}", file=sys.stderr)
            return False

        r2 = subprocess.run(
            ['pdftoppm', '-png', '-r', '300', pdf_path, os.path.join(output_dir, 'slide')],
            capture_output=True, timeout=120, text=True
        )
        if r2.returncode != 0:
            print(f"WARN: pdftoppm exit {r2.returncode}: {r2.stderr[:200]}", file=sys.stderr)
            os.remove(pdf_path)
            return False

        found = 0
        for slide_data in slides:
            num = slide_data['slide_number']
            for pattern in [f'slide-{num:02d}.png', f'slide-{num}.png',
                            f'slide-{num:03d}.png', f'slide-{num:01d}.png']:
                img_path = os.path.join(output_dir, pattern)
                if os.path.exists(img_path):
                    slide_data['image_file'] = img_path
                    found += 1
                    break

        # Auch nach slide-01, slide-02 suchen (pdftoppm Standard)
        if found == 0:
            all_pngs = sorted([f for f in os.listdir(output_dir) if f.startswith('slide-') and f.endswith('.png')])
            for idx, png in enumerate(all_pngs):
                if idx < len(slides):
                    slides[idx]['image_file'] = os.path.join(output_dir, png)
                    found += 1

        try:
            os.remove(pdf_path)
        except:
            pass

        print(f"INFO: {found}/{len(slides)} Slide-Bilder via LibreOffice extrahiert", file=sys.stderr)
        return found > 0

    except subprocess.TimeoutExpired:
        print("WARN: LibreOffice Timeout (120s)", file=sys.stderr)
        return False
    except Exception as e:
        print(f"WARN: LibreOffice Fehler: {e}", file=sys.stderr)
        return False


def export_slide_images_pillow(prs, output_dir, slides):
    """Fallback: Slide-Bilder mit Pillow rendern (Text + Hintergrund)"""
    try:
        from PIL import Image, ImageDraw, ImageFont
    except ImportError:
        print("WARN: Pillow nicht installiert (pip install Pillow)", file=sys.stderr)
        return

    W, H = 1920, 1080
    fonts = ['/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
             '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
             '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf']
    font_path = None
    for f in fonts:
        if os.path.exists(f):
            font_path = f
            break
    font_reg = None
    for f in ['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
              '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf']:
        if os.path.exists(f):
            font_reg = f
            break

    colors = [
        ((15, 23, 42), (30, 58, 138), (99, 102, 241)),
        ((17, 24, 39), (88, 28, 135), (168, 85, 247)),
        ((2, 44, 34), (6, 95, 70), (16, 185, 129)),
        ((15, 23, 42), (12, 74, 110), (6, 182, 212)),
        ((30, 20, 10), (120, 53, 15), (245, 158, 11)),
    ]

    found = 0
    for slide_data in slides:
        idx = slide_data['slide_number'] - 1
        bg1, bg2, accent = colors[idx % len(colors)]

        img = Image.new('RGB', (W, H), bg1)
        draw = ImageDraw.Draw(img)

        # Gradient
        for y in range(H):
            r = y / H
            c = tuple(int(bg1[j] + (bg2[j] - bg1[j]) * r) for j in range(3))
            draw.line([(0, y), (W, y)], fill=c)

        # Accent circle
        draw.ellipse([W - 280, H - 280, W - 30, H - 30], fill=accent + (80,) if len(accent) == 3 else accent)

        title = slide_data['title'] or f"Folie {slide_data['slide_number']}"
        text = slide_data['text'] or ''
        body_lines = [l.strip() for l in text.split('\n') if l.strip() and l.strip() != title]

        try:
            title_font = ImageFont.truetype(font_path, 48) if font_path else ImageFont.load_default()
            body_font = ImageFont.truetype(font_reg or font_path, 24) if (font_reg or font_path) else ImageFont.load_default()
        except:
            title_font = ImageFont.load_default()
            body_font = ImageFont.load_default()

        # Title
        draw.text((80, 80), title[:60], fill='white', font=title_font)
        draw.rectangle([80, 140, 180, 144], fill=accent)

        # Body text
        y = 180
        for line in body_lines[:12]:
            if y > H - 100:
                break
            wrapped = wrap_text(line, body_font, W - 160, draw)
            for wl in wrapped:
                if y > H - 100:
                    break
                draw.text((80, y), wl, fill=(200, 210, 225), font=body_font)
                y += 34

        # Slide number
        num_font = body_font
        draw.text((W - 100, H - 50), str(slide_data['slide_number']), fill=(150, 160, 180), font=num_font)

        out_path = os.path.join(output_dir, f'slide-{slide_data["slide_number"]:02d}.png')
        img.save(out_path, 'PNG', optimize=True)
        slide_data['image_file'] = out_path
        found += 1

    print(f"INFO: {found}/{len(slides)} Slide-Bilder via Pillow generiert", file=sys.stderr)


def wrap_text(text, font, max_width, draw):
    """Zeilenumbruch fuer Pillow"""
    words = text.split(' ')
    lines, current = [], ''
    for w in words:
        test = f'{current} {w}'.strip() if current else w
        bbox = draw.textbbox((0, 0), test, font=font)
        if bbox[2] - bbox[0] > max_width and current:
            lines.append(current)
            current = w
        else:
            current = test
    if current:
        lines.append(current)
    return lines


def extract_sections(prs):
    sections = {}
    try:
        ns = {'p14': 'http://schemas.microsoft.com/office/powerpoint/2010/main',
              'p': 'http://schemas.openxmlformats.org/presentationml/2006/main'}
        pres_xml = prs.presentation.element
        for ext in pres_xml.findall('.//p:extLst/p:ext', ns):
            sec_lst = ext.findall('.//p14:sectionLst/p14:section', ns)
            if not sec_lst:
                sec_lst = ext.findall('.//{http://schemas.microsoft.com/office/powerpoint/2010/main}section')
            slide_idx = 0
            for sec in sec_lst:
                sec_name = sec.get('name', '').strip()
                if not sec_name:
                    continue
                slide_ids = sec.findall('.//{http://schemas.microsoft.com/office/powerpoint/2010/main}sldId')
                if slide_ids:
                    for sid in slide_ids:
                        sections[slide_idx] = sec_name
                        slide_idx += 1
                else:
                    sections[slide_idx] = sec_name
                    slide_idx += 1
    except Exception:
        pass
    return sections


def auto_assign_modules(slides):
    if len(slides) <= 3:
        for s in slides:
            s['module'] = 'Hauptteil'
        return slides
    total = len(slides)
    slides[0]['module'] = 'Einleitung'
    middle = slides[1:-1] if total > 2 else slides[1:]
    group_size = max(2, min(4, len(middle) // 3 + 1))
    for idx, s in enumerate(middle):
        mod_num = (idx // group_size) + 1
        if idx % group_size == 0:
            s['module'] = f'Modul {mod_num}: {s["title"][:40]}'
        else:
            s['module'] = f'Modul {mod_num}'
    if total > 2:
        slides[-1]['module'] = 'Zusammenfassung'
    return slides


def extract_text_only(pptx_path, output_dir):
    """Fallback ohne python-pptx"""
    import zipfile, xml.etree.ElementTree as ET
    slides = []
    try:
        with zipfile.ZipFile(pptx_path) as z:
            slide_files = sorted([f for f in z.namelist()
                                  if f.startswith('ppt/slides/slide') and f.endswith('.xml')])
            for i, sf in enumerate(slide_files):
                with z.open(sf) as f:
                    tree = ET.parse(f)
                texts = [el.text for el in tree.iter() if el.text and el.text.strip()]
                title = texts[0][:80] if texts else f'Folie {i+1}'
                notes = ''
                nf = sf.replace('slides/slide', 'notesSlides/notesSlide')
                if nf in z.namelist():
                    with z.open(nf) as nfh:
                        ntree = ET.parse(nfh)
                    notes = ' '.join([el.text for el in ntree.iter()
                                      if el.text and el.text.strip()])
                slides.append({
                    'slide_number': i + 1, 'title': title,
                    'text': '\n'.join(texts), 'notes': notes,
                    'module': None, 'image_file': None
                })
    except Exception as e:
        slides = [{'slide_number': 1, 'title': 'Parse-Fehler',
                   'text': str(e), 'notes': '', 'module': None, 'image_file': None}]
    return auto_assign_modules(slides)


if __name__ == '__main__':
    if len(sys.argv) < 3:
        print(json.dumps([{'error': 'Usage: parse-pptx.py <file> <output_dir>'}]))
        sys.exit(1)
    result = parse_pptx(sys.argv[1], sys.argv[2])
    print(json.dumps(result, ensure_ascii=False))
