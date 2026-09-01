# Публикация на GitHub — стандартная процедура

Как устроены репозитории, как их обновлять, что можно/нельзя туда класть.
Настроено 2026-08-09 — до этого ни один из проектов не пушился на GitHub
(не было ни `gh` CLI, ни SSH-ключа для github.com; `uikit` существовал как
заброшенный несвязанный репозиторий от старой npm-попытки).

## Аккаунт и репозитории

| Что | Значение |
|---|---|
| Аккаунт | `ko-evge` (Ko.evge@gmail.com) |
| Авторизация | `gh` CLI, установлен в `~/bin/gh` (без sudo, добавлен в `PATH` через `~/.bashrc`), логин через браузер (`gh auth login --web`), протокол `https` (`gh auth setup-git`) |

| Репозиторий | Видимость | Источник | URL |
|---|---|---|---|
| `ims2` | **private** | `~/Desktop/ims2` — обычный git-репозиторий со своим `origin` | https://github.com/ko-evge/ims2 |
| `PForm2` | **public** | `~/Desktop/PForm2` — обычный git-репозиторий со своим `origin` | https://github.com/ko-evge/PForm2 |
| `uikit` | **public** | `ims2/UIKit/` — своей git-истории не имеет, публикуется как снимок | https://github.com/ko-evge/uikit |
| `IMSD` | **public** | `~/Desktop/IMSD` — git-репозиторий, но содержимое `src/` синхронизируется из `ims2` вручную/скриптом (не органичная разработка) | https://github.com/ko-evge/IMSD |

Каждый public-репозиторий имеет описание, topics (см. ниже) и homepage-ссылку
на соответствующую страницу `olevsoft.com`, плюс блок ссылок в README/RUN_ME.md
(на сайт, на demo.olevsoft.com, на остальные репозитории набора). Сам сайт
на GitHub никак не ссылается — это односторонняя связь, витрина продукта
и код существуют отдельно.

## Обновление

### `ims2` (private) и `PForm2` — обычный git-флоу

```bash
cd ~/Desktop/ims2  && git add <файлы> && git commit -m "..." && git push
cd ~/Desktop/PForm2 && git add <файлы> && git commit -m "..." && git push
```
Ничего специального — `origin` уже настроен.

### `uikit` и `IMSD` — публикация снимка через скрипты

`UIKit` живёт внутри `ims2` без своей истории, `IMSD/src` — синхронизируется
из `ims2` с исключениями (RU-документация, dev-инструменты, секреты — см.
ниже). Обновление — не `git push`, а «пересобрать снимок и запушить»:

```bash
scripts/publish_uikit.sh
scripts/publish_imsd.sh
```

Оба идемпотентны — если ничего не изменилось, ничего не коммитят и не пушат.
`publish_imsd.sh` показывает список изменений и **спрашивает подтверждение**
перед commit+push (единственная точка, где раньше терялись данные — см.
«Грабли» ниже).

## Что НЕ должно попадать в public-репозитории

**Секреты и инфраструктура:**
- `config/database.local.php` (реальный пароль БД) — исключён из обоих
  скриптов и из `.gitignore` в каждом репозитории.
- IP сервера, пути к SSH-ключам, детали деплоя — были случайно
  опубликованы в `IMSD` в первой версии (`site_and_demo_update_procedure.md`,
  `vps_deployment_guide.md`, `pilot_deployment_2026-08-03.md`), убраны
  вместе с полной перезаписью истории коммитов (репозиторий был совсем
  новый, force push безопасен).

**Русский язык (публичные репозитории — только английский):**
- `README.ru.md` / двуязычные README — убраны, оставлен один `README.md` (EN).
- RU-версии `docs/manual/`, `docs/business-logic/`, `docs/database/` в
  IMSD — убраны, EN-версии (`docs/en/`) уже были 1:1 по структуре.
  Два файла без EN-аналога (`RUN_ME.md`, `DELIVERY_STRUCTURE.md`) —
  переведены, а не удалены (без них репозиторий неюзабелен).
  Специализированные RU-only доки без EN-аналога, но не критичные для
  запуска (`api_external.md`, `hardware_requirements.md`, `taxes_ru.md`) —
  удалены, а не переведены.
- **Комментарии в коде — вне зоны чистки**, остаются на русском
  (226 файлов в IMSD, 30 в UIKit, 10 в PForm2) — решение осознанное,
  переводить весь код не стали (см. переписку 2026-08-09).

**Dev-инструменты и артефакты** (относится только к IMSD — `ims2` и
`PForm2` публикуются целиком, это их родная разработческая версия):
`scripts/`, `tests/`, `OLD/`, `demo/`, `examples/`, `examples.html`,
`migrations/`, `style.css` (неиспользуемая тема), `package.json`/
`package-lock.json`/`.npmignore` (от старой npm-попытки UIKit),
`CLAUDE.md`, `bench_results*`, `extracted_*.txt`, `docs/PLAN.md`,
`docs/_archive/`, RU-сборки `IMS_Documentation*.html/.pdf`, `logs/`,
`php-error.log`. Полный актуальный список исключений — в самом
`scripts/publish_imsd.sh`, это единственный источник истины (не дублировать
руками здесь при изменении).

## Topics (ключевые слова для поиска на GitHub)

- **uikit**: `ui-components`, `ui-library`, `javascript`, `es6`, `es6-modules`, `no-dependencies`, `vanilla-javascript`, `frontend`, `ui-kit`, `grid-component`, `dialog`, `web-components`
- **PForm2**: `php`, `report-engine`, `pdf-generation`, `pdf-export`, `xlsx-export`, `templating`, `print-templates`, `report-generator`, `invoice-generator`, `html-templates`
- **IMSD**: `warehouse-management`, `inventory-management`, `erp`, `sqlite`, `php`, `desktop-app`, `warehouse`, `inventory-system`, `pos-system`, `no-build`

Правятся через `gh api repos/ko-evge/<repo>/topics -X PUT -f names[]=...`
или в веб-интерфейсе (шестерёнка рядом с описанием репозитория).

## Грабли

- **`rsync --delete` без `--exclude='.git'`/`--exclude='data/'` и т.п. —
  стирает всё, чего нет в источнике.** Ровно так 2026-08-09 при первой
  прямой синхронизации `ims2/ → IMSD/src/` снесло `IMSD/src/data/ims.sqlite`
  (вся десктоп-БД) и `IMSD/src/PForm2/` (в `ims2` этих путей просто нет).
  Восстановлено из последнего `IMSD.zip` и с мастера `PForm2`. Тем же
  классом бага чуть не сломался `publish_uikit.sh` при первом тесте —
  забыл `--exclude='.git'` для только что созданного клона, rsync стёр
  `.git` сразу после `git clone`. **Правило:** любой `rsync --delete` между
  деревьями, где у источника и назначения разный состав файлов, обязан
  явно исключать всё, что назначение хранит независимо от источника —
  чужой `.git`, БД, конфиги, что угодно, чего нет в источнике специально.
- Публикация — это не только вопрос языка/секретов, но и гигиены: первая
  полная синхронизация вернула в IMSD давно вычищенный dev-мусор (см.
  список выше) просто потому, что `ims2` его всё ещё содержит, а
  предыдущая ручная чистка нигде не была закреплена как исключение.

## Скрипты (полный текст)

### `scripts/publish_uikit.sh`

```bash
#!/usr/bin/env bash
#
# publish_uikit.sh — publishes the current ims2/UIKit + examples.html as a
# snapshot to the public github.com/ko-evge/uikit repo.
#
# UIKit has no independent git history of its own — it lives inside ims2
# as a plain folder. This script keeps a persistent clone of the public
# repo (~/Desktop/uikit_publish), overwrites it with the current UIKit/
# content (minus the Russian README — public repo is English-only, see
# docs/business-logic/site_and_demo_update_procedure.md conventions),
# and commits+pushes only if something actually changed.
#
# Safe to run repeatedly — no-op if UIKit hasn't changed since last publish.
#
# Run (from local machine):
#   scripts/publish_uikit.sh

set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CLONE_DIR="$HOME/Desktop/uikit_publish"
REMOTE_URL="https://github.com/ko-evge/uikit.git"

if [ ! -d "$CLONE_DIR/.git" ]; then
  echo "==> First run — cloning $REMOTE_URL to $CLONE_DIR"
  git clone -q "$REMOTE_URL" "$CLONE_DIR"
fi

cd "$CLONE_DIR"
git fetch -q origin main
git checkout -q main
git reset -q --hard origin/main

echo "==> Syncing $REPO_ROOT/UIKit -> $CLONE_DIR"
rsync -a --delete \
  --exclude='.git' \
  --exclude='README.ru.md' \
  "$REPO_ROOT/UIKit/" "$CLONE_DIR/"
cp "$REPO_ROOT/examples.html" "$CLONE_DIR/examples.html"

if git diff --quiet && git diff --cached --quiet && [ -z "$(git status --porcelain)" ]; then
  echo "==> No changes — UIKit is already up to date on GitHub."
  exit 0
fi

git add -A
git commit -q -m "Sync from ims2/UIKit ($(date +%Y-%m-%d))"
git push origin main

echo "==> Done — https://github.com/ko-evge/uikit"
```

### `scripts/publish_imsd.sh`

```bash
#!/usr/bin/env bash
#
# publish_imsd.sh — safely syncs ims2 -> IMSD/src (desktop distribution)
# and pushes to the public github.com/ko-evge/IMSD repo.
#
# NOT a blind `rsync --delete` — that already once wiped IMSD's own
# data/ims.sqlite and PForm2/ (2026-08-09, see docs/business-logic/
# site_and_demo_update_procedure.md) because ims2 doesn't contain those
# paths at all. Every path IMSD owns independently (its own DB, its own
# PForm2 runtime copy, its own DB secret) is explicitly excluded from the
# delete pass below.
#
# Also excludes everything that was manually removed from IMSD on
# 2026-08-09 for being dev-only or Russian-language-only content not
# meant for a public English distribution — see IMSD/DELIVERY_STRUCTURE.md
# "Not included" / "English only" sections. Re-syncing without these
# excludes would silently reintroduce all of it.
#
# Run (from local machine):
#   scripts/publish_imsd.sh

set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
IMSD_DIR="$HOME/Desktop/IMSD"
PFORM2_MASTER="$HOME/Desktop/PForm2/ReportEngine/src"

if [ ! -d "$IMSD_DIR/.git" ]; then
  echo "ОШИБКА: $IMSD_DIR не git-репозиторий (ожидался origin -> github.com/ko-evge/IMSD)." >&2
  exit 1
fi

echo "==> Syncing $REPO_ROOT -> $IMSD_DIR/src"
rsync -a --delete \
  --exclude='.git' --exclude='.claude' \
  --exclude='node_modules' --exclude='*.cache' \
  --exclude='php-error.log' --exclude='server.log' \
  --exclude='logs/' --exclude='graphify-out/' \
  --exclude='config/database.local.php' \
  \
  --exclude='data/' \
  --exclude='PForm2/' \
  \
  --exclude='scripts/' --exclude='tests/' --exclude='OLD/' \
  --exclude='demo/' --exclude='examples/' --exclude='examples.html' \
  --exclude='migrations/' --exclude='style.css' \
  --exclude='package.json' --exclude='package-lock.json' --exclude='.npmignore' \
  --exclude='CLAUDE.md' --exclude='bench_results*' \
  --exclude='extracted_field_names.txt' --exclude='extracted_fmseek_data.txt' \
  \
  --exclude='UIKit/README.ru.md' \
  \
  --exclude='docs/PLAN.md' --exclude='docs/api_external.md' \
  --exclude='docs/_archive/' \
  --exclude='docs/manual/' --exclude='docs/database/' \
  --exclude='docs/business-logic/business_specification_ru.md' \
  --exclude='docs/business-logic/concept_ru.md' \
  --exclude='docs/business-logic/events_ru.md' \
  --exclude='docs/business-logic/orders_ru.md' \
  --exclude='docs/business-logic/performance_ru.md' \
  --exclude='docs/business-logic/projects_ru.md' \
  --exclude='docs/business-logic/subsystems_ru.md' \
  --exclude='docs/business-logic/hardware_requirements_ru.md' \
  --exclude='docs/business-logic/taxes_ru.md' \
  --exclude='docs/business-logic/site_and_demo_update_procedure.md' \
  --exclude='docs/business-logic/pilot_deployment_2026-08-03.md' \
  --exclude='docs/business-logic/vps_deployment_guide.md' \
  --exclude='docs/IMS_Documentation.html' --exclude='docs/IMS_Documentation.pdf' \
  --exclude='docs/IMS_Documentation_BusinessLogic.html' --exclude='docs/IMS_Documentation_BusinessLogic.pdf' \
  \
  "$REPO_ROOT/" "$IMSD_DIR/src/"

echo "==> Re-syncing PForm2 runtime from master ($PFORM2_MASTER)"
mkdir -p "$IMSD_DIR/src/PForm2/ReportEngine/src"
cp -r "$PFORM2_MASTER"/* "$IMSD_DIR/src/PForm2/ReportEngine/src/"
cp "$HOME/Desktop/PForm2/ReportEngine/composer.json" "$IMSD_DIR/src/PForm2/ReportEngine/composer.json" 2>/dev/null || true

echo "==> Verifying PForm2 sync"
"$REPO_ROOT/scripts/check_pform2_sync.sh"

cd "$IMSD_DIR"
if [ -z "$(git status --porcelain)" ]; then
  echo "==> No changes — IMSD is already up to date on GitHub."
  exit 0
fi

echo "==> Changes detected:"
git status --short | head -30
echo ""
read -p "Commit and push? [y/N] " -n 1 -r
echo
if [[ ! $REPLY =~ ^[Yy]$ ]]; then
  echo "Aborted — working tree left as-is, nothing committed."
  exit 0
fi

git add -A
git commit -q -m "Sync from ims2 ($(date +%Y-%m-%d))"
git push origin main

echo "==> Done — https://github.com/ko-evge/IMSD"
```
