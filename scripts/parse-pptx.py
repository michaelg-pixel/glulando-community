#!/usr/bin/env python3
"""
glulando.de — PPTX Parser v1.1
v1.1: Erkennt PPTX-Sektionen als Module, bessere Titel-Extraktion
Usage: python3 parse-pptx.py <input.pptx> <output_dir>
Output: JSON array to stdout
"""

import sys, json, os

def parse_pptx(pptx_path, output_dir):
    try:
        from pptx import Presentation
    except ImportError:
        return extract_text_only(pptx_path)

    prs = Presentation(pptx_path)

    # Sektionen aus PPTX extrahieren (falls vorhanden)
    sections = extract_sections(prs)

    slides = []
    for i, slide in enumerate(prs.slides):
        slide_data = {
            'slide_number': i + 1,
            'title': '',
            'text': '',
            'notes': '',
            'module': sections.get(i, None),
            'image_file': None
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

    # Wenn keine Sektionen: Auto-Module aus Slide-Titeln ableiten
    if not sections:
        slides = auto_assign_modules(slides)

    # Slide-Bilder via LibreOffice exportieren
    export_slide_images(pptx_path, output_dir, slides)

    return slides


def extract_sections(prs):
    """PPTX-Sektionen aus der Presentation extrahieren"""
    sections = {}
    try:
        from lxml import etree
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
    """Slides automatisch in Module gruppieren basierend auf Inhalt"""
    if len(slides) <= 3:
        for s in slides:
            s['module'] = 'Hauptteil'
        return slides

    # Erste Folie = Einleitung, letzte = Zusammenfassung
    # Rest in Gruppen von 3-4 aufteilen
    total = len(slides)
    slides[0]['module'] = 'Einleitung'

    # Mittlere Slides gruppieren
    middle = slides[1:-1] if total > 2 else slides[1:]
    group_size = max(2, min(4, len(middle) // 3 + 1))
    mod_num = 1

    for idx, s in enumerate(middle):
        if idx % group_size == 0:
            mod_num = (idx // group_size) + 1
        s['module'] = f'Modul {mod_num}: {s["title"][:40]}' if idx % group_size == 0 else f'Modul {mod_num}'

    if total > 2:
        slides[-1]['module'] = 'Zusammenfassung'

    return slides


def export_slide_images(pptx_path, output_dir, slides):
    """Slide-Bilder via LibreOffice PDF-Export + pdftoppm"""
    try:
        import subprocess
        pdf_path = os.path.join(output_dir, os.path.splitext(os.path.basename(pptx_path))[0] + '.pdf')
        subprocess.run(
            ['libreoffice', '--headless', '--convert-to', 'pdf',
             '--outdir', output_dir, pptx_path],
            capture_output=True, timeout=120
        )
        if os.path.exists(pdf_path):
            subprocess.run(
                ['pdftoppm', '-png', '-r', '300', pdf_path,
                 os.path.join(output_dir, 'slide')],
                capture_output=True, timeout=120
            )
            for slide_data in slides:
                num = slide_data['slide_number']
                for pattern in [f'slide-{num:02d}.png', f'slide-{num}.png', f'slide-{num:03d}.png']:
                    img_path = os.path.join(output_dir, pattern)
                    if os.path.exists(img_path):
                        slide_data['image_file'] = img_path
                        break
            os.remove(pdf_path)
    except Exception:
        pass


def extract_text_only(pptx_path):
    """Fallback ohne python-pptx"""
    import zipfile, xml.etree.ElementTree as ET
    slides = []
    try:
        with zipfile.ZipFile(pptx_path) as z:
            slide_files = sorted([f for f in z.namelist() if f.startswith('ppt/slides/slide') and f.endswith('.xml')])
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
                    notes = ' '.join([el.text for el in ntree.iter() if el.text and el.text.strip()])
                slides.append({
                    'slide_number': i + 1,
                    'title': title,
                    'text': '\n'.join(texts),
                    'notes': notes,
                    'module': None,
                    'image_file': None
                })
    except Exception as e:
        slides = [{'slide_number': 1, 'title': 'Parse-Fehler', 'text': str(e), 'notes': '', 'module': None, 'image_file': None}]
    return auto_assign_modules(slides)


if __name__ == '__main__':
    if len(sys.argv) < 3:
        print(json.dumps([{'error': 'Usage: parse-pptx.py <file> <output_dir>'}]))
        sys.exit(1)
    result = parse_pptx(sys.argv[1], sys.argv[2])
    print(json.dumps(result, ensure_ascii=False))
