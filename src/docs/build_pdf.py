#!/usr/bin/env python3
"""Build IMS documentation PDF from markdown files with embedded images."""

import base64
import re
import subprocess
import sys
import tempfile
import os
from pathlib import Path
import markdown

DOCS_DIR = Path(__file__).parent
LANG = 'en' if '--lang=en' in sys.argv else 'ru'
DOC = 'business' if '--doc=business' in sys.argv else 'manual'
SRC_DIR = (DOCS_DIR / "en") if LANG == 'en' else DOCS_DIR
IMAGES_DIR = DOCS_DIR / "images"

_suffix = ('_EN' if LANG == 'en' else '') + ('_BusinessLogic' if DOC == 'business' else '')
OUTPUT_PDF = DOCS_DIR / f"IMS_Documentation{_suffix}.pdf"
OUTPUT_HTML = DOCS_DIR / f"IMS_Documentation{_suffix}.html"

# User manual — screens/dialogs with screenshots, "how to click buttons".
MANUAL_STEMS = [
    ("manual", "00_main_menu"),
    ("manual", "01_documents_list"),
    ("manual", "02_sales"),
    ("manual", "05_receiving"),
    ("manual", "07_expenditure_selling"),
    ("manual", "03_manufacture_correction"),
    ("manual", "04_discount"),
    ("manual", "06_cash_bank"),
    ("manual", "08_orders"),
    ("manual", "09_orders_section"),
    ("manual", "25_projects_section"),
    ("manual", "10_reports"),
    ("manual", "11_pos"),
    ("manual", "12_history"),
    ("manual", "13_tools_overview"),
    ("manual", "14_tools_location"),
    ("manual", "15_tools_products_pricing"),
    ("manual", "16_tools_document_fixes"),
    ("manual", "17_tools_admin_settings"),
    ("manual", "18_tools_query_builder"),
    ("manual", "19_tools_user_access"),
    ("manual", "20_tools_event_log"),
    ("manual", "21_tools_warehouse_stock"),
    ("manual", "22_tools_report_designer"),
    ("manual", "23_tools_translations"),
    ("manual", "24_directory"),
]

# Business logic — concepts/algorithms for an analyst/developer, no screenshots.
# business_specification last: it's the consolidated summary, reads best after
# the topic-specific files it references.
BUSINESS_STEMS = [
    ("business-logic", "concept"),
    ("business-logic", "subsystems"),
    ("business-logic", "documents"),
    ("business-logic", "receiving"),
    ("business-logic", "expenditure"),
    ("business-logic", "selling"),
    ("business-logic", "cash"),
    ("business-logic", "manufacture"),
    ("business-logic", "orders"),
    ("business-logic", "projects"),
    ("business-logic", "events"),
    ("business-logic", "taxes"),
    ("business-logic", "performance"),
    ("business-logic", "hardware_requirements"),
    # business_specification is a developer/analyst-facing ER-schema reference
    # (dense with raw DB field/table names by design, see its own §0) —
    # deliberately excluded from the public site PDF, kept as internal docs.
]

FILE_STEMS_IN_ORDER = BUSINESS_STEMS if DOC == 'business' else MANUAL_STEMS

def _resolve(subdir: str, stem: str) -> Path:
    # Manual files already carry their number/name unchanged in both languages;
    # business-logic files add a _ru/_en suffix per file.
    if subdir == "manual":
        return SRC_DIR / subdir / f"{stem}.md"
    suffix = "en" if LANG == 'en' else "ru"
    return SRC_DIR / subdir / f"{stem}_{suffix}.md"

FILES_IN_ORDER = [_resolve(subdir, stem) for subdir, stem in FILE_STEMS_IN_ORDER]

CSS = """
@page {
    size: A4;
    margin: 15mm 15mm 15mm 15mm;
}

body {
    font-family: 'Arial', 'Helvetica', sans-serif;
    font-size: 9.5pt;
    line-height: 1.35;
    color: #1a1a1a;
    background: white;
}

h1 {
    font-size: 16pt;
    font-weight: bold;
    color: #1a1a1a;
    margin-top: 14pt;
    margin-bottom: 8pt;
    padding-bottom: 4pt;
    border-bottom: 2px solid #1677ff;
    page-break-before: auto;
    break-after: avoid;
}

h1:first-of-type {
    margin-top: 0;
}

h2 {
    font-size: 12pt;
    font-weight: bold;
    color: #1677ff;
    margin-top: 10pt;
    margin-bottom: 4pt;
    break-after: avoid;
}

h3 {
    font-size: 10.5pt;
    font-weight: bold;
    color: #333;
    margin-top: 8pt;
    margin-bottom: 3pt;
    break-after: avoid;
}

p {
    margin: 3pt 0;
    text-align: justify;
}

ul, ol {
    margin: 3pt 0;
    padding-left: 16pt;
}

li {
    margin: 1pt 0;
}

strong {
    font-weight: bold;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin: 5pt 0;
    font-size: 8.5pt;
    break-inside: avoid;
}

th {
    background-color: #1677ff;
    color: white;
    padding: 3pt 5pt;
    text-align: left;
    font-weight: bold;
}

td {
    padding: 2.5pt 5pt;
    border-bottom: 1px solid #e0e0e0;
    vertical-align: top;
}

tr:nth-child(even) td {
    background-color: #f8f9fa;
}

img {
    max-width: 85%;
    max-height: 110pt;
    display: block;
    margin: 5pt auto;
    border: 1px solid #e0e0e0;
    border-radius: 3pt;
    break-inside: avoid;
}

code {
    font-family: 'Courier New', monospace;
    font-size: 8pt;
    background: #f4f4f4;
    padding: 1pt 3pt;
    border-radius: 2pt;
}

pre {
    background: #f4f4f4;
    padding: 6pt;
    border-radius: 3pt;
    font-size: 8pt;
    overflow-x: auto;
    break-inside: avoid;
}

hr {
    border: none;
    border-top: 1px solid #e0e0e0;
    margin: 8pt 0;
}

.page-break {
    page-break-before: always;
}
"""

def embed_images(md_text: str, base_dir: Path) -> str:
    """Replace image paths with base64 data URIs."""
    def replace_img(m):
        alt = m.group(1)
        path_str = m.group(2)
        img_path = (base_dir / path_str).resolve()
        if not img_path.exists():
            # docs/en/manual/*.md also uses "../images/..." but screenshots
            # live only under docs/images/ (shared, English UI, not duplicated per language).
            img_path = (IMAGES_DIR / Path(path_str).name).resolve()
        if img_path.exists():
            ext = img_path.suffix.lower().lstrip('.')
            mime = {'jpg': 'jpeg', 'jpeg': 'jpeg', 'png': 'png', 'gif': 'gif'}.get(ext, 'png')
            data = base64.b64encode(img_path.read_bytes()).decode()
            return f'![{alt}](data:image/{mime};base64,{data})'
        else:
            print(f"  WARNING: image not found: {img_path}")
            return m.group(0)
    return re.sub(r'!\[([^\]]*)\]\(([^)]+)\)', replace_img, md_text)

# Cross-references between business-logic pages (e.g. "[Receiving](receiving.html)")
# work as real links on the site, but a bare filename/anchor means nothing inside
# a standalone PDF — drop the link, keep the visible label as plain text.
_SITE_LINK_RE = re.compile(r'\[([^\]]+)\]\((?:[a-z_]+\.html)?(?:#[^)]*)?\)')

def strip_site_links(text):
    return _SITE_LINK_RE.sub(r'\1', text)

def build():
    combined_md = []
    for i, f in enumerate(FILES_IN_ORDER):
        if not f.exists():
            print(f"SKIP (not found): {f}")
            continue
        print(f"Reading: {f.name}")
        text = f.read_text(encoding='utf-8')
        base_dir = f.parent
        text = embed_images(text, base_dir)
        text = strip_site_links(text)
        combined_md.append(text)

    full_md = "\n\n---\n\n".join(combined_md)

    md = markdown.Markdown(extensions=['tables', 'fenced_code', 'nl2br'])
    body_html = md.convert(full_md)

    html_lang = "en" if LANG == 'en' else "ru"
    if DOC == 'business':
        title = "IMS — Business Logic" if LANG == 'en' else "IMS — Бизнес-логика"
    else:
        title = "IMS — User Manual" if LANG == 'en' else "IMS — Документация"
    html = f"""<!DOCTYPE html>
<html lang="{html_lang}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title}</title>
<style>
{CSS}
</style>
</head>
<body>
{body_html}
</body>
</html>
"""

    OUTPUT_HTML.write_text(html, encoding='utf-8')
    print(f"HTML written: {OUTPUT_HTML}")

    print("Converting to PDF via chromium...")
    result = subprocess.run([
        "chromium",
        "--headless",
        "--no-sandbox",
        "--disable-gpu",
        "--disable-dev-shm-usage",
        f"--print-to-pdf={OUTPUT_PDF}",
        "--print-to-pdf-no-header",
        f"file://{OUTPUT_HTML}"
    ], capture_output=True, text=True, timeout=60)

    if result.returncode == 0:
        size = OUTPUT_PDF.stat().st_size
        print(f"PDF ready: {OUTPUT_PDF} ({size // 1024} KB)")
    else:
        print("chromium error:")
        print(result.stderr[-2000:])

if __name__ == "__main__":
    build()
