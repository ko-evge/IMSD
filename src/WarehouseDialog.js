/**
 * WarehouseDialog — просмотр складских остатков (аналог FmSKLAD.pas).
 *
 * Самостоятельный модуль: грид ms_skl с фильтром по складу,
 * поиском по названию, и доступом к History/Location/SerialNumber.
 *
 * Вызывается из Tools → Stock.
 *
 * [570] WarehouseDialog
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum } from './docUtils.js';
import { HistoryDialog } from './HistoryDialog.js';
import { trs } from './i18n.js';

export class WarehouseDialog {
  constructor() {
    this._rows = [];
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(trs('[570] Warehouse Stock'));
    this._dialog.setWidth(Math.floor(window.innerWidth * 0.85) + 'px');
    this._dialog.setHeight(Math.floor(window.innerHeight * 0.8) + 'px');
    this._dialog.setProperty('autoFocus', false);

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── Filter bar ──
    const bar = document.createElement('div');
    bar.style.cssText = 'display:flex;align-items:center;gap:10px;padding:8px 12px;background:var(--bg-info-subtle);border-bottom:1px solid var(--border-info-subtle);flex-shrink:0';

    const mkLabel = t => { const l = document.createElement('span'); l.style.cssText = 'font-size:12px;color:var(--text-secondary)'; l.textContent = t; return l; };

    this._warehouseSelect = new ui.Dropdown('All Warehouses');
    this._warehouseSelect.element.style.width = '200px';
    this._warehouseSelect.on('change', () => this._load());

    this._searchInput = new ui.Input('text', 'Search item...');
    this._searchInput.element.style.width = '200px';

    const searchBtn = new ui.Button(trs('Search'), () => this._load());
    searchBtn.setFKey('F5');

    bar.append(mkLabel('Warehouse:'), this._warehouseSelect.element, mkLabel('Search:'), this._searchInput.element, searchBtn.element);
    wrap.appendChild(bar);

    // ── Grid ──
    this._grid = new ui.Grid();
    this._grid.setProperty('hideToolbar', false);
    this._grid.setProperty('multiSelect', false);
    this._grid.setProperty('highlightRow', true);
    this._grid.setProperty('sortable', true);
    this._grid.setHeaders([
      { key: 'nm_im',   label: trs('Item'),      width: '250px', sortable: true },
      { key: 'kd_st',   label: trs('Part #'),    width: '100px', sortable: true },
      { key: 'kol_tk',  label: trs('Qty'),       width: '80px',  align: 'right', sortable: true, formatter: v => fmtNum(v, 2) },
      { key: 'sm_tk',   label: trs('Price'),     width: '80px',  align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'value',   label: trs('Value'),     width: '100px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'sk_name', label: trs('Warehouse'), width: '120px', sortable: true },
      { key: 'ps_name', label: trs('Supplier'),  width: '120px' },
      { key: 'kd_lc',   label: trs('Location'),  width: '80px' },
    ]);

    this._grid.on('rowDoubleClick', () => this._onHistory());

    const gridWrap = document.createElement('div');
    gridWrap.style.cssText = 'flex:1;display:flex;flex-direction:column;min-height:0';
    gridWrap.appendChild(this._grid.element);
    this._grid.element.style.flex = '1';

    this._status = new ui.Label(trs(''));
    this._status.element.className = 'docs-statusbar';
    gridWrap.appendChild(this._status.element);
    wrap.appendChild(gridWrap);

    this._dialog.setContent(wrap);

    // ── Footer ──
    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    const mkBtn = (label, cb) => { const b = new ui.Button(label, cb); footer.appendChild(b.element); return b; };
    mkBtn(trs('History'), () => this._onHistory());
    mkBtn(trs('Close'), () => this._dialog.hide()).setFKey('Esc');
  }

  async _loadWarehouses() {
    try {
      const r = await apiPost('search_ref', { table: 'sprsk', query: '' });
      const opts = [{ value: '0', label: trs('All Warehouses') }];
      if (r.success && r.data) {
        r.data.forEach(w => opts.push({ value: String(w.nm_sk), label: w.im_sk || `Warehouse ${w.nm_sk}` }));
      }
      this._warehouseSelect.setOptions(opts);
    } catch (e) { /* ignore */ }
  }

  async _load() {
    this._status.element.textContent = trs('Loading…');
    try {
      const nm_sk = parseInt(this._warehouseSelect.getValue()) || 0;
      const search = this._searchInput.getValue().trim();

      const r = await apiPost('get_warehouse_stock_all', { nm_sk, search });
      this._rows = r.success ? r.data : [];
      this._grid.setRows(this._rows);

      const totalQty = this._rows.reduce((s, r) => s + parseFloat(r.kol_tk || 0), 0);
      const totalVal = this._rows.reduce((s, r) => s + parseFloat(r.value || 0), 0);
      this._status.element.textContent =
        trs('Items: {items} | Total qty: {qty} | Value: {val}')
          .replace('{items}', this._rows.length).replace('{qty}', fmtNum(totalQty, 2)).replace('{val}', fmtNum(totalVal, 2));
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  _onHistory() {
    const idx = this._grid.currentRow;
    if (idx < 0) { ui.Dialog.alert(trs('History'), trs('Select an item')); return; }
    const row = this._rows[idx];
    new HistoryDialog({ kd_im: row.kd_im, nm_im: row.nm_im, kd_st: row.kd_st }).show();
  }

  async show() {
    this._dialog.show();
    await this._loadWarehouses();
    await this._load();
    return this;
  }
}
