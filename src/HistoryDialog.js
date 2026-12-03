/**
 * HistoryDialog — история операций по товару (аналог HISTORY() → FmPriS/FPRICE).
 *
 * Показывает всё что система знает о товаре из текущей строки документа:
 *   - Operations: все документы где участвовал этот товар (ms_opr)
 *   - Stock: складские остатки по партиям (ms_skl)
 *   - Reservations: резервации (ms_res)
 *
 * Вызывается из DokPriDialog стоя на строке, по kd_im текущей строки.
 *
 * [550] HistoryDialog
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum, esc } from './docUtils.js';
import { trs } from './i18n.js';

export class HistoryDialog {
  constructor(line) {
    this._line = line;
    this._build();
  }

  _build() {
    const line = this._line;
    this._dialog = new ui.Dialog(`[550] ${trs('History')} — ${line.nm_im || trs('Item')}`);
    this._dialog.setWidth('850px');
    this._dialog.setHeight('520px');
    this._dialog.setProperty('autoFocus', false);

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── Info bar ──
    const info = document.createElement('div');
    info.style.cssText = 'padding:8px 10px;background:var(--bg-panel);border-bottom:1px solid var(--border-color);font-size:13px';
    info.innerHTML = `<b>${esc(line.nm_im || '—')}</b> &nbsp; Part#: ${esc(line.kd_st || '—')}`;
    wrap.appendChild(info);

    // ── Tabs ──
    this._tabs = new ui.Tabs();

    // Operations grid
    this._oprGrid = this._makeGrid([
      { key: 'dt_dk',   label: trs('Date'),      width: '90px' },
      { key: 'kd_dk',   label: trs('Doc #'),     width: '80px' },
      { key: 'op_name', label: trs('Operation'),  width: '120px' },
      { key: 'pr_op',   label: trs('+/−'),        width: '40px', align: 'center' },
      { key: 'kol_op',  label: trs('Qty'),        width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'sm_op',   label: trs('Cost'),       width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'sm_op1',  label: trs('Price'),      width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'ps_name', label: trs('Company'),    width: '150px' },
      { key: 'sk_name', label: trs('Warehouse'),  width: '120px' },
    ]);

    // Stock grid
    this._sklGrid = this._makeGrid([
      { key: 'sk_name', label: trs('Warehouse'),  width: '150px' },
      { key: 'kd_st',   label: trs('Part #'),     width: '100px' },
      { key: 'kol_tk',  label: trs('Qty'),        width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'sm_tk',   label: trs('Cost'),       width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'ps_name', label: trs('Supplier'),   width: '150px' },
      { key: 'kd_lc',   label: trs('Location'),   width: '80px' },
    ]);

    // Reservations grid
    this._resGrid = this._makeGrid([
      { key: 'nm_zak', label: trs('Order #'),  width: '100px' },
      { key: 'kl_rs',  label: trs('Qty'),      width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'kl_is',  label: trs('Issued'),   width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'dt_rs',  label: trs('Date'),     width: '90px' },
      { key: 'doc_code', label: trs('Doc #'),  width: '80px' },
      { key: 'sk_name', label: trs('Warehouse'), width: '120px' },
    ]);

    this._tabs.addTab('operations',   'Operations',   this._oprGrid.element, true);
    this._tabs.addTab('stock',        'Stock',        this._sklGrid.element);
    this._tabs.addTab('reservations', 'Reservations', this._resGrid.element);

    this._tabs.element.style.cssText = 'flex:1;display:flex;flex-direction:column;min-height:0';

    wrap.appendChild(this._tabs.element);

    // ── Status ──
    this._status = new ui.Label(trs(''));
    this._status.element.className = 'docs-statusbar';
    wrap.appendChild(this._status.element);

    this._dialog.setContent(wrap);

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Close'), () => this._dialog.hide()).element);
  }

  _makeGrid(headers) {
    const grid = new ui.Grid();
    grid.setProperty('hideToolbar', true);
    grid.setProperty('multiSelect', false);
    grid.setProperty('highlightRow', true);
    grid.setHeaders(headers);
    grid.element.style.flex = '1';
    return grid;
  }

  async _load() {
    this._status.element.textContent = trs('Loading…');
    const kd_im = this._line.kd_im;

    try {
      const [opr, skl, res] = await Promise.all([
        apiPost('get_item_operations',   { kd_im }),
        apiPost('get_item_stock',        { kd_im }),
        apiPost('get_item_reservations', { kd_im }),
      ]);

      const oprData = opr.success ? (opr.data || []) : [];
      const sklData = skl.success ? (skl.data || []) : [];
      const resData = res.success ? (res.data || []) : [];

      this._oprGrid.setRows(oprData);
      this._sklGrid.setRows(sklData);
      this._resGrid.setRows(resData);

      this._tabs.addTab('operations',   `Operations (${oprData.length})`,   null);
      this._tabs.addTab('stock',        `Stock (${sklData.length})`,        null);
      this._tabs.addTab('reservations', `Reservations (${resData.length})`, null);

      const totalStock = sklData.reduce((s, r) => s + parseFloat(r.kol_tk || 0), 0);
      this._status.element.textContent =
        `Operations: ${oprData.length} | In stock: ${fmtNum(totalStock, 2)} | Reservations: ${resData.length}`;
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  async show() {
    this._dialog.show();
    await this._load();
    return this;
  }
}
