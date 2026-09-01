/**
 * documents.js — управление списком документов (ms_dok).
 *
 * ms_dok — главная таблица всех финансово-складских операций.
 * Каждый документ имеет тип (kd_op), который определяет его смысл:
 *   1 — Receiving    приход товара от поставщика
 *   2 — Expenditure  расход/перемещение со склада
 *   3 — Cash/Bank    денежная операция (касса, банк)
 *   4 — Order        заказ поставщику (надстройка, объединяет документы)
 *   5 — Selling      продажа клиенту
 *   7 — Workshop     производство/корректировка склада (+ изделие, - компоненты)
 *   9 — Discount     скидка/корректировка цены
 *
 * Модуль отвечает за:
 *  - загрузку и кэширование списка документов
 *  - диалог "All Documents" с гридом и кнопками
 *  - диспетчеризацию открытия нужной формы по kd_op
 */

import * as ui from './UIKit/index.js';
import { apiCall, openReport } from './api.js';
import { appState, uiElements } from './state.js';
import { showColorDialog } from './ColorDialog.js';
import { setBreadcrumb, showHome, showMenuScreen } from './shell.js';
import { acsDocType } from './access.js';
import { addHelpButton } from './helpSystem.js';
import { SeekDialog } from './SeekDialog.js';
import { trs } from './i18n.js';

// Текущий фильтр документов — { field, value, label } или null
let _docFilter = null;

// ── Загрузка документов ──────────────────────────────────────────────────────

export async function loadDocuments() {
  try {
    // get_alldoc возвращает плоский список с уже подставленными именами
    // (поставщик, склад, операция) — join делает сервер, не клиент
    const result = await apiCall('get_alldoc', { user_id: appState.user?.user_id || 1 });
    if (result.success && result.data) {
      appState.documents = result.data;
      if (uiElements.docsGrid) uiElements.docsGrid.setRows(_getFilteredDocs());
      if (uiElements.docsStatusBar) {
        const shown = result.shown ?? result.data.length;
        const total = result.total ?? shown;
        uiElements.docsStatusBar.textContent =
          shown === total
            ? trs('Unprocessed documents: {total}').replace('{total}', total)
            : trs('Showing {shown} of {total} unprocessed documents').replace('{shown}', shown).replace('{total}', total);
      }
    } else {
      alert(trs('Failed to load documents: {error}').replace('{error}', result.error || ''));
    }
  } catch (e) {
    alert(trs('Failed to load documents: {error}').replace('{error}', e.message));
  }
}

// ── Диспетчер открытия формы ─────────────────────────────────────────────────
// Каждый тип операции имеет свой интерфейс — разные поля, кнопки, логика.
// Формы грузятся динамически (lazy import) чтобы не тянуть всё при старте.

export function openSelectedDocument() {
  const doc = appState.selectedDocument;
  if (!doc?.nm_zp) { ui.Dialog.alert(trs('Open'), trs('Please select a document first')); return; }

  const kdOp = String(doc.kd_op || '');

  if (!acsDocType(kdOp)) { ui.Dialog.alert(trs('Access'), trs('This document type is not available')); return; }

  // Прямые соответствия kd_op → файл формы
  const dispatch = {
    '1': () => import('./DokPriDialog.js').then(({ DokPriDialog }) => new DokPriDialog(doc, loadDocuments).show()),
    // pr_ch=70 Correction (своя форма, без изделий/BOM) vs 71 Manufacture —
    // делят kd_op=7, но это разные документы по смыслу. См. DokKorDialog.js.
    '7': () => Number(doc.pr_ch) === 70
      ? import('./DokKorDialog.js').then(({ DokKorDialog }) => new DokKorDialog(doc, loadDocuments).show())
      : import('./DokStoDialog.js').then(({ DokStoDialog }) => new DokStoDialog(doc, loadDocuments).show()),
    '3': () => import('./DokKasDialog.js').then(({ DokKasDialog }) => new DokKasDialog(doc, loadDocuments).show()),
    '4': () => import('./DokChDialog.js').then(({ DokChDialog })   => new DokChDialog(doc, loadDocuments).show()),
  };

  // 2, 5, 9 используют одну форму DokRasDialog с разными настройками заголовка
  const run = dispatch[kdOp]
    ?? (['2','5','9'].includes(kdOp)
        ? () => import('./DokRasDialog.js').then(({ DokRasDialog }) => new DokRasDialog(doc, loadDocuments).show())
        : () => import('./DocumentViewDialog.js').then(({ DocumentViewDialog }) => new DocumentViewDialog(doc).show()));

  run().catch(e => ui.Dialog.alert(trs('Error'), e.message));
}

// ── Окно "All Documents" ─────────────────────────────────────────────────────

// Возвращает документы с учётом текущего фильтра
function _getFilteredDocs() {
  const docs = appState.documents || [];
  if (!_docFilter) return docs;
  return docs.filter(d => String(d[_docFilter.field] ?? '') === String(_docFilter.value));
}

export function createAllDocumentsWindow() {
  const dialog = new ui.Dialog(trs('[110] All Documents'));
  dialog.setWidth(Math.floor(window.innerWidth * 0.8) + 'px');
  dialog.setHeight(Math.floor(window.innerHeight * 0.8) + 'px');
  dialog.setFillSpace(true);

  const grid = new ui.Grid();
  grid.setProperty('multiSelect', false);
  grid.setProperty('highlightRow', true);
  grid.setProperty('keyboard', true);
  grid.setProperty('hideToolbar', true);
  grid.setHeaders([
    { key: 'document_code', label: trs('Number'),        width: '80px'  },
    { key: 'document_date', label: trs('Date'),           width: '100px' },
    { key: 'description',   label: trs('Operation'),      width: '120px' },
    { key: 'partner_code',  label: trs('Company'),        width: '150px' },
    { key: 'warehouse',     label: trs('Warehouse'),      width: '120px' },
    { key: 'order_num',     label: trs('Order'),          width: '100px' },
    { key: 'bank_code',     label: trs('Bank'),           width: '100px' },
    { key: 'warehouse_out', label: trs('Warehouse(Out)'), width: '120px' },
    {
      key: 'color', label: trs('Color'), width: '80px',
      // Цвет хранится как hex-строка, отображаем цветным квадратом
      formatter: v => v?.trim()
        ? `<div style="width:30px;height:30px;background:${v};border:1px solid #ccc;border-radius:3px;display:inline-block"></div>`
        : '',
    },
    { key: 'text', label: trs('Comment'), width: '200px' },
  ]);

  // selectedDocument синхронизируется при любом изменении текущей строки
  // Использует отфильтрованный список — grid отображает именно его
  const syncSelected = () => {
    const idx = grid.currentRow;
    appState.selectedDocument = idx >= 0 ? (_getFilteredDocs()[idx] ?? null) : null;
  };

  grid.on('rowClick', syncSelected);
  grid.on('currentRowChanged', syncSelected);
  // Двойной клик = открыть форму документа
  grid.on('rowDoubleClick', () => { syncSelected(); openSelectedDocument(); });

  // Статусная строка — количество документов
  const statusBar = document.createElement('div');
  statusBar.className = 'docs-statusbar';
  statusBar.textContent = trs('Loading…');

  const wrap = document.createElement('div');
  wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';
  wrap.appendChild(grid.element);
  wrap.appendChild(statusBar);

  dialog.setContent(wrap);
  uiElements.docsStatusBar = statusBar;

  // ── Кнопки ──────────────────────────────────────────────────────────────────
  const footer = dialog.getFooter();
  footer.innerHTML = '';

  const mkBtn = (label, cb, fKey) => {
    const b = new ui.Button(label, cb);
    if (fKey) b.setFKey(fKey);
    footer.appendChild(b.element);
    return b;
  };

  const onOpen = () => { syncSelected(); openSelectedDocument(); };

  // New — открывает NewDocumentDialog: сначала выбор операции, потом поля шапки
  const onNew = () => {
    import('./NewDocumentDialog.js').then(({ NewDocumentDialog }) =>
      new NewDocumentDialog(loadDocuments).show()
    );
  };

  // Delete — мягкое удаление: ставит pr_dl='1' в ms_dok, данные остаются в БД
  const onDelete = () => {
    const doc = appState.selectedDocument;
    if (!doc) { ui.Dialog.alert(trs('Delete'), trs('Please select a document first')); return; }
    ui.Dialog.confirm(
      `${trs('DELETE THE DOCUMENT?')}  №${doc.document_code}  ${doc.document_date}`,
      async () => {
        try {
          const r = await apiCall('delete_dok', {
            nm_zp: doc.nm_zp, kd_dk: doc.document_code,
            kd_op: doc.kd_op, dt_dk: doc.document_date,
          });
          if (r.success) { appState.selectedDocument = null; await loadDocuments(); }
          else ui.Dialog.alert(trs('Error'), r.error || trs('Delete failed'));
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
      }
    );
  };

  // Color — пометить документ цветом важности (хранится в ms_dok.color)
  const onColor = () => {
    const idx = grid.currentRow;
    if (idx < 0) { ui.Dialog.alert(trs('Color'), trs('Please select a document first')); return; }
    const docData = appState.documents[idx];
    const rows    = grid.element.querySelector('tbody')?.querySelectorAll('tr');
    if (docData && rows?.[idx]) showColorDialog(rows[idx], docData, loadDocuments);
  };

  // Открывает SeekDialog для нужного справочника и применяет фильтр
  const openFilter = (table, codeField, nameField, title, docField) => {
    new SeekDialog(table, codeField, nameField, title).show((code, name) => {
      _docFilter = { field: docField, value: code, label: name };
      grid.setRows(_getFilteredDocs());
      dialog.setTitle(`[110] ${trs('All Documents')} — ${name}`);
      uiElements.docsStatusBar.textContent =
        trs('Filter: {name} — {count} documents').replace('{name}', name).replace('{count}', _getFilteredDocs().length);
    });
  };

  const onClearFilter = () => {
    _docFilter = null;
    grid.setRows(_getFilteredDocs());
    dialog.setTitle('[110] All Documents');
    const docs = _getFilteredDocs();
    uiElements.docsStatusBar.textContent = trs('{count} documents').replace('{count}', docs.length);
  };

  mkBtn(trs('Open'),   onOpen,   'F2');
  mkBtn(trs('New'),    onNew,    'F3');
  mkBtn(trs('Delete'), onDelete, 'F4');
  mkBtn(trs('Report'), () => {
    openReport('reports/doc_registry/doc_registry.php?completeness=full');
  }, 'F9');
  mkBtn(trs('Color'),  onColor,  'F8');

  // Выпадающее меню фильтров
  const filterMenu = new ui.DropdownMenu(trs('Filter'));
  // sprchk: pr_ch = первичный ключ операции, im_ch = название
  filterMenu.addItem(trs('By Operation'), () => openFilter('sprchk', 'pr_ch', 'im_ch', trs('Operations'), 'pr_ch'));
  filterMenu.addItem(trs('By Company'),   () => openFilter('sprps',  'kd_ps', 'im_ps', trs('Companies'),  'kd_ps'));
  filterMenu.addItem(trs('By Warehouse'), () => openFilter('sprsk',  'nm_sk', 'im_sk', trs('Warehouses'), 'nm_sk'));
  filterMenu.addItem(trs('---'));
  filterMenu.addItem(trs('Show All'),     onClearFilter);
  footer.appendChild(filterMenu.element);

  const closeBtn = new ui.Button(trs('Close'), () => dialog.hide());
  closeBtn.setFKey('Esc');
  footer.appendChild(closeBtn.element);

  dialog.setFKeys({
    'F2':     onOpen,
    'F3':     onNew,
    'F4':     onDelete,
    'F5':     loadDocuments,
    'F8':     onColor,
    'Enter':  onOpen,
    'Escape': () => dialog.hide(),
  });

  uiElements.docsGrid = grid;
  return dialog;
}

// Заглушка — форма одного документа (пока не используется, оставлена для будущего)
export function createDocumentWindow() {
  const dialog = new ui.Dialog(trs('[603] Document'));
  const form = new ui.Form();
  ['number','date','operation','company','warehouse','comment'].forEach(f =>
    form.addField(f, { label: f.charAt(0).toUpperCase() + f.slice(1), type: f === 'date' ? 'date' : 'text' })
  );
  dialog.setContent(form.element);
  const footer = dialog.getFooter();
  footer.innerHTML = '';
  const saveBtn = new ui.Button(trs('Save'), () => dialog.hide());
  saveBtn.element.classList.add('primary');
  footer.appendChild(saveBtn.element);
  footer.appendChild(new ui.Button(trs('Close'), () => dialog.hide()).element);
  uiElements.docForm = form;
  return dialog;
}

// ── Точка входа из кнопки меню F2 ───────────────────────────────────────────

export async function showDocumentsWindow() {
  showMenuScreen();
  setBreadcrumb([
    { label: trs('Home'),      action: showHome },
    { label: trs('Documents'), action: showDocumentsWindow },
  ]);
  if (!uiElements.allDocsWindow) return;

  // Загружаем свежий список каждый раз — документы могут меняться в других окнах
  await loadDocuments();

  uiElements.allDocsWindow.show();
  addHelpButton(uiElements.allDocsWindow, 'Documents');
  if (uiElements.docsGrid?.table) {
    setTimeout(() => uiElements.docsGrid.table.focus(), 100);
  }
}
