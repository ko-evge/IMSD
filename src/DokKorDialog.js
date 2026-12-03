/**
 * DokKorDialog — форма документа "Correction" (kd_op=7, pr_ch=70).
 *
 * Свободная правка остатка склада — привести базу в актуальное состояние
 * (найденный физически товар, расхождение после смены и т.п.). Отдельно от
 * Manufacture (pr_ch=71, DokStoDialog) — здесь нет ни изделий (BOM), ни
 * Options (Products/Components/Executors/Service/Calculate), только чистая
 * фиксация "было / стало / кто делал".
 *
 * Два разных пути добавления строки — разные кнопки, разная механика:
 *   - "Warehouse" — чистый ВЫБОР существующей партии (WarehousePickDialog,
 *     список реального остатка). "До" берётся из выбранной партии, ввод —
 *     только "после" (CorrectionQtyDialog: до = readonly, после = ввод).
 *   - "Add" — как в приходном документе (ItemSearchDialog по всему sprim +
 *     AddPositionDialog: обычные Qty/Price, без до/после — позиции ещё нет,
 *     "до" всегда 0).
 *
 * Общие правила (см. database/correction.php):
 *   - Цена не может быть нулевой (нужна ненулевая себестоимость).
 *   - Позицию нельзя удалить — только свести количество "после" к нулю.
 *     Delete в этом диалоге удаляет только черновую строку документа (ещё
 *     не проведённую), а не саму складскую позицию.
 *   - Новая позиция (через "Add") заводится с поставщиком "своя фирма"
 *     (см. process_correction_doc) — реального поставщика нет.
 *
 * [104] DokKorDialog
 */

import * as ui from './UIKit/index.js';
import { processCorrection } from './processing.js';
import { addHelpButton } from './helpSystem.js';
import { apiPost, fmtNum, hrow, makeDocToolbar } from './docUtils.js';
import { ReportPriDialog } from './ReportPriDialog.js';
import { trs } from './i18n.js';

// ── WarehousePickDialog — "Склад": чистый выбор существующей партии ──────────
// Ничего не создаёт — только показывает, что реально лежит на складе, и
// возвращает выбранную партию (nm_zps известен сразу, "до" берём из неё же).

class WarehousePickDialog {
  constructor(nmSk, onSelect) {
    this.nmSk     = nmSk;
    this.onSelect = onSelect;
    this.rows     = [];
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[560] Select from Warehouse Stock'));
    const w = Math.min(Math.floor(window.innerWidth * 0.75), 900);
    const h = Math.min(Math.floor(window.innerHeight * 0.72), 600);
    this.dialog.setWidth(w + 'px');
    this.dialog.setHeight(h + 'px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';

    const bar = document.createElement('div');
    bar.style.cssText = 'display:flex;gap:8px;padding:8px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0';
    this._search = new ui.Input();
    this._search.element.placeholder = trs('Search by name or part #…');
    this._search.element.addEventListener('input', () => this._filter());
    bar.appendChild(this._search.element);
    wrap.appendChild(bar);

    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setProperty('hideToolbar', true);
    this.grid.setHeaders([
      { key: 'nm_im',  label: trs('Item'),        width: '300px' },
      { key: 'kd_st',  label: trs('Part #'),      width: '120px' },
      { key: 'qty',    label: trs('Qty (now)'),   width: '90px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'price',  label: trs('Price (now)'), width: '90px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'ed_iz',  label: trs('Unit'),        width: '50px' },
    ]);
    this.grid.on('rowDoubleClick', () => this._select());

    const gw = document.createElement('div');
    gw.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
    gw.appendChild(this.grid.element);
    wrap.appendChild(gw);

    this._status = new ui.Label(trs('Loading…'));
    this._status.element.className = 'dpri-status';
    wrap.appendChild(this._status.element);

    this.dialog.setContent(wrap);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const selBtn = new ui.Button(trs('Select'), () => this._select());
    selBtn.setType('primary');
    const cancelBtn = new ui.Button(trs('Cancel'), () => this.dialog.hide());
    footer.appendChild(selBtn.element);
    footer.appendChild(cancelBtn.element);
  }

  async _load() {
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_warehouse_stock', { nm_sk: this.nmSk, dt_dk: '' });
      if (!r.success) throw new Error(r.error);
      this.rows = r.data || [];
      this._filtered = this.rows;
      this.grid.setRows(this.rows);
      this._status.element.textContent = trs('{count} items').replace('{count}', this.rows.length);
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  _filter() {
    const q = this._search.getValue().toLowerCase();
    this._filtered = q
      ? this.rows.filter(r => (r.nm_im || '').toLowerCase().includes(q) || (r.kd_st || '').toLowerCase().includes(q))
      : this.rows;
    this.grid.setRows(this._filtered);
    this._status.element.textContent = `${this._filtered.length} / ${this.rows.length}`;
  }

  _select() {
    const idx = this.grid.currentRow;
    const row = idx >= 0 ? (this._filtered || this.rows)[idx] : null;
    if (!row) { ui.Dialog.alert(trs('Select'), trs('Select an item first')); return; }
    this.dialog.hide();
    this.onSelect({
      kd_im: row.kd_im, nm_im: row.nm_im, kd_st: row.kd_st || '', ed_iz: row.ed_iz || '',
      nm_zps: row.nm_zp, kol_before: parseFloat(row.qty || 0), sm_before: parseFloat(row.price || 0),
    });
  }

  async show() {
    this.dialog.show();
    await this._load();
    setTimeout(() => this._search.focus(), 100);
  }
}

// ── AddPositionDialog — "Добавить": форма [501] New Line, как в приходе ──────
// Один инлайн-попап: кнопка "…" открывает ReferenceDialogDynamic('sprim', ...)
// (тот же справочник, что и в DokPriDialog.LineEditDialog), поля тут же —
// без before/after (позиции ещё нет, "до" всегда 0, сервер это тоже проверит).

class AddPositionDialog {
  constructor(onSave) {
    this.onSave = onSave;
    this._kd_im = 0;
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[501] New Line'));
    this.dialog.setWidth('420px');
    this.dialog.setProperty('autoFocus', false);

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:10px';

    const itemLbl = new ui.Label(trs('Item'));
    itemLbl.element.style.cssText = 'font-size:12px;color:var(--text-muted);margin-bottom:-6px';
    body.appendChild(itemLbl.element);

    const itemRow = document.createElement('div');
    itemRow.style.cssText = 'display:flex;gap:6px;align-items:center';
    this._itemLabel = new ui.Label(trs('— select item —'));
    this._itemLabel.element.style.cssText = 'flex:1;padding:4px 8px;border:1px solid var(--border-color);border-radius:var(--shape-field, 4px);background:var(--bg-field-choice,#eaf7ee);font-size:13px;min-height:28px';
    const pickBtn = new ui.Button(trs('…'), () => this._pickItem());
    pickBtn.element.style.cssText = 'width:32px;padding:0;flex-shrink:0';
    this._pickBtn = pickBtn.element;
    itemRow.appendChild(this._itemLabel.element);
    itemRow.appendChild(pickBtn.element);
    body.appendChild(itemRow);

    const mkRow = (label, key, type = 'text') => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = new ui.Label(label);
      lbl.element.style.cssText = 'width:100px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
      const inp = new ui.Input();
      if (type === 'number') { inp.element.type = 'number'; inp.element.step = 'any'; }
      row.appendChild(lbl.element); row.appendChild(inp.element);
      this[`_inp_${key}`] = inp;
      return row;
    };

    body.appendChild(mkRow(trs('Part #'), 'kd_st'));
    body.appendChild(mkRow(trs('Qty'),    'kol_op', 'number'));
    body.appendChild(mkRow(trs('Unit'),   'ed_iz'));
    body.appendChild(mkRow(trs('Price'),  'sm_op', 'number'));

    const hint = document.createElement('div');
    hint.style.cssText = 'font-size:11px;color:var(--text-muted)';
    hint.textContent = trs('New position — price must be greater than zero.');
    body.appendChild(hint);

    this.dialog.setContent(body);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const okBtn = new ui.Button(trs('OK'), () => this._save());
    okBtn.setType('primary');
    const cancelBtn = new ui.Button(trs('Cancel'), () => this.dialog.hide());
    footer.appendChild(okBtn.element);
    footer.appendChild(cancelBtn.element);
  }

  _pickItem() {
    import('./ReferenceDialogDynamic.js').then(({ ReferenceDialogDynamic }) => {
      const dlg = new ReferenceDialogDynamic('sprim', 'Select Item', 'sprim', (rec) => {
        this._kd_im = rec.kd_im || 0;
        const name = rec.im_tb || rec.im_tb2 || '';
        this._itemLabel.element.textContent = name || String(this._kd_im);
        if (!this._inp_kd_st.getValue() && rec.kd_st) this._inp_kd_st.setValue(rec.kd_st);
        if (!this._inp_ed_iz.getValue() && rec.ed_iz) this._inp_ed_iz.setValue(rec.ed_iz);
      });
      dlg.show().then(() => {
        // Dialog.hide() не возвращает фокус сам — без этого после выбора
        // товара (или закрытия без выбора) снова нужна мышь.
        dlg.dialog.on('close', () => this._pickBtn?.focus());
      });
    });
  }

  _save() {
    if (!this._kd_im) { ui.Dialog.alert(trs('Error'), trs('Please select an item')); return; }
    const kol_after = parseFloat(this._inp_kol_op.getValue());
    const sm_after  = parseFloat(this._inp_sm_op.getValue());
    if (isNaN(kol_after) || kol_after <= 0) { ui.Dialog.alert(trs('Error'), trs('Enter quantity greater than zero')); return; }
    if (isNaN(sm_after) || sm_after <= 0) { ui.Dialog.alert(trs('Error'), trs('Price must be greater than zero')); return; }
    this.onSave({
      kd_im: this._kd_im,
      kd_st: this._inp_kd_st.getValue(),
      ed_iz: this._inp_ed_iz.getValue(),
      kol_after, sm_after,
    });
    this.dialog.hide();
  }

  show() {
    this.dialog.show();
    setTimeout(() => this._pickBtn?.focus(), 0);
  }
}

// ── CorrectionQtyDialog — ввод "после" (кол-во/цена), "до" только для чтения ──

class CorrectionQtyDialog {
  constructor(item, onConfirm) {
    this.item      = item;
    this.onConfirm = onConfirm;
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[561] Correction — ') + (this.item.nm_im || 'Item'));
    this.dialog.setWidth('380px');

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:12px';

    const mkRow = (label, val, key, readOnly = false) => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = new ui.Label(label);
      lbl.element.style.cssText = 'width:120px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
      const inp = new ui.Input();
      // Только для чтения — обычный текст: fmtNum() даёт «1,500.00» с разделителем тысяч, а
      // type=number такое значение отбрасывает (поле оставалось пустым; F-11)
      inp.element.type = readOnly ? 'text' : 'number';
      inp.element.step = 'any';
      if (readOnly) { inp.element.readOnly = true; inp.element.style.cssText = 'background:var(--bg-panel);color:var(--text-muted)'; }
      inp.setValue(val != null ? String(val) : '');
      row.appendChild(lbl.element); row.appendChild(inp.element);
      this[`_${key}`] = inp;
      return row;
    };

    body.appendChild(mkRow(trs('Qty before'),   fmtNum(this.item.kol_before, 4), 'kol_before', true));
    body.appendChild(mkRow(trs('Price before'), fmtNum(this.item.sm_before, 2),  'sm_before',  true));
    body.appendChild(mkRow(trs('Qty after'),    this.item.kol_after != null ? this.item.kol_after : '', 'kol_after'));
    body.appendChild(mkRow(trs('Price after'),  this.item.sm_after  != null ? this.item.sm_after  : (this.item.sm_before || ''), 'sm_after'));

    const hint = document.createElement('div');
    hint.style.cssText = 'font-size:11px;color:var(--text-muted)';
    hint.textContent = trs('Price after must be greater than zero. To remove a position, set Qty after = 0.');
    body.appendChild(hint);

    this.dialog.setContent(body);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const okBtn = new ui.Button(trs('OK'), () => this._confirm());
    okBtn.setType('primary');
    okBtn.setFKey('Enter');
    const cancelBtn = new ui.Button(trs('Cancel'), () => this.dialog.hide());
    cancelBtn.setFKey('Esc');
    footer.appendChild(okBtn.element);
    footer.appendChild(cancelBtn.element);
  }

  _confirm() {
    const kol_after = parseFloat(this._kol_after.getValue());
    const sm_after  = parseFloat(this._sm_after.getValue());
    if (isNaN(kol_after) || kol_after < 0) { ui.Dialog.alert(trs('Error'), trs('Enter quantity after (0 or more)')); return; }
    if (isNaN(sm_after) || sm_after <= 0) { ui.Dialog.alert(trs('Error'), trs('Price after must be greater than zero')); return; }
    this.onConfirm({ kol_after, sm_after });
    this.dialog.hide();
  }

  show() {
    this.dialog.show();
    setTimeout(() => this._kol_after.element.focus(), 100);
  }
}

// ── DokKorDialog ────────────────────────────────────────────────────────────

export class DokKorDialog {
  constructor(doc, onRefresh) {
    this.doc       = doc;
    this.onRefresh = onRefresh;
    this.lines     = [];
    this._build();
  }

  _build() {
    const doc = this.doc;
    this.dialog = new ui.Dialog(`[104] ${trs('Correction')}  №${doc.document_code}  ${doc.document_date}`);
    this.dialog.setProperty('autoFocus', false);

    const w = Math.min(Math.floor(window.innerWidth  * 0.85), 1100);
    const h = Math.min(Math.floor(window.innerHeight * 0.8), 680);
    this.dialog.setWidth(w + 'px');
    this.dialog.setHeight(h + 'px');

    const wrap = document.createElement('div');
    wrap.className = 'dpri-wrap';

    wrap.appendChild(makeDocToolbar([
      { label: trs('Processing'), onClick: () => processCorrection(this.doc, () => { this.onRefresh?.(); this.dialog.hide(); }), title: trs('Process document (OBRKOR)') },
      { label: trs('Reports'),    onClick: () => new ReportPriDialog(this.doc).show(), title: trs('Print / export') },
    ]));

    const hdr = document.createElement('div');
    hdr.className = 'dpri-header';
    const col1 = document.createElement('div'); col1.className = 'dpri-hcol';
    col1.appendChild(hrow(trs('Number'),    doc.document_code));
    col1.appendChild(hrow(trs('Date'),      doc.document_date));
    col1.appendChild(hrow(trs('Operation'), doc.description));
    const col2 = document.createElement('div'); col2.className = 'dpri-hcol';
    col2.appendChild(hrow(trs('Warehouse'), doc.warehouse));
    const col3 = document.createElement('div'); col3.className = 'dpri-hcol';
    if (doc.text) col3.appendChild(hrow(trs('Comment'), doc.text));
    hdr.appendChild(col1); hdr.appendChild(col2); hdr.appendChild(col3);
    wrap.appendChild(hdr);

    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setProperty('hideToolbar', true);
    this.grid.setHeaders([
      { key: 'nm_im',      label: trs('Item'),        width: '260px' },
      { key: 'kd_st',      label: trs('Part #'),      width: '110px' },
      { key: 'kol_before', label: trs('Qty before'),  width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'kol_after',  label: trs('Qty after'),   width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'sm_before',  label: trs('Price before'),width: '85px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'sm_after',   label: trs('Price after'), width: '85px', align: 'right', formatter: v => fmtNum(v, 2) },
    ]);
    // St не показываем: get_doc_lines всегда фильтрует st_dk='1' (открытые
    // строки), поэтому колонка/условие по ней никогда не меняются — мёртвый код.
    this.grid.setRowStyle((row) => {
      if (parseFloat(row.kol_after) < 0.0001) return { color: 'var(--error-color)' };  // позиция сведена к нулю
      return null;
    });

    const gw = document.createElement('div');
    gw.className = 'dpri-grid-wrap';
    gw.appendChild(this.grid.element);
    wrap.appendChild(gw);

    this._status = new ui.Label(trs('Loading…'));
    this._status.element.className = 'dpri-status';
    wrap.appendChild(this._status.element);

    this.dialog.setContent(wrap);
    this.dialog.setFillSpace(true);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';

    // Склад — чистый выбор: показывает, что реально лежит на складе, ничего
    // не создаёт, только фиксирует "до" из выбранной партии.
    const whBtn = new ui.Button(trs('Warehouse'), () => this._onWarehouse());
    whBtn.setType('primary');
    whBtn.setFKey('Ins');

    // Добавить — как в приходном документе: ищем товар в справочнике и сразу
    // вводим кол-во/цену новой позиции (которой на складе ещё нет).
    const addBtn = new ui.Button(trs('Add'), () => this._onAddNew());
    addBtn.setFKey('F3');

    const editBtn = new ui.Button(trs('Edit'), () => this._onEdit());
    editBtn.setFKey('F4');

    const delBtn = new ui.Button(trs('Delete'), () => this._onDelete());
    delBtn.element.title = trs('Remove this DRAFT line (not yet processed) — does not affect stock');
    delBtn.setFKey('Del');

    const clearBtn = new ui.Button(trs('Clear'), () => this._onClear());
    clearBtn.element.title = trs('Delete all lines in this document');

    const closeBtn = new ui.Button(trs('Close'), () => { this.dialog.hide(); if (this.onRefresh) this.onRefresh(); });
    closeBtn.setFKey('Esc');

    footer.append(whBtn.element, addBtn.element, editBtn.element, delBtn.element, clearBtn.element, closeBtn.element);

    this.dialog.setFKeys({
      'Insert': () => this._onWarehouse(),
      'Delete': () => this._onDelete(),
      'Escape': () => { this.dialog.hide(); if (this.onRefresh) this.onRefresh(); },
    });
  }

  async show() {
    this.dialog.show();
    addHelpButton(this.dialog, 'DokKorDialog');
    await this._loadLines();
    setTimeout(() => this.grid.element?.querySelector('table')?.focus(), 50);
  }

  async _loadLines() {
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_doc_lines', { nm_zp: this.doc.nm_zp });
      if (!r.success) throw new Error(r.error);
      this.lines = r.data || [];
      this._renderGrid();
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  _renderGrid() {
    const rows = this.lines.map((l) => ({
      _line: l,
      nm_im: l.nm_im || '—',
      kd_st: l.kd_st || '',
      kol_before: l.kol_op,
      kol_after:  l.kol_op1,
      sm_before:  l.sm_op,
      sm_after:   l.sm_op1,
    }));
    this.grid.setRows(rows);
    this._status.element.textContent = trs('Lines: {count}').replace('{count}', this.lines.length);
  }

  _currentLine() {
    const idx = this.grid.currentRow;
    return idx >= 0 ? this.lines[idx] : null;
  }

  // Склад — выбрать существующую партию, поправить её "до → после".
  _onWarehouse() {
    const nmSk = this.doc.nm_sk || 0;
    const picker = new WarehousePickDialog(nmSk, (item) => {
      const qty = new CorrectionQtyDialog(item, async (vals) => {
        try {
          const r = await apiPost('add_correction_line', {
            nm_zpd: this.doc.nm_zp,
            kd_dk:  this.doc.document_code,
            dt_dk:  this.doc.document_date,
            nm_sk:  nmSk,
            kd_im:  item.kd_im,
            kd_st:  item.kd_st || '',
            ed_iz:  item.ed_iz || '',
            nm_zps: item.nm_zps,
            kol_after: vals.kol_after,
            sm_after:  vals.sm_after,
          });
          if (!r.success) throw new Error(r.error);
          await this._loadLines();
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
      });
      qty.show();
    });
    picker.show();
  }

  // Добавить — форма [501] New Line (как в приходном документе): выбор товара
  // и Qty/Price в одном попапе (позиции ещё нет на складе, "до" всегда 0).
  _onAddNew() {
    const nmSk = this.doc.nm_sk || 0;
    const add = new AddPositionDialog(async (vals) => {
      try {
        const r = await apiPost('add_correction_line', {
          nm_zpd: this.doc.nm_zp,
          kd_dk:  this.doc.document_code,
          dt_dk:  this.doc.document_date,
          nm_sk:  nmSk,
          kd_im:  vals.kd_im,
          kd_st:  vals.kd_st || '',
          ed_iz:  vals.ed_iz || '',
          nm_zps: 0,
          kol_after: vals.kol_after,
          sm_after:  vals.sm_after,
        });
        if (!r.success) throw new Error(r.error);
        await this._loadLines();
      } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    });
    add.show();
  }

  _onEdit() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('Edit'), trs('Select a line first')); return; }
    if (String(line.st_dk) === '0') { ui.Dialog.alert(trs('Edit'), trs('Line is already processed')); return; }

    const qty = new CorrectionQtyDialog({
      nm_im: line.nm_im, kol_before: line.kol_op, sm_before: line.sm_op,
      kol_after: line.kol_op1, sm_after: line.sm_op1,
    }, async (vals) => {
      try {
        const r = await apiPost('update_correction_line', {
          nm_zp: line.nm_zp, kol_after: vals.kol_after, sm_after: vals.sm_after,
        });
        if (!r.success) throw new Error(r.error);
        await this._loadLines();
      } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    });
    qty.show();
  }

  _onDelete() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('Delete'), trs('Select a line first')); return; }
    ui.Dialog.confirm(
      trs('Delete draft line: {name}? (only removes the unprocessed line, stock is untouched)').replace('{name}', line.nm_im || '#' + line.nm_zp),
      async () => {
        try {
          const r = await apiPost('delete_opr_line', { nm_zp: line.nm_zp });
          if (!r.success) throw new Error(r.error);
          await this._loadLines();
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
      }
    );
  }

  _onClear() {
    if (!this.lines.length) { ui.Dialog.alert(trs('Clear'), trs('Document has no lines')); return; }
    ui.Dialog.confirm(
      trs('Delete all {count} line(s) in this document? This cannot be undone.').replace('{count}', this.lines.length),
      async () => {
        try {
          const r = await apiPost('clear_doc_lines', { nm_zpd: this.doc.nm_zp });
          if (!r.success) throw new Error(r.error);
          await this._loadLines();
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
      }
    );
  }
}
