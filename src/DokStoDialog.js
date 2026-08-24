/**
 * DokStoDialog — форма документа "Workshop / STO" (kd_op = '7').
 *
 * Смысл операции: производство забирает компоненты со склада и кладёт
 * готовое изделие обратно. Также используется для корректировки склада
 * (добавить или убрать позицию вручную без прихода/расхода).
 *
 * В одном документе могут быть строки двух типов:
 *   pr_op = '-'  CONSUME  компонент списывается со склада (выбор из ms_skl)
 *   pr_op = '+'  PRODUCE  готовое изделие приходует на склад (ручной ввод)
 *
 * Статус-бар показывает итоги отдельно по "+" и "-" строкам —
 * так видно баланс: сколько списано компонентов vs сколько произведено.
 *
 * Цветовое кодирование строк (аналог Delphi DrawColumnCell):
 *   pr_op = '-'  фон var(--bg-warning-subtle) (бледно-жёлтый) — расходные строки
 *   pr_op = '+'  фон белый — приходные строки
 *
 * WarehouseStockDialog — выбор компонента из остатков склада (ms_skl).
 *
 * Кнопки / клавиши:
 *   Add Product (Ins) — произвести изделие по BOM (spriz/ms_izd): строка "+"
 *                        и все компоненты "-" добавляются разом (expand_bom)
 *   Consume (F2)      — снять компонент со склада (-), выбор из остатков
 *   Delete (Del)      — удалить строку (только незакрытые: st_dk='1')
 *   Edit (F4)         — изменить кол-во / цену строки
 *   Save (F9)         — сохранить (шапка уже сохранена в ms_dok)
 *   Close (Esc)
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum, hrow, makeDocToolbar } from './docUtils.js';
import { processWorkshop } from './processing.js';
import { ReportPriDialog } from './ReportPriDialog.js';
import { SerialPickDialog } from './SerialPickDialog.js';
import { SumsDialog } from './SumsDialog.js';
import { trs } from './i18n.js';


// ── ProjectStockDialog — выбор открытой строки проекта (Projects/F4) ──────
// «Мы производим» (ms_prj/ms_prjp) — справочная подсистема, не документ.
// Показывает изделия с планом ещё не выполненным (kl_zk - kl_sk > 0).

class ProjectStockDialog {
  constructor(onSelect) {
    this.onSelect = onSelect;
    this.rows = [];
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[523] Open Project Positions'));
    this.dialog.setWidth('820px');
    this.dialog.setHeight('520px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';

    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setProperty('hideToolbar', true);
    this.grid.setHeaders([
      { key: 'nm_prj',    label: trs('Project #'), width: '80px' },
      { key: 'nm_im',     label: trs('Product'),   width: '240px' },
      { key: 'kd_st',     label: trs('Code'),      width: '90px' },
      { key: 'kl_zk',     label: trs('Target'),    width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'kl_sk',     label: trs('Made'),      width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'remaining', label: trs('Remaining'), width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
    ]);
    this.grid.on('rowDoubleClick', () => this._select());

    const gw = document.createElement('div');
    gw.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
    gw.appendChild(this.grid.element);
    wrap.appendChild(gw);

    this._status = new ui.Label(trs(''));
    wrap.appendChild(this._status.element);

    this.dialog.setContent(wrap);
    this.dialog.setFillSpace(true);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const selBtn = new ui.Button(trs('Select'), () => this._select());
    selBtn.setType('primary');
    const cancelBtn = new ui.Button(trs('Cancel'), () => this.dialog.hide());
    footer.append(selBtn.element, cancelBtn.element);
  }

  async show() {
    this.dialog.show();
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_open_project_lines', {});
      if (!r.success) throw new Error(r.error);
      this.rows = r.data || [];
      this.grid.setRows(this.rows);
      this._status.element.textContent = trs('{count} open position(s)').replace('{count}', this.rows.length);
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  _select() {
    const idx = this.grid.currentRow;
    const row = idx >= 0 ? this.rows[idx] : null;
    if (!row) { ui.Dialog.alert(trs('Select'), trs('Select a project position first')); return; }
    this.dialog.hide();
    this.onSelect(row);
  }
}

// ── LineQtyDialog — ввод кол-ва и цены для любой строки ─────────────────

class LineQtyDialog {
  constructor(opts, onConfirm) {
    // opts: { title, nm_im, kd_st, kol_op, sm_op, ed_iz, inStock, readonly_name,
    //         projectContext: { nm_prj, kl_zk (план), kl_sk (сделано) } }
    this.onConfirm = onConfirm;
    this._opts = opts;
    this._build(opts);
  }

  _build(opts) {
    this.dialog = new ui.Dialog(trs('[506] ') + (opts.title || trs('Enter Values')));
    this.dialog.setWidth('400px');

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:12px';

    const nameEl = document.createElement('div');
    nameEl.style.cssText = 'font-weight:600;font-size:13px;color:var(--text-primary);padding:4px 0 6px;border-bottom:1px solid var(--border-color);margin-bottom:2px';
    nameEl.textContent = opts.nm_im || '';
    body.appendChild(nameEl);

    if (opts.projectContext) {
      const pc = opts.projectContext;
      const remaining = (parseFloat(pc.kl_zk) || 0) - (parseFloat(pc.kl_sk) || 0);
      const oc = document.createElement('div');
      oc.style.cssText = 'font-size:12px;color:var(--text-secondary);background:var(--bg-info-subtle);border:1px solid var(--border-info-subtle);border-radius:4px;padding:6px 8px';
      oc.innerHTML =
        `Project #${pc.nm_prj}: ` +
        `Target <b>${fmtNum(pc.kl_zk, 4)}</b> · ` +
        `Made so far <b>${fmtNum(pc.kl_sk, 4)}</b> · ` +
        `Remaining <b>${fmtNum(remaining, 4)}</b>`;
      body.appendChild(oc);
    }

    const mkRow = (label, key, val, type = 'text', readOnly = false) => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = new ui.Label(label);
      lbl.element.style.cssText = 'width:100px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
      const inp = new ui.Input();
      const inpEl = inp.element;
      if (type === 'number') { inpEl.type = 'number'; inpEl.step = 'any'; }
      if (type === 'date')   { inpEl.type = 'date'; }
    if (readOnly) { inpEl.readOnly = true; inpEl.style.cssText = 'background:var(--bg-panel);color:var(--text-muted)'; }
      inp.setValue(val != null ? String(val) : '');
      this[`_${key}`] = inp;
      row.appendChild(lbl.element); row.appendChild(inp.element);
      return row;
    };

    if (opts.inStock != null)
      body.appendChild(mkRow(trs('In stock'), '_stock', fmtNum(opts.inStock, 4), 'text', true));

    // presetQty — количество уже определено выбранными серийными номерами
    // (см. _pickSerialsThenQty) — нередактируемое, менять надо через
    // повторный выбор серийников, не вручную вбитой цифрой.
    body.appendChild(mkRow(trs('Qty'), 'kol_op',
      opts.presetQty != null ? opts.presetQty : (opts.kol_op || ''),
      'number', opts.presetQty != null));
    if (opts.presetQty != null) {
      const hint = document.createElement('div');
      hint.style.cssText = 'font-size:11px;color:var(--text-muted);margin-top:-4px';
      hint.textContent = trs('Set by selected serial numbers.');
      body.appendChild(hint);
    }
    body.appendChild(mkRow(trs('Price'), 'sm_op',  opts.sm_op  || '', 'number'));
    body.appendChild(mkRow(trs('Unit'),  'ed_iz',  opts.ed_iz  || ''));
    // Дата годности — только для производимого изделия (не для расхода
    // компонентов). Задаётся здесь один раз, дальше по документам не меняется.
    if (opts.showExpiry) body.appendChild(mkRow(trs('Expiry date'), 'dt_god', '', 'date'));

    this.dialog.setContent(body);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const ok = new ui.Button(trs('OK'), () => this._confirm());
    ok.setType('primary');
    const cancel = new ui.Button(trs('Cancel'), () => this.dialog.hide());
    cancel.element;
    footer.appendChild(ok.element);
    footer.appendChild(cancel.element);
  }

  _confirm() {
    const kol = parseFloat(this._kol_op.getValue()) || 0;
    if (kol <= 0) { alert('Enter quantity > 0'); this._kol_op.element.focus(); return; }
    if (this._opts.projectContext) {
      const pc = this._opts.projectContext;
      const remaining = (parseFloat(pc.kl_zk) || 0) - (parseFloat(pc.kl_sk) || 0);
      if (kol > remaining + 0.0001) {
        ui.Dialog.alert(trs('Error'), trs('Quantity exceeds project remaining ({remaining})').replace('{remaining}', fmtNum(remaining, 4)));
        return;
      }
    }
    const smo = parseFloat(this._sm_op.getValue()) || 0;
    // sm_op1 — цена за единицу (конвенция полей, как в DokRasDialog: sm_op1 =
    // складская себестоимость), НЕ кол-во×цена. process_workshop_doc сверяет
    // sm_op1 расходной строки с ms_skl.sm_tk (тоже цена за единицу) — раньше
    // тут стояло kol*smo, из-за чего сверка ломалась при кол-ве > 1.
    this.onConfirm({
      kol_op: kol, sm_op: smo, sm_op1: smo, ed_iz: this._ed_iz.getValue(),
      dt_god: this._dt_god ? (this._dt_god.getValue() || '') : '',
    });
    this.dialog.hide();
  }

  show() {
    this.dialog.show();
    setTimeout(() => this._kol_op.element.focus(), 100);
  }
}

// ── WarehouseStockDialog (reuse pattern from DokRas) ─────────────────────

class WarehouseStockDialog {
  constructor(nmSk, dtDk, onSelect) {
    this.nmSk = nmSk; this.dtDk = dtDk; this.onSelect = onSelect; this.rows = []; this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[507] Select from Warehouse Stock'));
    const w = Math.min(Math.floor(window.innerWidth * 0.72), 880);
    const h = Math.min(Math.floor(window.innerHeight * 0.7), 580);
    this.dialog.setWidth(w + 'px');
    this.dialog.setHeight(h + 'px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';

    const bar = document.createElement('div');
    bar.style.cssText = 'display:flex;gap:8px;padding:8px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0';
    this._search = new ui.Input();
    this._search.element.placeholder = trs('Search…');
    this._search.element.addEventListener('input', () => this._filter());
    bar.appendChild(this._search.element);
    wrap.appendChild(bar);

    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setHeaders([
      { key: 'nm_im', label: trs('Item'),     width: '300px' },
      { key: 'kd_st', label: trs('Part #'),   width: '130px' },
      { key: 'qty',   label: trs('In stock'), width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'price', label: trs('Price'),    width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'ed_iz', label: trs('Unit'),     width: '44px' },
    ]);
    // Красный шрифт = серийные номера (pr_aa>0) — обязателен выбор S/N при Consume.
    this.grid.setRowStyle((row) => parseInt(row.pr_aa || 0) > 0 ? { color: 'var(--error-color)' } : null);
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
    cancelBtn.element;
    footer.appendChild(selBtn.element);
    footer.appendChild(cancelBtn.element);
  }

  _filter() {
    const q = this._search.getValue().toLowerCase();
    this._filtered = q
      ? this.rows.filter(r => (r.nm_im || '').toLowerCase().includes(q) || (r.kd_st || '').toLowerCase().includes(q))
      : this.rows;
    this.grid.setRows(this._filtered);
    this._status.element.textContent = `${this._filtered.length} / ${this.rows.length}`;
  }

  async show() {
    this.dialog.show();
    try {
      const r = await apiPost('get_warehouse_stock', { nm_sk: this.nmSk, dt_dk: this.dtDk || '' });
      if (!r.success) throw new Error(r.error);
      this.rows = r.data || [];
      this._filtered = this.rows;
      this.grid.setRows(this.rows);
      this._status.element.textContent = trs('{count} items').replace('{count}', this.rows.length);
      setTimeout(() => this._search.element.focus(), 100);
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  _select() {
    const idx = this.grid.currentRow;
    const row = idx >= 0 ? (this._filtered || this.rows)[idx] : null;
    if (!row) { ui.Dialog.alert(trs('Select'), trs('Select an item first')); return; }
    this.dialog.hide();
    this.onSelect(row);
  }
}

// ── DokStoDialog ──────────────────────────────────────────────────────────

export class DokStoDialog {
  constructor(doc, onRefresh) {
    this.doc       = doc;
    this.onRefresh = onRefresh;
    this.lines     = [];
    this._build();
  }

  _build() {
    const doc = this.doc;
    this.dialog = new ui.Dialog(`[103] ${trs('Workshop / STO')}  №${doc.document_code}  ${doc.document_date}`);
    const w = Math.min(Math.floor(window.innerWidth  * 0.88), 1200);
    const h = Math.min(Math.floor(window.innerHeight * 0.85), 740);
    this.dialog.setWidth(w + 'px');
    this.dialog.setHeight(h + 'px');

    const wrap = document.createElement('div');
    wrap.className = 'dpri-wrap';

    // ── top toolbar (документные действия) ───────────────────────────────
    // PROCESSING: запустить обработку документа (пересчёт, проводка)
    // REPORTS: печать / экспорт всего документа
    // CHARGES: доп. затраты документа (ms_sum, pr_sum=0) — стоимость работы,
    //          учитывается в себестоимости изделия (см. calculate_workshop_cost).
    // History/Ser.Number/Location убраны: серийники теперь обязательны при
    // Consume (SerialPickDialog), а не через отдельный пункт меню.
    wrap.appendChild(makeDocToolbar([
      { label: trs('Processing'),  onClick: () => processWorkshop(this.doc, () => { this.onRefresh?.(); this.dialog.hide(); }), title: 'Process document (OBRSTRD)' },
      { label: trs('Reports'),     onClick: () => new ReportPriDialog(this.doc).show(), title: 'Print / export' },
      { label: trs('Charges'),     onClick: () => this._onCharges(), title: 'Enter costs (labor/services) — included in product cost' },
    ]));

    // ── header ──
    const hdr = document.createElement('div');
    hdr.className = 'dpri-header';

    const col1 = document.createElement('div'); col1.className = 'dpri-hcol';
    col1.appendChild(hrow(trs('Number'),    doc.document_code));
    col1.appendChild(hrow(trs('Date'),      doc.document_date));
    col1.appendChild(hrow(trs('Operation'), doc.description));

    const col2 = document.createElement('div'); col2.className = 'dpri-hcol';
    col2.appendChild(hrow(trs('Warehouse'), doc.warehouse));
    if (doc.order_num) col2.appendChild(hrow(trs('Order'), doc.order_num));

    const col3 = document.createElement('div'); col3.className = 'dpri-hcol';
    if (doc.text) col3.appendChild(hrow(trs('Comment'), doc.text));

    hdr.appendChild(col1); hdr.appendChild(col2); hdr.appendChild(col3);
    wrap.appendChild(hdr);

    // ── grid (только списанные компоненты, pr_op='-') ──
    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setProperty('hideToolbar', true);
    this.grid.setHeaders([
      { key: 'nm_im',  label: trs('Item'),    width: '280px' },
      { key: 'kd_st',  label: trs('Part #'),  width: '130px' },
      { key: 'kol_op', label: trs('Qty'),     width: '72px',  align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'sm_op1', label: trs('Price'),   width: '85px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'amount', label: trs('Amount'),  width: '100px', align: 'right', formatter: v => fmtNum(v, 2) },
    ]);
    // Компонент без найденной партии на складе (см. mkRow.noBatch) — цена
    // условно 0 и себестоимость изделия занижена; выделяем красным, как
    // нехватку в других таблицах (см. ProjectsDialog._compGrid).
    this.grid.setRowStyle(row => row.noBatch ? { color: 'var(--error-color)' } : null);

    const gw = document.createElement('div');
    gw.className = 'dpri-grid-wrap';
    gw.appendChild(this.grid.element);

    const left = document.createElement('div');
    left.style.cssText = 'display:flex;flex-direction:column;flex:1;min-width:0';
    left.appendChild(gw);

    // ── status ──
    this._status = new ui.Label(trs('Loading…'));
    this._status.element.className = 'dpri-status';
    left.appendChild(this._status.element);

    const splitRow = document.createElement('div');
    splitRow.style.cssText = 'display:flex;flex:1;min-height:0;gap:8px';
    splitRow.appendChild(left);
    splitRow.appendChild(this._buildProductsPanel());
    wrap.appendChild(splitRow);

    this.dialog.setContent(wrap);
    this.dialog.setFillSpace(true);

    // ── footer (компоненты) ──
    const footer = this.dialog.getFooter();
    footer.innerHTML = '';

    const consumeBtn = new ui.Button(trs('− Consume'), () => this._onConsume());
    consumeBtn.element.style.background = 'var(--bg-warning-subtle)';
    consumeBtn.element.style.borderColor = 'var(--border-warning-subtle)';
    consumeBtn.element.style.color = 'var(--text-primary)';
    consumeBtn.setFKey('F2');
    consumeBtn.setType('primary');

    const delBtn = new ui.Button(trs('Delete'), () => this._onDelete());
    delBtn.setFKey('Del');

    const editBtn = new ui.Button(trs('Edit'), () => this._onEdit());
    editBtn.setFKey('F4');

    const clearBtn = new ui.Button(trs('Clear'), () => this._onClear());
    clearBtn.element.title = trs('Delete all lines in this document');

    const closeBtn = new ui.Button(trs('Close'), () => {
      this.dialog.hide();
      if (this.onRefresh) this.onRefresh();
    });
    closeBtn.setFKey('Esc');

    footer.appendChild(consumeBtn.element);
    footer.appendChild(delBtn.element);
    footer.appendChild(editBtn.element);
    footer.appendChild(clearBtn.element);
    footer.appendChild(closeBtn.element);
  }

  // ── Products panel (постоянная, справа) ───────────────────────────────────
  // Изделия (pr_op='+') — отдельная таблица, как панель Products в расходном
  // документе, но не скрывается: всегда видна. Своя цена (Price) — то, что
  // проставляется вручную или через Calculate (компоненты + Charges).
  _buildProductsPanel() {
    const panel = document.createElement('div');
    panel.style.cssText = 'display:flex;flex-direction:column;width:480px;flex-shrink:0;border-left:1px solid var(--border-color);padding-left:8px';

    const title = document.createElement('div');
    title.style.cssText = 'font-weight:600;font-size:13px;padding:4px 0;color:var(--text-primary)';
    title.textContent = trs('Products');
    panel.appendChild(title);

    this._productsGrid = new ui.Grid();
    this._productsGrid.setProperty('multiSelect', false);
    this._productsGrid.setProperty('highlightRow', true);
    this._productsGrid.setProperty('keyboard', true);
    this._productsGrid.setProperty('hideToolbar', true);
    this._productsGrid.setHeaders([
      { key: 'nm_im',  label: trs('Item'),   width: '230px' },
      { key: 'kd_st',  label: trs('Part #'), width: '100px' },
      { key: 'kol_op', label: trs('Qty'),    width: '70px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'sm_op',  label: trs('Price'),  width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
    ]);
    const pgw = document.createElement('div');
    pgw.style.cssText = 'flex:1;min-height:0;display:flex;flex-direction:column';
    pgw.appendChild(this._productsGrid.element);
    panel.appendChild(pgw);

    this._productsStatus = new ui.Label(trs(''));
    this._productsStatus.element.className = 'dpri-status';
    panel.appendChild(this._productsStatus.element);

    const btnRow = document.createElement('div');
    btnRow.style.cssText = 'display:flex;flex-direction:row;flex-wrap:wrap;gap:6px;padding-top:6px';
    // Add Product = произвести по BOM (изделие + компоненты разом, см.
    // _onAddProduct) — Project отдельно (привязка к плану проекта, без BOM).
    const addBtn = new ui.Button(trs('Add Product'), () => this._onAddProduct());
    addBtn.setType('primary');
    const projectBtn = new ui.Button(trs('Project'), () => this._onProject());
    const delBtn = new ui.Button(trs('Delete'), () => this._onDeleteProduct());
    // Себестоимость изделия = компоненты + Charges (ms_sum, Services),
    // распределяется по всем "+"-строкам пропорционально количеству.
    const calcBtn = new ui.Button(trs('Calculate'), () => this._onCalculate());
    calcBtn.element.title = trs('Calculate product cost from consumed components + Charges');
    [addBtn, projectBtn, delBtn, calcBtn].forEach(b => {
      b.element.style.boxShadow = '0 1px 3px rgba(0,0,0,.25)';
      btnRow.appendChild(b.element);
    });
    panel.appendChild(btnRow);

    return panel;
  }

  async show() {
    this.dialog.show();
    await this._loadLines();
  }

  // ── data ─────────────────────────────────────────────────────────────────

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
    this._consumedLines = this.lines.filter(l => l.pr_op === '-');
    this._productLines  = this.lines.filter(l => l.pr_op === '+');

    // Один и тот же компонент/партия может уходить сразу на несколько
    // изделий в документе (общие компоненты в разных BOM) — в базе это
    // остаётся отдельными строками ms_opr (kd_iz привязывает каждую к
    // своему изделию, нужно для каскадного удаления/отката), но в таблице
    // показываем одной суммированной строкой, а не дублями.
    this._consumedGroups = this._groupByComponent(this._consumedLines);

    const mkRow = (g) => ({
      _lines: g._lines,
      nm_im:  g.nm_im || '—',
      kd_st:  g.kd_st || '',
      kol_op: g.kol_op,
      ed_iz:  g.ed_iz || '',
      sm_op:  g.sm_op1,
      sm_op1: g.sm_op1,
      amount: g.kol_op * g.sm_op1,
      textp:  g.textp || '',
      // Партия не найдена на складе документа (nm_zps=0, см. expand_bom) —
      // цена условно 0, компонент фактически не в наличии. Подсвечиваем.
      noBatch: !(parseInt(g._lines[0].nm_zps || 0) > 0),
    });

    const mkProductRow = (l) => ({
      _lines: [l],
      nm_im:  l.nm_im || '—',
      kd_st:  l.kd_st || '',
      kol_op: l.kol_op,
      ed_iz:  l.ed_iz || '',
      sm_op:  l.sm_op,
      sm_op1: l.sm_op1,
      amount: parseFloat(l.kol_op || 0) * parseFloat(l.sm_op1 || 0),
      textp:  l.textp || '',
    });

    this.grid.setRows(this._consumedGroups.map(mkRow));
    this._productsGrid.setRows(this._productLines.map(mkProductRow));

    const totalCons = this._consumedLines.reduce((s, l) => s + parseFloat(l.kol_op || 0) * parseFloat(l.sm_op1 || 0), 0);
    const totalProd = this._productLines.reduce((s, l) => s + parseFloat(l.kol_op || 0) * parseFloat(l.sm_op1 || 0), 0);

    this._status.element.textContent = trs('Consumed (−): {count} lines  ·  {amount}').replace('{count}', this._consumedGroups.length).replace('{amount}', fmtNum(totalCons, 2));
    this._productsStatus.element.textContent = trs('{count} line(s)  ·  {amount}').replace('{count}', this._productLines.length).replace('{amount}', fmtNum(totalProd, 2));
  }

  // Группирует строки расхода по одной и той же партии (kd_im+kd_st+nm_zps) —
  // несколько изделий, потребляющих одну и ту же партию, должны показываться
  // одной строкой с суммарным количеством, а не дублями.
  //
  // ВАЖНО: здесь группировка ПО ПАРТИИ (включая nm_zps) — это таблица
  // документа, где важно видеть, с какой конкретно партии списано (для
  // складского учёта). В reports/workshop_cost_matrix.php группировка
  // НАМЕРЕННО другая — по товару (kd_im+kd_st) БЕЗ nm_zps, потому что там
  // цель — найти общие ингредиенты между изделиями, а один и тот же товар
  // может быть списан из разных партий склада (см. комментарий в том файле).
  // Не путать и не пытаться унифицировать — это разные задачи.
  _groupByComponent(lines) {
    const map = new Map();
    for (const l of lines) {
      const key = `${l.kd_im}|${l.kd_st || ''}|${l.nm_zps || 0}`;
      let g = map.get(key);
      if (!g) {
        g = { nm_im: l.nm_im, kd_st: l.kd_st, ed_iz: l.ed_iz, sm_op1: parseFloat(l.sm_op1 || 0), kol_op: 0, textp: l.textp, _lines: [] };
        map.set(key, g);
      }
      g.kol_op += parseFloat(l.kol_op || 0);
      g._lines.push(l);
    }
    return [...map.values()];
  }

  _currentLine() {
    const idx = this.grid.currentRow;
    return idx >= 0 ? this._consumedGroups[idx] : null;
  }

  _currentProductLine() {
    const idx = this._productsGrid.currentRow;
    return idx >= 0 ? this._productLines[idx] : null;
  }

  _onDeleteProduct() {
    const line = this._currentProductLine();
    if (!line) { ui.Dialog.alert(trs('Delete'), trs('Select a product first')); return; }
    ui.Dialog.confirm(
      trs('Delete product "{name}"? Its components will be deleted too.').replace('{name}', line.nm_im || '#' + line.nm_zp),
      async () => {
        try {
          // delete_product_line — не просто delete_opr_line: каскадно удаляет
          // и все компоненты, привязанные через kd_iz (см. expand_bom).
          const r = await apiPost('delete_product_line', { nm_zp: line.nm_zp });
          if (!r.success) throw new Error(r.error);
          await this._loadLines();
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
      }
    );
  }

  // ── buttons ───────────────────────────────────────────────────────────────

  // Add finished product to warehouse: pr_op = '+'
  // Add Product = произвести изделие по BOM (spriz/ms_izd): выбрать изделие →
  // ввести количество → строка "+" изделия и все "-" строки компонентов
  // добавляются разом (expand_bom). Раньше был отдельный голый "Add Product"
  // без компонентов — убрали, чтобы не путать с этим (одна кнопка вместо двух).
  async _onAddProduct() {
    try {
      const r = await apiPost('get_assemblies', {});
      if (!r.success || !r.data.length) {
        ui.Dialog.alert(trs('Add Product'), trs('No assemblies defined'));
        return;
      }

      const dlg = new ui.Dialog(trs('[562] Select Assembly'));
      dlg.setWidth('500px');
      dlg.setHeight('350px');
      const grid = new ui.Grid();
      grid.setProperty('hideToolbar', true);
      grid.setProperty('highlightRow', true);
      grid.setHeaders([
        { key: 'im_iz', label: trs('Product'), width: '250px' },
        { key: 'km_iz', label: trs('Code'),    width: '100px' },
        { key: 'sb_izs', label: trs('Cost'),   width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
      ]);
      grid.setRows(r.data);

      const pick = async () => {
        const idx = grid.currentRow;
        if (idx < 0) return;
        dlg.hide();
        const asm = r.data[idx];

        const qtyDlg = new LineQtyDialog(
          { title: 'Quantity to produce', nm_im: asm.im_iz, kd_st: '', ed_iz: '', showExpiry: true },
          async (vals) => {
            try {
              const res = await apiPost('expand_bom', {
                nm_zpd:  this.doc.nm_zp,
                kd_dk:   this.doc.document_code,
                kd_op:   this.doc.kd_op,
                dt_dk:   this.doc.document_date,
                nm_sk:   this.doc.nm_sk || 0,
                nm_zpi:  asm.nm_zp,
                kol_prod: vals.kol_op || 1,
                sm_op:   vals.sm_op || 0,
                dt_god:  vals.dt_god || '',
              });
              if (!res.success) throw new Error(res.error);
              await this._loadLines();
              if (res.warning) ui.Dialog.alert(trs('Add Product'), res.warning);
            } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
          }
        );
        qtyDlg.show();
      };

      grid.on('rowDoubleClick', pick);
      const wrap = document.createElement('div');
      wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';
      wrap.appendChild(grid.element);
      grid.element.style.flex = '1';
      dlg.setContent(wrap);

      const footer = dlg.getFooter();
      footer.innerHTML = '';
      footer.appendChild(new ui.Button(trs('OK'), pick).element);
      footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
      dlg.show();
    } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
  }

  // Produce finished item in fulfillment of a Project position (Projects/F4)
  _onProject() {
    const picker = new ProjectStockDialog((projectLine) => {
      const qty = new LineQtyDialog(
        {
          title: `Produce for Project #${projectLine.nm_prj}  ( + )`,
          nm_im: projectLine.nm_im,
          kd_st: projectLine.kd_st,
          projectContext: { nm_prj: projectLine.nm_prj, kl_zk: projectLine.kl_zk, kl_sk: projectLine.kl_sk },
          showExpiry: true,
        },
        async (vals) => {
          try {
            const r = await apiPost('add_opr_line', {
              nm_zpd: this.doc.nm_zp,
              kd_dk:  this.doc.document_code,
              kd_op:  this.doc.kd_op,
              dt_dk:  this.doc.document_date,
              nm_sk:  this.doc.nm_sk || 0,
              kd_im:  projectLine.kd_im,
              kd_st:  projectLine.kd_st || '',
              pr_op:  '+',
              nm_st:  projectLine.nm_zp,
              ...vals,
            });
            if (!r.success) throw new Error(r.error);
            await this._loadLines();
          } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
        }
      );
      qty.show();
    });
    picker.show();
  }

  // Consume component from warehouse stock: pr_op = '-'
  _onConsume() {
    const nmSk = this.doc.nm_sk || 0;
    const dtDk = this.doc.document_date || '';
    const stock = new WarehouseStockDialog(nmSk, dtDk, (item) => {
      this._pickSerialsThenQty(item, nmSk, async (vals, serials) => {
        try {
          const r = await apiPost('add_opr_line', {
            nm_zpd: this.doc.nm_zp,
            kd_dk:  this.doc.document_code,
            kd_op:  this.doc.kd_op,
            dt_dk:  this.doc.document_date,
            nm_sk:  nmSk,
            kd_im:  item.kd_im,
            kd_st:  item.kd_st || '',
            pr_op:  '-',          // component leaves warehouse
            nm_zps: item.nm_zp,   // конкретная партия — без неё Processing падает
            ...vals,
          });
          if (!r.success) throw new Error(r.error);
          if (serials && serials.length) {
            const cr = await apiPost('consume_serial_numbers', {
              nm_zpo: r.nm_zp,
              nm_zpr: this.doc.nm_zp,
              kd_im:  item.kd_im,
              nm_sk:  nmSk,
              serials: serials.map(s => s.nm_ser),
            });
            if (!cr.success) throw new Error(cr.error);
          }
          await this._loadLines();
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
      });
    });
    stock.show();
  }

  // Компонент с pr_aa>0 (серийные номера) — ОБЯЗАТЕЛЬНО выбрать конкретные
  // S/N из остатка (сборка без серийников не даёт гарантии покупателю).
  // Нет доступных серийников → консьюм этой позиции вообще невозможен,
  // без обхода вручную введённым количеством.
  _pickSerialsThenQty(item, nmSk, onConfirm) {
    if (parseInt(item.pr_aa || 0) <= 0) {
      const qty = new LineQtyDialog(
        { title: 'Consume from Stock  ( − )', nm_im: item.nm_im, kd_st: item.kd_st,
          inStock: item.qty, kol_op: '', sm_op: item.price, ed_iz: item.ed_iz },
        (vals) => onConfirm(vals, null)
      );
      qty.show();
      return;
    }
    apiPost('get_available_serials', { kd_im: item.kd_im, nm_sk: nmSk }).then(r => {
      if (!r.success) { ui.Dialog.alert(trs('Error'), r.error); return; }
      const available = r.data || [];
      if (!available.length) {
        ui.Dialog.alert(trs('Serial Numbers'), trs('No available serial numbers in stock for this item — cannot consume without selecting serials.'));
        return;
      }
      const pick = new SerialPickDialog(item.nm_im, available, (selected) => {
        const qty = new LineQtyDialog(
          { title: 'Consume from Stock  ( − )', nm_im: item.nm_im, kd_st: item.kd_st,
            inStock: item.qty, sm_op: item.price, ed_iz: item.ed_iz, presetQty: selected.length },
          (vals) => onConfirm(vals, selected)
        );
        qty.show();
      });
      pick.show();
    });
  }

  // Строка в основной таблице может быть суммой нескольких ms_opr-строк
  // (общий компонент нескольких изделий, см. _groupByComponent) — удаляем
  // все сразу, предупреждая, если их больше одной.
  _onDelete() {
    const group = this._currentLine();
    if (!group) { ui.Dialog.alert(trs('Delete'), trs('Select a line first')); return; }

    const count = group._lines.length;
    const msg = count > 1
      ? trs('Delete Consumed line: {name}? This component is shared by {count} products — all {count} underlying entries will be removed.').replace('{name}', group.nm_im || '—').replace(/\{count\}/g, count)
      : trs('Delete Consumed line: {name}?').replace('{name}', group.nm_im || '#' + group._lines[0].nm_zp);

    ui.Dialog.confirm(msg, async () => {
      try {
        for (const l of group._lines) {
          const r = await apiPost('delete_opr_line', { nm_zp: l.nm_zp });
          if (!r.success) throw new Error(r.error);
        }
        await this._loadLines();
      } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    });
  }

  _onCharges() {
    new SumsDialog(this.doc, () => this._loadLines()).show();
  }

  async _onCalculate() {
    try {
      const r = await apiPost('calculate_workshop_cost', { nm_zpd: this.doc.nm_zp });
      if (!r.success) throw new Error(r.error);
      ui.Dialog.alert(
        trs('Calculate'),
        `${trs('Component cost')}: ${fmtNum(r.component_cost, 2)}\n` +
        `${trs('Charges')}: ${fmtNum(r.charges, 2)}\n` +
        `${trs('Produced qty')}: ${fmtNum(r.produced_qty, 4)}\n` +
        `${trs('Unit cost')}: ${fmtNum(r.unit_cost, 2)}\n\n` +
        trs('Applied to {count} produced line(s).').replace('{count}', r.lines_updated)
      );
      await this._loadLines();
    } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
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

  _onEdit() {
    const group = this._currentLine();
    if (!group) { ui.Dialog.alert(trs('Edit'), trs('Select a line first')); return; }
    if (group._lines.length > 1) {
      ui.Dialog.alert(trs('Edit'), trs('This component is shared by multiple products — edit not supported for merged lines. Delete and re-add via Products panel instead.'));
      return;
    }
    const line = group._lines[0];

    const qty = new LineQtyDialog(
      { title: 'Edit Line', nm_im: line.nm_im, kd_st: line.kd_st,
        kol_op: line.kol_op, sm_op: line.sm_op, ed_iz: line.ed_iz },
      async (vals) => {
        try {
          const r = await apiPost('update_opr_line', { nm_zp: line.nm_zp, ...vals });
          if (!r.success) throw new Error(r.error);
          await this._loadLines();
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
      }
    );
    qty.show();
  }
}
