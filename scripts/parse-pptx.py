#!/usr/bin/env python3
"""
glulando.de — PPTX Parser v2.5
v2.5: --no-images Flag — Text-Only Parse in <2 Sek (fuer Upload-Endpoint)
v2.4: FIX absolute Pfade fuer LibreOffice (cwd != Quellverzeichnis)
Usage: python3 parse-pptx.py <input.pptx> <output_dir> [--no-images]
Output: JSON array to stdout
"""

import sys, json, os, subprocess, shutil, tempfile

def parse_pptx(pptx_path, output_dir, no_images=False):
    pptx_path = os.path.abspath(pptx_path)
    output_dir = os.path.abspath(output_dir)
    os.makedirs(output_dir, exist_ok=True)

    try:
        from pptx import Presentation
    except ImportError:
        print("WARN: python-pptx nicht installiert", file=sys.stderr)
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

    # v2.5: Bilder nur generieren wenn nicht --no-images
    if not no_images:
        ok = export_slide_images_libreoffice(pptx_path, output_dir, slides)
        if not ok:
            print("WARN: LibreOffice fehlgeschlagen, Pillow-Fallback", file=sys.stderr)
            export_slide_images_pillow(prs, output_dir, slides)
    else:
        print(f"INFO: --no-images: {len(slides)} Folien nur Text", file=sys.stderr)

    return slides


def find_libreoffice():
    for cmd in ['/usr/bin/libreoffice', '/usr/bin/soffice', 'libreoffice', 'soffice']:
        if shutil.which(cmd):
            return cmd
    return None


def export_slide_images_libreoffice(pptx_path, output_dir, slides):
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

        timeout_lo = max(240, len(slides) * 25)
        print(f"INFO: LO start: slides={len(slides)} timeout={timeout_lo}s file={pptx_path}", file=sys.stderr)
        r = subprocess.run(
            [lo, '--headless', '--norestore',
             f'-env:UserInstallation=file://{lo_profile}',
             '--convert-to', 'pdf', '--outdir', output_dir, pptx_path],
            capture_output=True, timeout=timeout_lo, text=True,
            env=env, cwd=lo_profile
        )
        print(f"INFO: LO exit={r.returncode} stderr={r.stderr[:300]}", file=sys.stderr)
        if r.returncode != 0:
            return False
        if not os.path.exists(pdf_path):
            pdfs = [f for f in os.listdir(output_dir) if f.endswith('.pdf')]
            if pdfs:
                pdf_path = os.path.join(output_dir, pdfs[0])
            else:
                print(f"WARN: Kein PDF in {output_dir}", file=sys.stderr)
                return False

        timeout_pdf = max(240, len(slides) * 20)
        r2 = subprocess.run(
            ['pdftoppm', '-png', '-r', '150', pdf_path, os.path.join(output_dir, 'slide')],
            capture_output=True, timeout=timeout_pdf, text=True, cwd=lo_profile
        )
        if r2.returncode != 0:
            print(f"WARN: pdftoppm exit={r2.returncode}", file=sys.stderr)
            try: os.remove(pdf_path)
            except: pass
            return False

        found = 0
        all_pngs = sorted([f for f in os.listdir(output_dir) if f.startswith('slide-') and f.endswith('.png')])
        for idx, png in enumerate(all_pngs):
            if idx < len(slides):
                slides[idx]['image_file'] = os.path.join(output_dir, png)
                found += 1

        try: os.remove(pdf_path)
        except: pass

        print(f"INFO: {found}/{len(slides)} Slide-Bilder OK", file=sys.stderr)
        return found > 0

    except subprocess.TimeoutExpired:
        print("WARN: Timeout", file=sys.stderr)
        return False
    except Exception as e:
        print(f"WARN: LO Fehler: {e}", file=sys.stderr)
        return False
    finally:
        try: shutil.rmtree(lo_profile, ignore_errors=True)
        except: pass


def export_slide_images_pillow(prs, output_dir, slides):
    try:
        from PIL import Image, ImageDraw, ImageFont
    except ImportError:
        return

    W, H = 1920, 1080
    fp, fr = None, None
    for f in ['/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf']:
        if os.path.exists(f): fp = f; break
    for f in ['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf', '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf']:
        if os.path.exists(f): fr = f; break

    cols = [((15,23,42),(30,58,138),(99,102,241)),((17,24,39),(88,28,135),(168,85,247)),
            ((2,44,34),(6,95,70),(16,185,129)),((15,23,42),(12,74,110),(6,182,212)),((30,20,10),(120,53,15),(245,158,11))]

    for sd in slides:
        bg1, bg2, acc = cols[(sd['slide_number']-1) % len(cols)]
        img = Image.new('RGB', (W, H), bg1)
        draw = ImageDraw.Draw(img)
        for y in range(H):
            r = y / H
            draw.line([(0,y),(W,y)], fill=tuple(int(bg1[j]+(bg2[j]-bg1[j])*r) for j in range(3)))
        draw.ellipse([W-280,H-280,W-30,H-30], fill=acc)
        try:
            tf = ImageFont.truetype(fp, 48) if fp else ImageFont.load_default()
            bf = ImageFont.truetype(fr or fp, 24) if (fr or fp) else ImageFont.load_default()
        except: tf = bf = ImageFont.load_default()
        title = sd['title'] or f"Folie {sd['slide_number']}"
        draw.text((80,80), title[:60], fill='white', font=tf)
        draw.rectangle([80,140,180,144], fill=acc)
        y = 180
        for line in [l.strip() for l in (sd['text'] or '').split('\n') if l.strip() and l.strip() != title][:12]:
            if y > H-100: break
            for wl in wrap_text(line, bf, W-160, draw):
                if y > H-100: break
                draw.text((80,y), wl, fill=(200,210,225), font=bf); y += 34
        img.save(os.path.join(output_dir, f'slide-{sd["slide_number"]:02d}.png'), 'PNG', optimize=True)
        sd['image_file'] = os.path.join(output_dir, f'slide-{sd["slide_number"]:02d}.png')
    print(f"INFO: {len(slides)} Pillow-Fallback", file=sys.stderr)


def wrap_text(text, font, max_width, draw):
    words = text.split(' ')
    lines, cur = [], ''
    for w in words:
        t = f'{cur} {w}'.strip() if cur else w
        if draw.textbbox((0,0), t, font=font)[2] > max_width and cur:
            lines.append(cur); cur = w
        else: cur = t
    if cur: lines.append(cur)
    return lines


def extract_sections(prs):
    sections = {}
    try:
        ns = {'p14': 'http://schemas.microsoft.com/office/powerpoint/2010/main',
              'p': 'http://schemas.openxmlformats.org/presentationml/2006/main'}
        for ext in prs.presentation.element.findall('.//p:extLst/p:ext', ns):
            for sec in (ext.findall('.//p14:sectionLst/p14:section', ns) or
                        ext.findall('.//{http://schemas.microsoft.com/office/powerpoint/2010/main}section')):
                name = sec.get('name', '').strip()
                if not name: continue
                sids = sec.findall('.//{http://schemas.microsoft.com/office/powerpoint/2010/main}sldId')
                si = len(sections)
                if sids:
                    for _ in sids: sections[si] = name; si += 1
                else: sections[si] = name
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
            for i, sf in enumerate(sorted(f for f in z.namelist() if f.startswith('ppt/slides/slide') and f.endswith('.xml'))):
                with z.open(sf) as f: tree = ET.parse(f)
                texts = [el.text for el in tree.iter() if el.text and el.text.strip()]
                notes = ''
                nf = sf.replace('slides/slide', 'notesSlides/notesSlide')
                if nf in z.namelist():
                    with z.open(nf) as nfh: notes = ' '.join(el.text for el in ET.parse(nfh).iter() if el.text and el.text.strip())
                slides.append({'slide_number': i+1, 'title': (texts[0][:80] if texts else f'Folie {i+1}'),
                               'text': '\n'.join(texts), 'notes': notes, 'module': None, 'image_file': None})
    except Exception as e:
        slides = [{'slide_number': 1, 'title': 'Parse-Fehler', 'text': str(e), 'notes': '', 'module': None, 'image_file': None}]
    return auto_assign_modules(slides)


if __name__ == '__main__':
    if len(sys.argv) < 3:
        print(json.dumps([{'error': 'Usage: parse-pptx.py <file> <output_dir> [--no-images]'}]))
        sys.exit(1)
    no_img = '--no-images' in sys.argv
    print(json.dumps(parse_pptx(sys.argv[1], sys.argv[2], no_images=no_img), ensure_ascii=False))
