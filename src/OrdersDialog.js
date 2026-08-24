/**
 * OrdersDialog — Orders (F3): «нам заказали».
 *
 * Справочная подсистема, НЕ документ прямого действия — сама по себе не
 * двигает склад/деньги. ms_zak = шапка заказа (клиент, период дат),
 * ms_opz = строки (товар, запрошено kl_zk, отгружено kl_sk).
 *
 * Отгрузка в счёт заказа происходит из документа расхода/продажи
 * (DokRasDialog → кнопка "Order") — там выбирается открытая строка заказа,
 * затем партия на складе; при обработке документа остаток по заказу
 * уменьшается автоматически, а при полном закрытии позиции/заказа
 * появляется событие в панели событий (eventMonitor.js).
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum } from './docUtils.js';
import { openReport } from './api.js';
import { ReportParamsDialog } from './reports.js';
import { trs } from './i18n.js';

// ── OrderReportsDialog — выбор отчёта Orders (Order Reference / Orders Reference) ──
// tp_prn=11: nm_dok=1 — по одному заказу (nm_zak передаётся неявно, как nm_zpd
// для документных отчётов), nm_dok=0 — по всем заказам, параметров нет либо
// задаются в самом отчёте (см. sysprn_params).

class OrderReportsDialog {
  constructor(nmDok, extraParams) {
    this._nmDok = nmDok; // 1 = один заказ, 0 = все заказы
    this._extraParams = extraParams || {};
    this._reports = [];
  }

  async show() {
    const dlg = new ui.Dialog(trs('[403] Order Reports'));
    dlg.setWidth('460px');
    dlg.setHeight('320px');

    const grid = new ui.Grid();
    grid.setProperty('multiSelect', false);
    grid.setProperty('hideToolbar', true);
    grid.setHeaders([{ key: 'im_prn', label: trs('Report'), nowrap: true }]);

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;padding:8px';
    wrap.appendChild(grid.element);
    dlg.setContent(wrap);
    dlg.setFillSpace(true);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    const selBtn = new ui.Button(trs('Select'), () => open());
    selBtn.setType('primary');
    const closeBtn = new ui.Button(trs('Close'), () => dlg.hide());
    closeBtn.setFKey('Esc');
    footer.append(selBtn.element, closeBtn.element);

    const open = (rep) => {
      if (!rep) {
        const idx = grid.currentRow;
        if (idx < 0) return;
        rep = this._reports[idx];
      }
      if (!rep) return;
      dlg.hide();
      // Один заказ (nmDok=1) — nm_zak уже известен (this._extraParams), никакого
      // выбора не требуется: печатаем текущий заказ напрямую, без диалога
      // параметров (perDocument:true пропускает и глобальный Query-фильтр,
      // не имеющий смысла для одного уже выбранного заказа).
      const paramsDlg = new ReportParamsDialog(rep, (extra) => {
        const qs  = new URLSearchParams({ ...this._extraParams, ...extra });
        openReport(`${rep.php_path}?${qs}`);
      }, { perDocument: this._nmDok === 1 });
      paramsDlg.show();
    };
    grid.on('rowDoubleClick', () => open());
    selBtn.on('click', () => open());

    dlg.show();
    try {
      const r = await apiPost('get_reports', { tp_prn: 11, nm_dok: this._nmDok });
      this._reports = r.success ? (r.data || []) : [];
      grid.setRows(this._reports);
      // Ровно один отчёт для этого контекста — не заставляем выбирать из списка
      // из одного пункта, печатаем сразу.
      if (this._reports.length === 1) open(this._reports[0]);
    } catch {
      this._reports = [];
    }
  }
}

// ── ZakLineDialog — добавить/редактировать строку заказа ──────────────────

class ZakLineDialog {
  constructor(nmZak, initial, onSave) {
    this._nmZak = nmZak;
    this._init  = initial || null; // null = новая строка
    this._onSave = onSave;
    this._item  = initial ? { kd_im: initial.kd_im, im_tb: initial.nm_im, kd_st: initial.kd_st } : null;
  }

  show() {
    const isEdit = !!this._init;
    const dlg = new ui.Dialog(isEdit ? `[512] ${trs('Edit Order Position')}` : `[512] ${trs('New Order Position')}`);
    dlg.setWidth('600px');

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:12px';

    // Стиль подписей — как в форме New Order (402): чуть крупнее и жирнее,
    // без обводки (halo сливается с буквами на белом фоне формы).
    const LBL = 'width:100px;flex-shrink:0;font-size:14px;font-weight:600;color:var(--text-primary);margin:0;';

    const itemRow = document.createElement('div');
    itemRow.style.cssText = 'display:flex;align-items:center;gap:8px';
    const itemLbl = new ui.Label(trs('Item'));
    itemLbl.element.style.cssText = LBL;

    if (isEdit) {
      // Существующую строку заказа товар не меняем — только показываем.
      const itemVal = document.createElement('div');
      itemVal.style.cssText = 'flex:1;font-size:13px;font-weight:600;padding:4px 0';
      itemVal.textContent = this._item ? (this._item.im_tb || `#${this._item.kd_im}`) : '(not selected)';
      itemRow.append(itemLbl.element, itemVal);
    } else {
      // Новая строка — поиск товара через Combo (фильтр по названию/коду).
      this._itemCombo = new ui.Combo('Type to search item...');
      this._itemCombo.setMinChars(1);
      this._itemCombo.element.style.flex = '1';
      itemRow.append(itemLbl.element, this._itemCombo.element);

      (async () => {
        try {
          const r = await apiPost('get_reference_data', { table: 'sprim', limit: 2000 });
          const rows = r.data?.data || [];
          this._itemCombo.setOptions(rows.map(x => ({
            value: x.kd_im,
            label: (x.im_tb || x.im_tb2 || `#${x.kd_im}`) + (x.kd_st ? ` (${x.kd_st})` : ''),
            item: x,
          })));
        } catch (e) {
          console.error('Failed to load items:', e);
        }
      })();

      this._itemCombo.on('change', ({ option }) => {
        this._item = option ? { kd_im: option.item.kd_im, im_tb: option.item.im_tb, kd_st: option.item.kd_st } : null;
      });
    }
    body.appendChild(itemRow);

    const mkRow = (label, val, key, type = 'text') => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = new ui.Label(label);
      lbl.element.style.cssText = LBL;
      const inp = new ui.Input();
      if (type === 'number') { inp.element.type = 'number'; inp.element.step = 'any'; }
      inp.setValue(val != null ? String(val) : '');
      row.append(lbl.element, inp.element);
      this[`_${key}`] = inp;
      return row;
    };

    body.appendChild(mkRow(trs('Requested'), this._init?.kl_zk, 'kl_zk', 'number'));
    if (isEdit) {
      const shippedRow = mkRow(trs('Shipped'), this._init?.kl_sk, 'kl_sk_display', 'text');
      const shippedInp = shippedRow.querySelector('input');
      shippedInp.readOnly = true;
      shippedInp.style.cssText = 'background:var(--bg-panel);color:var(--text-muted)';
      body.appendChild(shippedRow);
    }
    body.appendChild(mkRow(trs('Comment'), this._init?.text, 'text'));

    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    const okBtn = new ui.Button(trs('Save'), () => this._confirm(dlg));
    okBtn.setType('primary');
    okBtn.setFKey('Enter');
    const cancelBtn = new ui.Button(trs('Cancel'), () => dlg.hide());
    cancelBtn.setFKey('Esc');
    footer.append(okBtn.element, cancelBtn.element);

    dlg.show();
  }

  async _confirm(dlg) {
    // Товар — обязателен для новой строки (для редактирования уже привязан к this._item).
    if (!this._init && !this._item) { ui.Dialog.alert(trs('Error'), trs('Select an item first')); return; }

    // Количество — обязательно и должно быть заполнено числом > 0
    // (пустая строка parseFloat даёт NaN, поэтому проверяем raw-значение, а не только результат).
    const kl_zkRaw = this._kl_zk.getValue().trim();
    if (!kl_zkRaw) { ui.Dialog.alert(trs('Error'), trs('Quantity is required')); return; }
    const kl_zk = parseFloat(kl_zkRaw);
    if (isNaN(kl_zk) || kl_zk <= 0) { ui.Dialog.alert(trs('Error'), trs('Quantity must be a number > 0')); return; }

    const text = this._text.getValue() || '';

    try {
      let r;
      if (this._init) {
        r = await apiPost('update_zak_line', { nm_zp: this._init.nm_zp, kl_zk, text });
      } else {
        r = await apiPost('add_zak_line', {
          nm_zak: this._nmZak, kd_im: this._item.kd_im, kd_st: this._item.kd_st || '', kl_zk, text,
        });
      }
      if (!r.success) throw new Error(r.error);
      dlg.hide();
      this._onSave();
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }
}

// ── NewOrderDialog — создание заказа: только шапка (Customer/Start/End/Comment) ──
// Отдельная модалка, как создание документа (NewDocumentDialog): New → шапка →
// Save → закрыть. К строкам заказа переходят через Open (OrderDetailDialog).

class NewOrderDialog {
  constructor(onCreated) {
    this._onCreated = onCreated;
    this._customer = null;
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[402] New Order'));
    this.dialog.setWidth('480px');

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:12px';

    // margin:0 — .ui-label в CSS имеет margin-bottom, из-за которого align-items:center
    // в строке съезжал (у соседних Combo/DatePicker/Input отступов нет).
    const LBL_BASE = 'font-size:14px;font-weight:600;color:var(--text-primary);margin:0;';
    const LBL_FIXED = 'width:90px;flex-shrink:0;' + LBL_BASE;

    const numRow = document.createElement('div');
    numRow.style.cssText = 'display:flex;align-items:center;gap:8px';
    const numLbl = new ui.Label(trs('Order #'));
    numLbl.element.style.cssText = LBL_FIXED;
    this._nmZak = new ui.Input();
    this._nmZak.element.style.flex = '1';
    numRow.append(numLbl.element, this._nmZak.element);
    body.appendChild(numRow);

    const custRow = document.createElement('div');
    custRow.style.cssText = 'display:flex;align-items:center;gap:8px';
    const custLbl = new ui.Label(trs('Customer'));
    custLbl.element.style.cssText = LBL_FIXED;
    this._custCombo = new ui.Combo('Type to search customer...');
    this._custCombo.setMinChars(1);
    this._custCombo.element.style.flex = '1';
    custRow.append(custLbl.element, this._custCombo.element);
    body.appendChild(custRow);

    (async () => {
      try {
        const r = await apiPost('get_reference_data', { table: 'sprps', limit: 1000 });
        const rows = r.data?.data || [];
        this._custCombo.setOptions(rows.map(x => ({ value: x.kd_ps, label: x.im_ps || `#${x.kd_ps}` })));
      } catch (e) {
        console.error('Failed to load customers:', e);
      }
    })();

    this._custCombo.on('change', ({ option }) => {
      this._customer = option ? { kd_ps: option.value, im_ps: option.label } : null;
    });

    const startRow = document.createElement('div');
    startRow.style.cssText = 'display:flex;align-items:center;gap:8px';
    const startLbl = new ui.Label(trs('Start'));
    startLbl.element.style.cssText = LBL_FIXED;
    this._dtStart = new ui.DatePicker();
    this._dtStart.setValue(new Date().toISOString().slice(0, 10));
    startRow.append(startLbl.element, this._dtStart.element);
    body.appendChild(startRow);

    const endRow = document.createElement('div');
    endRow.style.cssText = 'display:flex;align-items:center;gap:8px';
    const endLbl = new ui.Label(trs('End'));
    endLbl.element.style.cssText = LBL_FIXED;
    this._dtEnd = new ui.DatePicker();
    endRow.append(endLbl.element, this._dtEnd.element);
    body.appendChild(endRow);

    const commentRow = document.createElement('div');
    commentRow.style.cssText = 'display:flex;align-items:center;gap:8px';
    const commentLbl = new ui.Label(trs('Comment'));
    commentLbl.element.style.cssText = LBL_FIXED;
    this._comment = new ui.Input();
    this._comment.element.style.flex = '1';
    commentRow.append(commentLbl.element, this._comment.element);
    body.appendChild(commentRow);

    this.dialog.setContent(body);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const saveBtn = new ui.Button(trs('Save'), () => this._save());
    saveBtn.setType('primary');
    saveBtn.setFKey('Enter');
    const closeBtn = new ui.Button(trs('Close'), () => this.dialog.hide());
    closeBtn.setFKey('Esc');
    footer.append(saveBtn.element, closeBtn.element);
  }

  show() {
    this.dialog.show();
  }

  async _save() {
    const nm_zak = this._nmZak.getValue().trim();
    if (!nm_zak) { ui.Dialog.alert(trs('Error'), trs('Order # is required')); return; }
    if (!this._customer) { ui.Dialog.alert(trs('Error'), trs('Select a customer first')); return; }
    const dt_dks = this._dtStart.getValue();
    const dt_dke = this._dtEnd.getValue() || '';
    const text   = this._comment.getValue() || '';

    try {
      const r = await apiPost('add_order', { nm_zak, kd_ps: this._customer.kd_ps, dt_dks, dt_dke, text });
      if (!r.success) throw new Error(r.error);
      this.dialog.hide();
      if (this._onCreated) this._onCreated();
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }
}

// ── OrderDetailDialog — шапка заказа + строки (открывается только через Open) ──

class OrderDetailDialog {
  constructor(order, onClose) {
    this._order  = order;
    this._onClose = onClose;
    this._lines  = [];
    this._customer = { kd_ps: order.kd_ps, im_ps: order.customer };
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(`[402] ${trs('Order')} #${this._order.nm_zak}`);
    this.dialog.setWidth('820px');
    this.dialog.setHeight('600px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:10px;padding:10px';

    // ── header (только вывод — Customer/Start/End/Comment задаются один раз
    //    при создании заказа в NewOrderDialog, здесь не редактируются) ──
    const hdr = document.createElement('div');
    hdr.style.cssText = 'display:flex;flex-direction:column;gap:3px;border-bottom:1px solid var(--border-color);padding-bottom:6px;flex-shrink:0';

    // margin:0 обязателен — .ui-label в CSS имеет margin-bottom, из-за которого
    // align-items:center в строке съезжал (у соседнего value-div отступов нет).
    const LBL_FIXED = 'width:90px;flex-shrink:0;font-size:14px;font-weight:600;color:var(--text-primary);margin:0;';
    const VAL_STYLE = 'flex:1;font-size:13px;color:var(--text-primary);';

    const mkDisplayRow = (label, value) => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = new ui.Label(label);
      lbl.element.style.cssText = LBL_FIXED;
      const val = document.createElement('div');
      val.style.cssText = VAL_STYLE;
      val.textContent = value || '';
      row.append(lbl.element, val);
      return row;
    };

    hdr.appendChild(mkDisplayRow('Customer', this._customer.im_ps));
    hdr.appendChild(mkDisplayRow('Start', this._order.dt_dks));
    hdr.appendChild(mkDisplayRow('End', this._order.dt_dke));
    hdr.appendChild(mkDisplayRow('Comment', this._order.text));

    wrap.appendChild(hdr);

    // ── lines grid ──
    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('hideToolbar', true);
    this.grid.setHeaders([
      { key: 'nm_im',     label: trs('Item'),      width: '240px' },
      { key: 'kd_st',     label: trs('Code'),      width: '100px' },
      { key: 'kl_zk',     label: trs('Requested'), width: '90px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'kl_sk',     label: trs('Shipped'),   width: '90px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'remaining', label: trs('Remaining'), width: '90px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'status',    label: trs('Status'),    width: '80px' },
    ]);
    this.grid.setRowStyle((row) => row.status === 'Closed' ? { color: 'var(--text-muted)', fontStyle: 'italic' } : null);
    this.grid.on('rowDoubleClick', () => this._onEditLine());

    const gridWrap = document.createElement('div');
    gridWrap.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
    gridWrap.appendChild(this.grid.element);
    wrap.appendChild(gridWrap);

    this._status = new ui.Label(trs(''));
    wrap.appendChild(this._status.element);

    this.dialog.setContent(wrap);
    this.dialog.setFillSpace(true);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    this._newLineBtn = new ui.Button(trs('New'), () => this._onNewLine());
    this._delLineBtn = new ui.Button(trs('Delete'), () => this._onDeleteLine());
    this._reportsBtn = new ui.Button(trs('Reports'), () => this._onReports());
    // "Print" — печать текущего заказа напрямую, без диалогов выбора отчёта/
    // параметров (дублирует Reports → Order Reference; доступно в двух местах
    // не вредит, это одна и та же печатная форма).
    this._printBtn = new ui.Button(trs('Print'), () => this._onPrint());
    // "Close Order" — ручное закрытие заказа (в обход авто-закрытия по полной
    // отгрузке). Названо не "Close", чтобы не путать с закрытием этого окна.
    this._closeOrderBtn = new ui.Button(trs('Close Order'), () => this._onCloseOrder());
    this._closeOrderBtn.element.disabled = this._order.st_zak === '0';
    const closeBtn = new ui.Button(trs('Close'), () => { this.dialog.hide(); if (this._onClose) this._onClose(); });
    closeBtn.setFKey('Esc');
    footer.append(
      this._newLineBtn.element, this._delLineBtn.element, this._printBtn.element,
      this._reportsBtn.element, this._closeOrderBtn.element, closeBtn.element,
    );
  }

  async _onPrint() {
    try {
      const r = await apiPost('get_reports', { tp_prn: 11, nm_dok: 1 });
      const reports = r.success ? (r.data || []) : [];
      if (!reports.length) { ui.Dialog.alert(trs('Error'), trs('Order Reference report is not registered')); return; }
      const rep = reports[0];
      const qs = new URLSearchParams({ nm_zak: this._order.nm_zak });
      openReport(`${rep.php_path}?${qs}`);
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  _onCloseOrder() {
    if (this._order.st_zak === '0') return;
    ui.Dialog.confirm(
      trs('Close order #{num}? It will be marked fulfilled regardless of remaining quantities and will no longer show in the open-orders list.').replace('{num}', this._order.nm_zak),
      async () => {
        try {
          const r = await apiPost('close_order', { nm_zp: this._order.nm_zp });
          if (!r.success) throw new Error(r.error);
          this.dialog.hide();
          if (this._onClose) this._onClose();
        } catch (e) {
          ui.Dialog.alert(trs('Error'), e.message);
        }
      },
    );
  }

  _onReports() {
    new OrderReportsDialog(1, { nm_zak: this._order.nm_zak }).show();
  }

  async show() {
    this.dialog.show();
    await this._loadLines();
  }

  async _loadLines() {
    if (!this._order) return;
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_zak_lines', { nm_zak: this._order.nm_zak });
      if (!r.success) throw new Error(r.error);
      this._lines = r.data || [];
      this.grid.setRows(this._lines.map(l => ({
        ...l,
        status: l.st_iz === '0' ? 'Closed' : 'Open',
      })));
      const totalReq = this._lines.reduce((s, l) => s + parseFloat(l.kl_zk || 0), 0);
      const totalShp = this._lines.reduce((s, l) => s + parseFloat(l.kl_sk || 0), 0);
      this._status.element.textContent =
        `Positions: ${this._lines.length}   Requested: ${fmtNum(totalReq, 4)}   Shipped: ${fmtNum(totalShp, 4)}`;
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  _currentLine() {
    const idx = this.grid.currentRow;
    return idx >= 0 ? this._lines[idx] : null;
  }

  _onNewLine() {
    if (!this._order) return;
    new ZakLineDialog(this._order.nm_zak, null, () => this._loadLines()).show();
  }

  _onEditLine() {
    const line = this._currentLine();
    if (!line) return;
    new ZakLineDialog(this._order.nm_zak, line, () => this._loadLines()).show();
  }

  _onDeleteLine() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('Select'), trs('Select a position first')); return; }
    ui.Dialog.confirm(trs('Delete position "{name}"?').replace('{name}', line.nm_im), async () => {
      try {
        const r = await apiPost('delete_zak_line', { nm_zp: line.nm_zp });
        if (!r.success) throw new Error(r.error);
        await this._loadLines();
      } catch (e) {
        ui.Dialog.alert(trs('Error'), e.message);
      }
    });
  }
}

// ── OrdersDialog — список заказов (F3) ─────────────────────────────────────

export class OrdersDialog {
  constructor() {
    this._orders = [];
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[401] Orders'));
    this.dialog.setWidth('54%');
    this.dialog.setHeight('90vh');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:8px;padding:10px';

    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setHeaders([
      { key: 'nm_zak',    label: trs('Order #'),   width: '80px' },
      { key: 'customer',  label: trs('Customer'),  width: '220px' },
      { key: 'dt_dks',    label: trs('Start'),     width: '100px' },
      { key: 'dt_dke',    label: trs('End'),       width: '100px' },
      { key: 'status',    label: trs('Status'),    width: '90px' },
      { key: 'total_req', label: trs('Requested'), width: '90px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'total_shp', label: trs('Shipped'),   width: '90px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'text',      label: trs('Comment') },
    ]);
    this.grid.setRowStyle((row) => row.status === 'Closed' ? { color: 'var(--text-muted)', fontStyle: 'italic' } : null);
    this.grid.on('rowDoubleClick', () => this._onOpen());

    const gridWrap = document.createElement('div');
    gridWrap.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
    gridWrap.appendChild(this.grid.element);
    wrap.appendChild(gridWrap);

    this._status = new ui.Label(trs(''));
    wrap.appendChild(this._status.element);

    this.dialog.setContent(wrap);
    this.dialog.setFillSpace(true);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const newBtn  = new ui.Button(trs('New'),    () => this._onNew());
    newBtn.setType('primary');
    newBtn.setFKey('Ins');
    const openBtn = new ui.Button(trs('Open'),   () => this._onOpen());
    openBtn.setFKey('Enter');
    const delBtn  = new ui.Button(trs('Delete'), () => this._onDelete());
    delBtn.setFKey('Del');
    const reportsBtn = new ui.Button(trs('Reports'), () => new OrderReportsDialog(2, {}).show());
    const closeBtn = new ui.Button(trs('Close'), () => this.dialog.hide());
    closeBtn.setFKey('Esc');
    footer.append(newBtn.element, openBtn.element, delBtn.element, reportsBtn.element, closeBtn.element);
  }

  async show() {
    this.dialog.show();
    await this._load();
  }

  async _load() {
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_orders', {});
      if (!r.success) throw new Error(r.error);
      this._orders = r.data || [];
      this.grid.setRows(this._orders.map(o => ({
        ...o,
        status: o.st_zak === '0' ? 'Closed' : 'Open',
      })));
      this._status.element.textContent = trs('{count} order(s)').replace('{count}', this._orders.length);
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  _current() {
    const idx = this.grid.currentRow;
    return idx >= 0 ? this._orders[idx] : null;
  }

  _onNew() {
    new NewOrderDialog(() => this._load()).show();
  }

  _onOpen() {
    const order = this._current();
    if (!order) { ui.Dialog.alert(trs('Select'), trs('Select an order first')); return; }
    new OrderDetailDialog(order, () => this._load()).show();
  }

  _onDelete() {
    const order = this._current();
    if (!order) { ui.Dialog.alert(trs('Select'), trs('Select an order first')); return; }
    ui.Dialog.confirm(trs('Delete order #{num}?').replace('{num}', order.nm_zak), async () => {
      try {
        const r = await apiPost('delete_order', { nm_zp: order.nm_zp });
        if (!r.success) throw new Error(r.error);
        await this._load();
      } catch (e) {
        ui.Dialog.alert(trs('Error'), e.message);
      }
    });
  }
}

export function showOrdersList() {
  new OrdersDialog().show();
}
