/**
 * DokPriDialog — форма документа "Receiving" (kd_op = '1', Приход).
 *
 * Приход — фиксирует поступление товара от поставщика на склад.
 * Строки документа пишутся в ms_opr, pr_op = '+' (товар прибавляется к остатку).
 *
 * Шапка (из ms_dok): номер (kd_dk), дата (dt_dk), поставщик (kd_ps → sprps),
 *   склад (nm_sk → sprsk), операция (description), заказ (nm_zak).
 * Строки (ms_opr): товар (kd_im → sprim), каталожный № (kd_st), кол-во (kol_op),
 *   единица (ed_iz), себестоимость (bs_iz), цена (sm_op), сумма (kol_op × sm_op), примечание.
 *
 * LineEditDialog — вспомогательный попап для ввода одной строки:
 *   сначала ищем товар через search_ref('sprim'), потом вводим кол-во и цену.
 *
 * Кнопки / клавиши: New (Ins), Delete (Del), Save (F2), Close (Esc).
 */

import * as ui from './UIKit/index.js';
import { processDocument } from './processing.js';
import { addHelpButton } from './helpSystem.js';
import { apiPost, fmtNum, hrow as headerRow, makeDocToolbar } from './docUtils.js';
import { SerialNumberDialog } from './SerialNumberDialog.js';
import { ReportPriDialog } from './ReportPriDialog.js';
import { ReservationDialog } from './ReservationDialog.js';
import { SumsDialog } from './SumsDialog.js';
import { PersonalDialog } from './PersonalDialog.js';
import { CalculateDialog } from './CalculateDialog.js';
import { LocationDialog } from './LocationDialog.js';
import { HistoryDialog } from './HistoryDialog.js';
import { acsFeature } from './access.js';
import { trs } from './i18n.js';

// ── LineEditDialog — popup для ввода / редактирования строки ────────────────

class LineEditDialog {
  /**
   * @param {object}   defaults  — prefill values {kd_im, nm_im, kd_st, kol_op, sm_op, bs_iz, ed_iz, textp}
   * @param {function} onSave    — called with filled values object
   */
  constructor(defaults, onSave) {
    this.onSave = onSave;
    this._build(defaults || {});
  }

  _build(d) {
    this.dialog = new ui.Dialog(d.nm_zp ? `[501] ${trs('Edit Line')}` : `[501] ${trs('New Line')}`);
    this.dialog.setWidth('480px');
    this.dialog.setProperty('autoFocus', false);

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:10px';

    // Item name (read-only display + hidden kd_im)
    this._kd_im = d.kd_im || 0;
    const itemRow = document.createElement('div');
    itemRow.style.cssText = 'display:flex;gap:6px;align-items:center';
    this._itemLabel = new ui.Label(d.nm_im || '— select item —');
    this._itemLabel.element.style.cssText = 'flex:1;padding:4px 8px;border:1px solid var(--border-color);border-radius:var(--shape-field, 4px);background:var(--bg-field-choice,#eaf7ee);font-size:13px;min-height:28px';
    const pickBtn = new ui.Button(trs('…'), () => this._pickItem());
    pickBtn.element.style.cssText = 'width:32px;padding:0;flex-shrink:0';
    this._pickBtn = pickBtn.element;
    itemRow.appendChild(this._itemLabel.element);
    itemRow.appendChild(pickBtn.element);

    this._addField = (label, key, value, type = 'text') => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = new ui.Label(label);
      lbl.element.style.cssText = 'width:120px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
      const inp = new ui.Input();
      if (type === 'number') { const el = inp.element; el.type = 'number'; el.step = 'any'; }
      if (type === 'date')   { inp.element.type = 'date'; }
      inp.setValue(value != null ? String(value) : '');
      row.appendChild(lbl.element);
      row.appendChild(inp.element);
      this[`_inp_${key}`] = inp;
      return row;
    };

    body.appendChild(this._label('Item'));
    body.appendChild(itemRow);
    body.appendChild(this._addField('Part #',    'kd_st',  d.kd_st  || ''));
    body.appendChild(this._addField('Qty',       'kol_op', d.kol_op || '', 'number'));
    body.appendChild(this._addField('Unit',      'ed_iz',  d.ed_iz  || ''));
    body.appendChild(this._addField('Cost price','bs_iz',  d.bs_iz  || '', 'number'));
    body.appendChild(this._addField('Price',     'sm_op',  d.sm_op  || '', 'number'));
    // dt_god — дата годности партии (ms_skl.dt_god). Задаётся здесь, на приходе,
    // и дальше едет вместе с партией по всем документам (расход/уценка/производство
    // читают её со склада, не вводят заново) — тот же принцип, что и у цены (sm_tk).
    body.appendChild(this._addField('Expiry date','dt_god', d.dt_god || '', 'date'));
    body.appendChild(this._addField('Note',      'textp',  d.textp  || ''));

    this.dialog.setContent(body);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';

    const saveBtn = new ui.Button(trs('OK'), () => this._save(d));
    saveBtn.setType('primary');
    const cancelBtn = new ui.Button(trs('Cancel'), () => this.dialog.hide());
    cancelBtn.element;
    footer.appendChild(saveBtn.element);
    footer.appendChild(cancelBtn.element);
  }

  _label(text) {
    const lbl = new ui.Label(text);
    lbl.element.style.cssText = 'font-size:12px;color:var(--text-muted);margin-bottom:-6px';
    return lbl.element;
  }

  _pickItem() {
    import('./ReferenceDialogDynamic.js').then(({ ReferenceDialogDynamic }) => {
      // ReferenceDialogDynamic(refCode, refName, tableName, onSelect)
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

  _save(d) {
    if (!this._kd_im) { ui.Dialog.alert(trs('Save'), trs('Please select an item')); return; }
    const kol = parseFloat(this._inp_kol_op.getValue()) || 0;
    const smo = parseFloat(this._inp_sm_op.getValue())  || 0;
    this.onSave({
      nm_zp:  d.nm_zp  || null,
      kd_im:  this._kd_im,
      nm_im:  this._itemLabel.element.textContent,
      kd_st:  this._inp_kd_st.getValue(),
      kol_op: kol,
      ed_iz:  this._inp_ed_iz.getValue(),
      bs_iz:  parseFloat(this._inp_bs_iz.getValue()) || 0,
      sm_op:  smo,
      // В приходе обе цены — ЗА ЕДИНИЦУ (docs/database/db_fields.md, «Смысл sm_op и sm_op1»):
      // sm_op — себестоимость (process_receiving_doc делает из неё ms_skl.sm_tk партии,
      // Calculate добавляет к ней долю доп. расходов); sm_op1 — цена поставщика по накладной
      // (каталог ms_prs и итог документа kol_op * sm_op1). Раньше в sm_op1 писалась сумма
      // строки kol*цена — итог документа выходил в kol раз больше (аудит 2026-10-03, I-05).
      // До Calculate обе равны введённой цене; при правке уже рассчитанной строки без смены
      // цены сохраняем цену поставщика, которую Calculate не трогал.
      sm_op1: (d.nm_zp && d.sm_op1 && parseFloat(d.sm_op) === smo) ? parseFloat(d.sm_op1) : smo,
      dt_god: this._inp_dt_god.getValue() || '',
      textp:  this._inp_textp.getValue(),
    });
    this.dialog.hide();
  }

  show() {
    this.dialog.show();
    // Фокус на кнопку выбора товара — первое действие при создании строки
    setTimeout(() => this._pickBtn?.focus(), 0);
  }
}

// ── DokPriDialog ─────────────────────────────────────────────────────────────

export class DokPriDialog {
  constructor(doc, onRefresh) {
    this.doc       = doc;        // full document row from get_alldoc
    this.onRefresh = onRefresh;  // called after changes so parent grid refreshes
    this.lines     = [];
    this._build();
  }

  _build() {
    const doc = this.doc;
    this.dialog = new ui.Dialog(`[101] ${trs('Receiving')}  №${doc.document_code}  ${doc.document_date}`);
    this.dialog.setProperty('autoFocus', false); // фокус управляется вручную → на грид

    const w = Math.min(Math.floor(window.innerWidth  * 0.88), 1200);
    const h = Math.min(Math.floor(window.innerHeight * 0.85), 740);
    this.dialog.setWidth(w + 'px');
    this.dialog.setHeight(h + 'px');

    // ── layout ──
    const wrap = document.createElement('div');
    wrap.className = 'dpri-wrap';

    // ── top toolbar ──────────────────────────────────────────────────────
    const nyi = (name) => () => ui.Dialog.alert(name, trs('Not yet implemented'));

    const toolbar = makeDocToolbar([
      { label: trs('Processing'), onClick: () => processDocument(doc, () => { this.onRefresh?.(); this.dialog.hide(); }), title: trs('Process document (post to stock)') },
      { label: trs('Reports'),    onClick: () => this._onReports(), title: trs('Print / export document') },
    ]);

    // Options ▾ dropdown menu — filtered by access
    this._optMenu = new ui.DropdownMenu(trs('Options'));
    if (acsFeature('serial_numbers')) this._optMenu.addItem(trs('Serial Numbers'), () => this._onSerialNumber());
    if (acsFeature('reservation'))   this._optMenu.addItem(trs('Reservation'),    () => this._onReservation());
    if (acsFeature('location'))      this._optMenu.addItem(trs('Location'),       () => this._onLocation());
    this._optMenu.addItem(trs('---'));
    if (acsFeature('charges'))       this._optMenu.addItem(trs('Charges'),        () => this._onSums());
    if (acsFeature('personal'))      this._optMenu.addItem(trs('Personal'),       () => this._onPersonal());
    if (acsFeature('calculate'))     this._optMenu.addItem(trs('Calculate'),      () => this._onCalculate());
    this._optMenu.addItem(trs('---'));
    if (acsFeature('history'))       this._optMenu.addItem(trs('History'),        () => this._onHistory());

    toolbar.appendChild(this._optMenu.element);

    wrap.appendChild(toolbar);

    // ── header ──
    const hdr = document.createElement('div');
    hdr.className = 'dpri-header';

    const col1 = document.createElement('div');
    col1.className = 'dpri-hcol';
    col1.appendChild(headerRow(trs('Number'),    doc.document_code));
    col1.appendChild(headerRow(trs('Date'),      doc.document_date));
    col1.appendChild(headerRow(trs('Operation'), doc.description));

    const col2 = document.createElement('div');
    col2.className = 'dpri-hcol';
    col2.appendChild(headerRow(trs('Supplier'),  doc.partner_code));
    col2.appendChild(headerRow(trs('Warehouse'), doc.warehouse));
    col2.appendChild(headerRow(trs('Order'),     doc.order_num || ''));

    const col3 = document.createElement('div');
    col3.className = 'dpri-hcol';
    if (doc.bank_code) col3.appendChild(headerRow(trs('Company'), doc.bank_code));
    col3.appendChild(headerRow(trs('Comment'), doc.text || ''));

    hdr.appendChild(col1);
    hdr.appendChild(col2);
    hdr.appendChild(col3);
    wrap.appendChild(hdr);

    // ── grid ──
    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setProperty('hideToolbar', true);
    this.grid.setHeaders([
      { key: 'nn',     label: trs('#'),        width: '36px' },
      { key: 'nm_im',  label: trs('Item'),     width: '280px' },
      { key: 'kd_st',  label: trs('Part #'),   width: '130px' },
      { key: 'kol_op', label: trs('Qty'),      width: '72px',  align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'ed_iz',  label: trs('Unit'),     width: '44px' },
      { key: 'bs_iz',  label: trs('Cost'),     width: '88px',  align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'sm_op',  label: trs('Price'),    width: '88px',  align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'amount', label: trs('Amount'),   width: '100px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'dt_god', label: trs('Expiry'),   width: '90px' },
      { key: 'textp',  label: trs('Note'),     width: '140px' },
    ]);

    const gridWrap = document.createElement('div');
    gridWrap.className = 'dpri-grid-wrap';
    gridWrap.appendChild(this.grid.element);
    wrap.appendChild(gridWrap);

    // ── status ──
    this._status = new ui.Label(trs('Loading…'));
    this._status.element.className = 'dpri-status';
    wrap.appendChild(this._status.element);

    this.dialog.setContent(wrap);
    this.dialog.setFillSpace(true);

    // ── footer buttons: строковые операции ───────────────────────────────
    const footer = this.dialog.getFooter();
    footer.innerHTML = '';

    const newBtn = new ui.Button(trs('New'), () => this._onNew());
    newBtn.setType('primary');
    newBtn.setFKey('Ins');

    const editBtn = new ui.Button(trs('Edit'), () => this._onEdit());
    editBtn.setFKey('Enter');

    const delBtn = new ui.Button(trs('Delete'), () => this._onDelete());
    delBtn.setFKey('Del');

    const clearBtn = new ui.Button(trs('Clear'), () => this._onClear());
    clearBtn.element.title = trs('Delete all lines in this document');

    // Close — в футере, как во всех остальных диалогах (раньше сидела
    // отдельной кнопкой в тулбаре сверху справа — несогласованно с остальным UI).
    const closeBtn = new ui.Button(trs('Close'), () => { this.dialog.hide(); if (this.onRefresh) this.onRefresh(); });
    closeBtn.setFKey('Esc');

    footer.append(newBtn.element, editBtn.element, delBtn.element, clearBtn.element, closeBtn.element);

    // Регистрируем F-клавиши в глобальной системе
    this.dialog.setFKeys({
      'Insert': () => this._onNew(),
      'Delete': () => this._onDelete(),
      'Escape': () => { this.dialog.hide(); if (this.onRefresh) this.onRefresh(); },
    });
  }

  async show() {
    this.dialog.show();
    addHelpButton(this.dialog, 'DokPriDialog');
    await this._loadLines();
  }

  // ── data ──────────────────────────────────────────────────────────────────

  async _loadLines() {
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_doc_lines', { nm_zp: this.doc.nm_zp });
      if (!r.success) throw new Error(r.error);
      this.lines = r.data || [];
      this._renderGrid();
      // Фокус на грид — не на первый input шапки (Dialog автофокус игнорируем)
      setTimeout(() => this.grid.element?.querySelector('table')?.focus(), 50);
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  _renderGrid() {
    const rows = this.lines.map((l, i) => ({
      _line: l,           // keep raw line for operations
      nn:     i + 1,
      nm_im:  l.nm_im || '—',
      kd_st:  l.kd_st || '',
      kol_op: l.kol_op,
      ed_iz:  l.ed_iz || '',
      bs_iz:  l.bs_iz,
      sm_op:  l.sm_op,
      sm_op1: l.sm_op1,
      amount: parseFloat(l.kol_op || 0) * parseFloat(l.sm_op1 || 0),
      dt_god: l.dt_god || '',
      textp:  l.textp || '',
    }));
    this.grid.setRows(rows);

    const totalQty = this.lines.reduce((s, l) => s + parseFloat(l.kol_op || 0), 0);
    const totalAmt = this.lines.reduce((s, l) => s + parseFloat(l.kol_op || 0) * parseFloat(l.sm_op1 || 0), 0);
    this._status.element.textContent =
      trs('Lines: {lines}   Total qty: {qty}   Total amount: {amt}')
        .replace('{lines}', this.lines.length).replace('{qty}', fmtNum(totalQty, 4)).replace('{amt}', fmtNum(totalAmt, 2));
  }

  _currentLine() {
    const idx = this.grid.currentRow;
    return idx >= 0 ? this.lines[idx] : null;
  }

  // ── button handlers ───────────────────────────────────────────────────────

  _onNew() {
    const dlg = new LineEditDialog({}, async (vals) => {
      try {
        const r = await apiPost('add_opr_line', {
          nm_zpd: this.doc.nm_zp,
          kd_dk:  this.doc.document_code,
          kd_op:  this.doc.kd_op,
          dt_dk:  this.doc.document_date,
          nm_sk:  this.doc.nm_sk || 0,
          ...vals,
        });
        if (!r.success) throw new Error(r.error);
        await this._loadLines();
        // move focus to new row
        this.grid.currentRow = this.lines.length - 1;
      } catch (e) {
        ui.Dialog.alert(trs('Error'), e.message);
      }
    });
    dlg.show();
  }

  _onDelete() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('Delete'), trs('Select a line first')); return; }

    ui.Dialog.confirm(
      trs('Delete line: {name}?').replace('{name}', line.nm_im || '#' + line.nm_zp),
      async () => {
        try {
          const r = await apiPost('delete_opr_line', { nm_zp: line.nm_zp });
          if (!r.success) throw new Error(r.error);
          await this._loadLines();
        } catch (e) {
          ui.Dialog.alert(trs('Error'), e.message);
        }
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
        } catch (e) {
          ui.Dialog.alert(trs('Error'), e.message);
        }
      }
    );
  }

  _onEdit() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('Edit'), trs('Select a line first')); return; }
    const dlg = new LineEditDialog(line, async (vals) => {
      try {
        const r = await apiPost('update_opr_line', { nm_zp: line.nm_zp, ...vals });
        if (!r.success) throw new Error(r.error);
        await this._loadLines();
      } catch (e) {
        ui.Dialog.alert(trs('Error'), e.message);
      }
    });
    dlg.show();
  }

  _onReports() {
    const dlg = new ReportPriDialog(this.doc);
    dlg.show();
  }

  _onSums() {
    new SumsDialog(this.doc, () => this._loadLines()).show();
  }

  _onPersonal() {
    new PersonalDialog(this.doc, () => this._loadLines()).show();
  }

  _onHistory() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('History'), trs('Select a line first')); return; }
    new HistoryDialog(line).show();
  }

  _onLocation() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('Location'), trs('Select a line first')); return; }
    new LocationDialog(this.doc, line, () => this._loadLines()).show();
  }

  _onCalculate() {
    new CalculateDialog(this.doc, () => this._loadLines()).show();
  }

  _onReservation() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('Reservation'), trs('Select a line first')); return; }
    new ReservationDialog(this.doc, line, () => this._loadLines()).show();
  }

  _onSerialNumber() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('Ser.Number'), trs('Select a line first')); return; }
    if (!line.nm_zp) { ui.Dialog.alert(trs('Ser.Number'), trs('Save the line first (F2)')); return; }

    const dlg = new SerialNumberDialog({
      nm_zp:  line.nm_zp,   // nm_zpo в SPRSER/MS_SER
      nm_zpr: this.doc.nm_zp,
      kd_im:  line.kd_im,
      nm_im:  line.nm_im,
      kol_op: line.kol_op,
    });
    dlg.show();
  }
}
