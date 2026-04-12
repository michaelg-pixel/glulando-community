#!/usr/bin/env python3
"""
glulando.de — PPTX Parser v2.2
v2.2: FIX cwd=/tmp fuer LibreOffice unter PHP-FPM (cd-Fehler behoben)
v2.1: HOME env, UserInstallation, DPI 150
Usage: python3 parse-pptx.py <input.pptx> <output_dir>
Output: JSON array to stdout
"""

import sys, json, os, subprocess, shutil, tempfile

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
        sd = {'slide_number': i + 1, 'title': '', 'text': '', 'notes': '', 'module': sections.get(i, None), 'image_file': None}
        if slide.shapes.title:
            sd['title'] = slide.shapes.title.text.strip()
        texts = []
        for shape in slide.shapes:
            if hasattr(shape, 'text') and shape.text.strip():
                texts.append(shape.text.strip())
        sd['text'] = '\n'.join(texts)
        if not sd['title'] and texts:
            sd['title'] = texts[0][:80]
        if slide.has_notes_slide and slide.notes_slide.notes_text_frame:
            sd['notes'] = slide.notes_slide.notes_text_frame.text.strip()
        slides.append(sd)

    if not sections:
        slides = auto_assign_modules(slides)

    ok = export_slide_images_libreoffice(pptx_path, output_dir, slides)
    if not ok:
        print("WARN: LibreOffice fehlgeschlagen, Pillow-Fallback", file=sys.stderr)
        export_slide_images_pillow(prs, output_dir, slides)

    return slides


def find_libreoffice():
    for cmd in ['/usr/bin/libreoffice', '/usr/bin/soffice', 'libreoffice', 'soffice']:
        if shutil.which(cmd):
            return cmd
    return None


def export_slide_images_libreoffice(pptx_path, output_dir, slides):
    """Slide-Bilder via LibreOffice PDF-Export + pdftoppm — v2.2 PHP-FPM safe"""
    lo = find_libreoffice()
    if not lo:
        print("WARN: LibreOffice nicht gefunden", file=sys.stderr)
        return False
    if not shutil.which('pdftoppm'):
        print("WARN: pdftoppm nicht gefunden", file=sys.stderr)
        return False

    lo_profile = tempfile.mkdtemp(prefix='lo_profile_')
    env = os.environ.copy()
    env['HOME'] = lo_profile

    try:
        pdf_name = os.path.splitext(os.path.basename(pptx_path))[0] + '.pdf'
        pdf_path = os.path.join(output_dir, pdf_name)

        # v2.2: cwd=lo_profile — LibreOffice Launcher macht cd ins CWD,
        # PHP-FPM CWD ist oft nicht zugreifbar => "cd: can't cd to ..."
        timeout_lo = max(240, len(slides) * 25)
        print(f"INFO: LibreOffice starten: {lo} DPI=150 timeout={timeout_lo}s slides={len(slides)}", file=sys.stderr)
        r = subprocess.run(
            [lo, '--headless', '--norestore',
             f'-env:UserInstallation=file://{lo_profile}',
             '--convert-to', 'pdf', '--outdir', output_dir, pptx_path],
            capture_output=True, timeout=timeout_lo, text=True,
            env=env, cwd=lo_profile
        )
        if r.returncode != 0:
            print(f"WARN: LibreOffice exit {r.returncode}: {r.stderr[:300]}", file=sys.stderr)
            return False
        if not os.path.exists(pdf_path):
            # Manchmal erzeugt LO den PDF-Namen anders
            pdfs = [f for f in os.listdir(output_dir) if f.endswith('.pdf')]
            if pdfs:
                pdf_path = os.path.join(output_dir, pdfs[0])
                print(f"INFO: PDF gefunden als: {pdfs[0]}", file=sys.stderr)
            else:
                print(f"WARN: PDF nicht erstellt in {output_dir}", file=sys.stderr)
                return False

        timeout_pdf = max(240, len(slides) * 20)
        print(f"INFO: pdftoppm starten: DPI=150 timeout={timeout_pdf}s", file=sys.stderr)
        r2 = subprocess.run(
            ['pdftoppm', '-png', '-r', '150', pdf_path, os.path.join(output_dir, 'slide')],
            capture_output=True, timeout=timeout_pdf, text=True,
            cwd=lo_profile
        )
        if r2.returncode != 0:
            print(f"WARN: pdftoppm exit {r2.returncode}: {r2.stderr[:200]}", file=sys.stderr)
            try: os.remove(pdf_path)
            except: pass
            return False

        # Slide-PNGs den Slides zuordnen
        found = 0
        all_pngs = sorted([f for f in os.listdir(output_dir) if f.startswith('slide-') and f.endswith('.png')])
        if all_pngs:
            for idx, png in enumerate(all_pngs):
                if idx < len(slides):
                    slides[idx]['image_file'] = os.path.join(output_dir, png)
                    found += 1

        try: os.remove(pdf_path)
        except: pass

        print(f"INFO: {found}/{len(slides)} Slide-Bilder via LibreOffice extrahiert", file=sys.stderr)
        return found > 0

    except subprocess.TimeoutExpired:
        print(f"WARN: Timeout bei LibreOffice/pdftoppm", file=sys.stderr)
        return False
    except Exception as e:
        print(f"WARN: LibreOffice Fehler: {e}", file=sys.stderr)
        return False
    finally:
        try: shutil.rmtree(lo_profile, ignore_errors=True)
        except: pass


def export_slide_images_pillow(prs, output_dir, slides):
    """Fallback: Slide-Bilder mit Pillow rendern"""
    try:
        from PIL import Image, ImageDraw, ImageFont
    except ImportError:
        print("WARN: Pillow nicht installiert", file=sys.stderr)
        return

    W, H = 1920, 1080
    font_path, font_reg = None, None
    for f in ['/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf']:
        if os.path.exists(f): font_path = f; break
    for f in ['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf', '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf']:
        if os.path.exists(f): font_reg = f; break

    colors = [((15,23,42),(30,58,138),(99,102,241)),((17,24,39),(88,28,135),(168,85,247)),
              ((2,44,34),(6,95,70),(16,185,129)),((15,23,42),(12,74,110),(6,182,212)),((30,20,10),(120,53,15),(245,158,11))]

    for sd in slides:
        idx = sd['slide_number'] - 1
        bg1, bg2, accent = colors[idx % len(colors)]
        img = Image.new('RGB', (W, H), bg1)
        draw = ImageDraw.Draw(img)
        for y in range(H):
            r = y / H
            c = tuple(int(bg1[j] + (bg2[j] - bg1[j]) * r) for j in range(3))
            draw.line([(0, y), (W, y)], fill=c)
        draw.ellipse([W-280, H-280, W-30, H-30], fill=accent)
        try:
            tf = ImageFont.truetype(font_path, 48) if font_path else ImageFont.load_default()
            bf = ImageFont.truetype(font_reg or font_path, 24) if (font_reg or font_path) else ImageFont.load_default()
        except: tf = bf = ImageFont.load_default()
        title = sd['title'] or f"Folie {sd['slide_number']}"
        draw.text((80, 80), title[:60], fill='white', font=tf)
        draw.rectangle([80, 140, 180, 144], fill=accent)
        y = 180
        for line in [l.strip() for l in (sd['text'] or '').split('\n') if l.strip() and l.strip() != title][:12]:
            if y > H - 100: break
            for wl in wrap_text(line, bf, W - 160, draw):
                if y > H - 100: break
                draw.text((80, y), wl, fill=(200, 210, 225), font=bf); y += 34
        out = os.path.join(output_dir, f'slide-{sd["slide_number"]:02d}.png')
        img.save(out, 'PNG', optimize=True)
        sd['image_file'] = out

    print(f"INFO: {len(slides)}/{len(slides)} Slide-Bilder via Pillow generiert", file=sys.stderr)


def wrap_text(text, font, max_width, draw):
    words = text.split(' ')
    lines, current = [], ''
    for w in words:
        test = f'{current} {w}'.strip() if current else w
        bbox = draw.textbbox((0, 0), test, font=font)
        if bbox[2] - bbox[0] > max_width and current:
            lines.append(current); current = w
        else: current = test
    if current: lines.append(current)
    return lines


def extract_sections(prs):
    sections = {}
    try:
        ns = {'p14': 'http://schemas.microsoft.com/office/powerpoint/2010/main',
              'p': 'http://schemas.openxmlformats.org/presentationml/2006/main'}
        pres_xml = prs.presentation.element
        for ext in pres_xml.findall('.//p:extLst/p:ext', ns):
            sec_lst = ext.findall('.//p14:sectionLst/p14:section', ns) or \
                      ext.findall('.//{http://schemas.microsoft.com/office/powerpoint/2010/main}section')
            slide_idx = 0
            for sec in sec_lst:
                sec_name = sec.get('name', '').strip()
                if not sec_name: continue
                slide_ids = sec.findall('.//{http://schemas.microsoft.com/office/powerpoint/2010/main}sldId')
                if slide_ids:
                    for _ in slide_ids: sections[slide_idx] = sec_name; slide_idx += 1
                else: sections[slide_idx] = sec_name; slide_idx += 1
    except: pass
    return sections


def auto_assign_modules(slides):
    if len(slides) <= 3:
        for s in slides: s['module'] = 'Hauptteil'
        return slides
    slides[0]['module'] = 'Einleitung'
    middle = slides[1:-1] if len(slides) > 2 else slides[1:]
    gs = max(2, min(4, len(middle) // 3 + 1))
    for idx, s in enumerate(middle):
        mn = (idx // gs) + 1
        s['module'] = f'Modul {mn}: {s["title"][:40]}' if idx % gs == 0 else f'Modul {mn}'
    if len(slides) > 2: slides[-1]['module'] = 'Zusammenfassung'
    return slides


def extract_text_only(pptx_path, output_dir):
    import zipfile, xml.etree.ElementTree as ET
    slides = []
    try:
        with zipfile.ZipFile(pptx_path) as z:
            sfs = sorted([f for f in z.namelist() if f.startswith('ppt/slides/slide') and f.endswith('.xml')])
            for i, sf in enumerate(sfs):
                with z.open(sf) as f: tree = ET.parse(f)
                texts = [el.text for el in tree.iter() if el.text and el.text.strip()]
                title = texts[0][:80] if texts else f'Folie {i+1}'
                notes = ''
                nf = sf.replace('slides/slide', 'notesSlides/notesSlide')
                if nf in z.namelist():
                    with z.open(nf) as nfh: ntree = ET.parse(nfh)
                    notes = ' '.join([el.text for el in ntree.iter() if el.text and el.text.strip()])
                slides.append({'slide_number': i+1, 'title': title, 'text': '\n'.join(texts), 'notes': notes, 'module': None, 'image_file': None})
    except Exception as e:
        slides = [{'slide_number': 1, 'title': 'Parse-Fehler', 'text': str(e), 'notes': '', 'module': None, 'image_file': None}]
    return auto_assign_modules(slides)


if __name__ == '__main__':
    if len(sys.argv) < 3:
        print(json.dumps([{'error': 'Usage: parse-pptx.py <file> <output_dir>'}]))
        sys.exit(1)
    result = parse_pptx(sys.argv[1], sys.argv[2])
    print(json.dumps(result, ensure_ascii=False))
