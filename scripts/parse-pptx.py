#!/usr/bin/env python3
"""
glulando.de — PPTX Parser v1.0
Extracts slides as PNG images + speaker notes from PPTX files.
Usage: python3 parse-pptx.py <input.pptx> <output_dir>
Output: JSON array to stdout
Requires: pip install python-pptx Pillow
"""

import sys, json, os

def parse_pptx(pptx_path, output_dir):
    try:
        from pptx import Presentation
        from pptx.util import Inches
    except ImportError:
        # Fallback: just extract text without images
        return extract_text_only(pptx_path)

    prs = Presentation(pptx_path)
    slides = []

    for i, slide in enumerate(prs.slides):
        slide_data = {
            'slide_number': i + 1,
            'title': '',
            'text': '',
            'notes': '',
            'image_file': None
        }

        # Extract title
        if slide.shapes.title:
            slide_data['title'] = slide.shapes.title.text.strip()

        # Extract all text
        texts = []
        for shape in slide.shapes:
            if hasattr(shape, 'text') and shape.text.strip():
                texts.append(shape.text.strip())
        slide_data['text'] = '\n'.join(texts)

        # If no title found, use first line of text
        if not slide_data['title'] and texts:
            slide_data['title'] = texts[0][:80]

        # Extract speaker notes
        if slide.has_notes_slide and slide.notes_slide.notes_text_frame:
            slide_data['notes'] = slide.notes_slide.notes_text_frame.text.strip()

        # Try to export slide as image using libreoffice
        # (python-pptx can't render slides natively)
        slides.append(slide_data)

    # Try batch export of all slides as PNG via LibreOffice
    try:
        import subprocess
        result = subprocess.run(
            ['libreoffice', '--headless', '--convert-to', 'png',
             '--outdir', output_dir, pptx_path],
            capture_output=True, timeout=120
        )
        # LibreOffice exports single file for multi-slide, use pdf intermediate
        # Better approach: convert to PDF first, then split pages
        pdf_path = os.path.join(output_dir, os.path.splitext(os.path.basename(pptx_path))[0] + '.pdf')
        subprocess.run(
            ['libreoffice', '--headless', '--convert-to', 'pdf',
             '--outdir', output_dir, pptx_path],
            capture_output=True, timeout=120
        )
        if os.path.exists(pdf_path):
            # Use pdftoppm or similar to split PDF into PNGs
            subprocess.run(
                ['pdftoppm', '-png', '-r', '300', pdf_path,
                 os.path.join(output_dir, 'slide')],
                capture_output=True, timeout=120
            )
            # Map generated images to slides
            for slide_data in slides:
                num = slide_data['slide_number']
                # pdftoppm names files as slide-01.png, slide-02.png etc
                for pattern in [f'slide-{num:02d}.png', f'slide-{num}.png', f'slide-{num:03d}.png']:
                    img_path = os.path.join(output_dir, pattern)
                    if os.path.exists(img_path):
                        slide_data['image_file'] = img_path
                        break
            # Cleanup PDF
            os.remove(pdf_path)
    except Exception:
        pass  # Images optional, text is primary

    return slides


def extract_text_only(pptx_path):
    """Fallback when python-pptx not installed — extract via zip"""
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
                # Try notes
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
                    'image_file': None
                })
    except Exception as e:
        slides = [{'slide_number': 1, 'title': 'Parse-Fehler', 'text': str(e), 'notes': '', 'image_file': None}]
    return slides


if __name__ == '__main__':
    if len(sys.argv) < 3:
        print(json.dumps([{'error': 'Usage: parse-pptx.py <file> <output_dir>'}]))
        sys.exit(1)
    result = parse_pptx(sys.argv[1], sys.argv[2])
    print(json.dumps(result, ensure_ascii=False))
