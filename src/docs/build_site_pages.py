#!/usr/bin/env python3
"""Build standalone site pages from docs/business-logic/*.md for local site/ims/docs/.

Each source file becomes one HTML page (site/ims/docs/<stem>.html), styled to
match site/ims/style.css tokens, plus an index page listing all of them.
Not wired into the site's nav/deploy — output only, per explicit request to
keep this local-only for now.
"""
import html
import re
from pathlib import Path

import markdown
from markdown.extensions.toc import slugify_unicode

DOCS_DIR = Path(__file__).parent
SITE_DOCS_DIR = DOCS_DIR.parent.parent / "site" / "ims" / "docs"
SITE_BASE_URL = "https://olevsoft.com/ims/docs"

# (source stem in docs/business-logic/, output stem, human title, lang)
PAGES = [
    ("concept_ru", "concept", "Концепция работы", "ru"),
    ("concept_en", "concept_en", "Concept", "en"),
    ("subsystems_ru", "subsystems", "Подсистемы", "ru"),
    ("subsystems_en", "subsystems_en", "Subsystems", "en"),
    ("documents_ru", "documents", "Документы — обзор типов", "ru"),
    ("documents_en", "documents_en", "Documents — overview of types", "en"),
    ("receiving_ru", "receiving", "Приход", "ru"),
    ("receiving_en", "receiving_en", "Receiving", "en"),
    ("expenditure_ru", "expenditure", "Расход и перемещение", "ru"),
    ("expenditure_en", "expenditure_en", "Expenditure and transfer", "en"),
    ("selling_ru", "selling", "Продажа", "ru"),
    ("selling_en", "selling_en", "Selling", "en"),
    ("cash_ru", "cash", "Касса и банк", "ru"),
    ("cash_en", "cash_en", "Cash and bank", "en"),
    ("manufacture_ru", "manufacture", "Производство", "ru"),
    ("manufacture_en", "manufacture_en", "Manufacture", "en"),
    ("orders_ru", "orders", "Заказы покупателей (F3)", "ru"),
    ("orders_en", "orders_en", "Customer Orders (F3)", "en"),
    ("projects_ru", "projects", "Заказы поставщикам (F4)", "ru"),
    ("projects_en", "projects_en", "Supplier Orders (F4)", "en"),
    ("events_ru", "events", "События", "ru"),
    ("events_en", "events_en", "Events", "en"),
    ("taxes_ru", "taxes", "Налоги — бизнес-логика и справочники", "ru"),
    ("taxes_en", "taxes_en", "Taxes — Business Logic and Reference Setup", "en"),
    ("performance_ru", "performance", "Производительность", "ru"),
    ("performance_en", "performance_en", "Performance", "en"),
    ("hardware_requirements_ru", "hardware_requirements", "Требования к оборудованию", "ru"),
    ("hardware_requirements_en", "hardware_requirements_en", "Hardware Requirements", "en"),
    ("buyer_questions_ru", "buyer_questions", "Вопросы покупателя", "ru"),
    ("buyer_questions_en", "buyer_questions_en", "Buyer's questions", "en"),
    ("backup_restore_ru", "backup_restore", "Резервное копирование и восстановление", "ru"),
    ("backup_restore_en", "backup_restore_en", "Backup and restore", "en"),
    ("update_rollback_ru", "update_rollback", "Обновление и откат", "ru"),
    ("update_rollback_en", "update_rollback_en", "Updating and rolling back", "en"),
]

PAGE_TEMPLATE = """<!DOCTYPE html>
<html lang="{lang}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{title} — IMS Documentation</title>
<meta name="description" content="{description}">
<link rel="canonical" href="{canonical}">
{alternates}
<meta property="og:type" content="article">
<meta property="og:title" content="{title} — IMS Documentation">
<meta property="og:description" content="{description}">
<meta property="og:url" content="{canonical}">
<link rel="icon" type="image/svg+xml" href="../assets/brand/logo.svg">
<link rel="stylesheet" href="docs.css">
</head>
<body>
<header class="doc-header">
  <a class="doc-brand" href="../index.html">IMS<span class="logo-dot">.</span></a>
  <a class="doc-index-link" href="{index_file}">{back_label}</a>
</header>
<main class="doc-main">
  <article class="doc-article">
{body}
  </article>
</main>
</body>
</html>
"""

INDEX_TEMPLATE = """<!DOCTYPE html>
<html lang="{lang}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{page_title} — IMS</title>
<meta name="description" content="{description}">
<link rel="canonical" href="{canonical}">
{alternates}
<link rel="icon" type="image/svg+xml" href="../assets/brand/logo.svg">
<link rel="stylesheet" href="docs.css">
</head>
<body>
<header class="doc-header">
  <a class="doc-brand" href="../index.html">IMS<span class="logo-dot">.</span></a>
</header>
<main class="doc-main">
  <article class="doc-article">
    <h1>{page_title}</h1>
    <ul class="doc-index-list">
{items}
    </ul>
  </article>
</main>
</body>
</html>
"""

CSS = """:root {
  --bg-0: #ffffff;
  --bg-1: #f5f9ff;
  --text: rgba(0, 0, 0, 0.88);
  --text-muted: rgba(0, 0, 0, 0.6);
  --accent: #1677ff;
  --accent-hover: #4096ff;
  --border: #d9d9d9;
  --font-display: "Fraunces", Georgia, "Times New Roman", serif;
}
* { box-sizing: border-box; }
body {
  margin: 0;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif;
  color: var(--text);
  background: var(--bg-1);
  line-height: 1.65;
}
.doc-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 1em 1.5em;
  background: var(--bg-0);
  border-bottom: 1px solid var(--border);
}
.doc-brand {
  font-family: var(--font-display);
  font-weight: 600;
  font-size: 1.3em;
  color: var(--text);
  text-decoration: none;
}
.logo-dot { color: var(--accent); }
.doc-index-link {
  color: var(--accent);
  text-decoration: none;
  font-size: 0.95em;
}
.doc-index-link:hover { color: var(--accent-hover); }
.doc-main {
  max-width: 760px;
  margin: 0 auto;
  padding: 2.5em 1.5em 4em;
}
.doc-article {
  background: var(--bg-0);
  border: 1px solid var(--border);
  border-radius: 12px;
  padding: 2.5em 3em;
}
.doc-article h1 {
  font-family: var(--font-display);
  font-size: 1.8em;
  margin-top: 0;
}
.doc-article h2 {
  font-family: var(--font-display);
  font-size: 1.35em;
  margin-top: 1.8em;
  padding-top: 0.6em;
  border-top: 1px solid var(--border);
}
.doc-article h3 {
  font-size: 1.1em;
  margin-top: 1.4em;
}
.doc-article p, .doc-article li { color: var(--text); }
.doc-article a { color: var(--accent); }
.doc-article a:hover { color: var(--accent-hover); }
.doc-article code {
  background: var(--bg-1);
  padding: 0.15em 0.4em;
  border-radius: 4px;
  font-size: 0.9em;
}
.doc-article pre {
  background: var(--bg-1);
  padding: 1em;
  border-radius: 8px;
  overflow-x: auto;
}
.doc-article pre code { background: none; padding: 0; }
.doc-article table {
  border-collapse: collapse;
  width: 100%;
  margin: 1em 0;
}
.doc-article th, .doc-article td {
  border: 1px solid var(--border);
  padding: 0.5em 0.7em;
  text-align: left;
  vertical-align: top;
}
.doc-article th { background: var(--bg-1); }
.doc-article hr { border: none; border-top: 1px solid var(--border); margin: 1.8em 0; }
.doc-index-list { list-style: none; padding: 0; }
.doc-index-list li { margin: 0.6em 0; }
.doc-index-list a { color: var(--accent); text-decoration: none; font-size: 1.05em; }
.doc-index-list a:hover { color: var(--accent-hover); }
"""


def extract_description(text, title, max_len=155):
    """First non-heading paragraph, stripped of markdown markup, truncated for meta description."""
    for para in text.split("\n\n"):
        para = para.strip()
        if not para or para.startswith("#"):
            continue
        plain = re.sub(r"`([^`]*)`", r"\1", para)
        plain = re.sub(r"\*\*([^*]*)\*\*", r"\1", plain)
        plain = re.sub(r"\s+", " ", plain).strip()
        if len(plain) > max_len:
            plain = plain[: max_len - 1].rsplit(" ", 1)[0] + "…"
        return plain
    return title


def alternates_for(out_stem):
    """hreflang-пары ru/en: страница X.html (ru) ↔ X_en.html (en); x-default — русская (аудит A5-13)."""
    base = out_stem[:-3] if out_stem.endswith("_en") else out_stem
    ru, en = f"{SITE_BASE_URL}/{base}.html", f"{SITE_BASE_URL}/{base}_en.html"
    return (f'<link rel="alternate" hreflang="ru" href="{ru}">\n'
            f'<link rel="alternate" hreflang="en" href="{en}">\n'
            # x-default — английская: английский основной язык документации (2026-12-03)
            f'<link rel="alternate" hreflang="x-default" href="{en}">')


def build_page(src_stem, out_stem, title, lang):
    src_root = (DOCS_DIR / "en") if lang == "en" else DOCS_DIR
    src = src_root / "business-logic" / f"{src_stem}.md"
    text = src.read_text(encoding="utf-8")
    md = markdown.Markdown(
        extensions=["tables", "fenced_code", "nl2br", "toc"],
        extension_configs={"toc": {"slugify": slugify_unicode}},
    )
    body = md.convert(text)
    description = html.escape(extract_description(text, title))
    canonical = f"{SITE_BASE_URL}/{out_stem}.html"
    if lang == "en":
        back_label, index_file = "← All docs", "index_en.html"
    else:
        back_label, index_file = "← Ко всем документам", "index.html"
    page_html = PAGE_TEMPLATE.format(
        title=title, lang=lang, back_label=back_label, index_file=index_file, body=body,
        description=description, canonical=canonical,
        # text/markdown — та же страница в Markdown для ИИ-агентов (кладёт build_ai_files.py)
        alternates=alternates_for(out_stem)
        + f'\n<link rel="alternate" type="text/markdown" href="{SITE_BASE_URL}/{out_stem}.md">',
    )
    out = SITE_DOCS_DIR / f"{out_stem}.html"
    out.write_text(page_html, encoding="utf-8")
    print(f"wrote {out.relative_to(SITE_DOCS_DIR.parent.parent.parent)} ({len(page_html)} bytes)")


def build_index(lang, out_name, page_title, description):
    pages = [p for p in PAGES if p[3] == lang]
    items = "\n".join(
        f'      <li><a href="{out_stem}.html">{title}</a></li>'
        for _, out_stem, title, _ in pages
    )
    if lang == "en":
        # Обзор и FAQ (docs/en/ai/ims_overview.md) строит build_ai_files.py — только по-английски.
        items = '      <li><a href="overview_en.html">Product overview and FAQ</a></li>\n' + items
    canonical = f"{SITE_BASE_URL}/{out_name}"
    page_html = INDEX_TEMPLATE.format(
        lang=lang, page_title=page_title, items=items,
        description=html.escape(description), canonical=canonical, alternates=alternates_for(out_name[:-5]),
    )
    out = SITE_DOCS_DIR / out_name
    out.write_text(page_html, encoding="utf-8")
    print(f"wrote {out.relative_to(SITE_DOCS_DIR.parent.parent.parent)}")


def main():
    SITE_DOCS_DIR.mkdir(parents=True, exist_ok=True)
    (SITE_DOCS_DIR / "docs.css").write_text(CSS, encoding="utf-8")
    for src_stem, out_stem, title, lang in PAGES:
        build_page(src_stem, out_stem, title, lang)
    build_index("ru", "index.html", "Документация",
                "Бизнес-логика IMS: концепция, подсистемы, заказы, налоги, производительность.")
    build_index("en", "index_en.html", "Documentation",
                "IMS business logic documentation.")


if __name__ == "__main__":
    main()
