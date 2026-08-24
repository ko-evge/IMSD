/**
 * LocationDialog — размещение товара в ячейках склада (аналог FmLocation.pas).
 *
 * ms_loc — карта размещения товара на складе:
 *   kd_lc  = код ячейки (A01, B12, 10-10-11...)
 *   kd_im  = товар (0 = ячейка свободна)
 *   kol_lc = количество в ячейке
 *   nm_sk  = склад
 *
 * Вызывается из DokPriDialog стоя на строке документа.
 * Верхний грид: все ячейки склада (свободные и занятые).
 * Нижний инфо: текущая строка документа.
 * Выбрал ячейку → ввёл количество → товар размещён.
 * Ячейка занята другим товаром = ошибка.
 *
 * Один документ = один склад. Location работает только с ячейками склада
 * из текущего документа (nm_sk). Для размещения на нескольких складах —
 * создавать отдельные документы на каждый склад.
 *
 * [540] LocationDialog
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum } from './docUtils.js';
import { trs } from './i18n.js';

export class LocationDialog {
  constructor(doc, line, onDone) {
    this._doc    = doc;
    this._line   = line;
    this._onDone = onDone;
    this._locations = [];
    this._build();
  }

  _build() {
    const line = this._line;
    this._dialog = new ui.Dialog(`[540] ${trs('Location')} — ${line.nm_im || trs('Item')}`);
    this._dialog.setWidth('700px');
    this._dialog.setHeight('480px');
    this._dialog.setProperty('autoFocus', false);

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── Info bar ──
    const info = document.createElement('div');
    info.style.cssText = 'padding:8px 10px;background:var(--bg-panel);border-bottom:1px solid var(--border-color);font-size:13px';
    info.innerHTML =
      `<b>${line.nm_im || '—'}</b> &nbsp; Part#: ${line.kd_st || '—'} &nbsp; ` +
      `Qty: <b>${fmtNum(line.kol_op, 2)}</b>`;
    wrap.appendChild(info);

    // ── Grid: ячейки склада ──
    this._grid = new ui.Grid();
    this._grid.setProperty('hideToolbar', true);
    this._grid.setProperty('multiSelect', false);
    this._grid.setProperty('highlightRow', true);
    this._grid.setHeaders([
      { key: 'kd_lc',   label: trs('Cell'),     width: '100px' },
      { key: 'nm_im',   label: trs('Item'),     width: '200px' },
      { key: 'kd_st',   label: trs('Part #'),   width: '100px' },
      { key: 'kol_lc',  label: trs('Qty'),      width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
    ]);

    this._grid.setRowStyle((row) => {
      if (!row.kd_im || row.kd_im === 0) return { color: 'var(--text-muted)' };
      if (row.kd_im === line.kd_im) return { color: 'var(--primary-color)' };
      return {};
    });

    const gridSection = document.createElement('div');
    gridSection.style.cssText = 'flex:1;display:flex;flex-direction:column;min-height:0';
    gridSection.appendChild(this._grid.element);
    this._grid.element.style.flex = '1';

    this._status = new ui.Label(trs(''));
    this._status.element.className = 'docs-statusbar';
    gridSection.appendChild(this._status.element);
    wrap.appendChild(gridSection);

    // ── Input row ──
    const inputRow = document.createElement('div');
    inputRow.style.cssText = 'display:flex;gap:10px;align-items:center;padding:8px 10px;border-top:1px solid var(--border-color);background:var(--bg-panel)';

    const lbl = document.createElement('span');
    lbl.style.cssText = 'font-size:13px;color:var(--text-secondary)';
    lbl.textContent = trs('Place qty:');
    this._inp_qty = new ui.Input('number', '');
    this._inp_qty.element.style.width = '100px';
    this._inp_qty.element.step = 'any';

    inputRow.appendChild(lbl);
    inputRow.appendChild(this._inp_qty.element);
    wrap.appendChild(inputRow);

    this._dialog.setContent(wrap);

    // ── Buttons ──
    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    const mkBtn = (label, cb, type) => {
      const b = new ui.Button(label, cb);
      if (type) b.setType(type);
      footer.appendChild(b.element);
    };
    mkBtn(trs('Place'), () => this._onPlace(), 'primary');
    mkBtn(trs('Remove'), () => this._onRemove());
    mkBtn(trs('Close'), () => this._dialog.hide());
  }

  // ── Load ────────────────────────────────────────────────────────────────

  async _load() {
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_locations', {
        nm_sk: this._doc.nm_sk || 1,
      });
      this._locations = r.success ? (r.data || []) : [];
      this._grid.setRows(this._locations);

      const placed = this._locations
        .filter(l => l.kd_im === this._line.kd_im)
        .reduce((s, l) => s + parseFloat(l.kol_lc || 0), 0);
      this._status.element.textContent =
        `Placed: ${fmtNum(placed, 2)} of ${fmtNum(this._line.kol_op, 2)}`;

      const remaining = parseFloat(this._line.kol_op) - placed;
      this._inp_qty.setValue(remaining > 0 ? String(remaining) : '');
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  // ── Place item into cell ────────────────────────────────────────────────

  async _onPlace() {
    const idx = this._grid.currentRow;
    if (idx < 0) { ui.Dialog.alert(trs('Place'), trs('Select a cell first')); return; }
    const cell = this._locations[idx];

    const qty = parseFloat(this._inp_qty.getValue()) || 0;
    if (qty <= 0) { ui.Dialog.alert(trs('Place'), trs('Enter quantity')); return; }

    // Ячейка занята другим товаром
    if (cell.kd_im && cell.kd_im !== 0 && cell.kd_im !== this._line.kd_im) {
      ui.Dialog.alert(trs('Place'), trs('Cell {cell} is occupied by: {name}').replace('{cell}', cell.kd_lc).replace('{name}', cell.nm_im || trs('another item')));
      return;
    }

    try {
      const r = await apiPost('place_location', {
        nm_zp_loc: cell.nm_zp,
        kd_im:     this._line.kd_im,
        kd_st:     this._line.kd_st || '',
        kol_lc:    qty,
        nm_zpo:    this._line.nm_zp,
      });
      if (!r.success) throw new Error(r.error || 'Place failed');
      await this._load();
      if (typeof this._onDone === 'function') this._onDone();
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  // ── Remove item from cell ──────────────────────────────────────────────

  async _onRemove() {
    const idx = this._grid.currentRow;
    if (idx < 0) { ui.Dialog.alert(trs('Remove'), trs('Select a cell first')); return; }
    const cell = this._locations[idx];

    if (!cell.kd_im || cell.kd_im === 0) {
      ui.Dialog.alert(trs('Remove'), trs('Cell is empty')); return;
    }
    if (cell.kd_im !== this._line.kd_im) {
      ui.Dialog.alert(trs('Remove'), trs('Cell contains a different item')); return;
    }

    ui.Dialog.confirm(trs('Remove {name} from cell {cell}?').replace('{name}', cell.nm_im).replace('{cell}', cell.kd_lc), async () => {
      try {
        const r = await apiPost('clear_location', { nm_zp: cell.nm_zp });
        if (!r.success) throw new Error(r.error || 'Remove failed');
        await this._load();
        if (typeof this._onDone === 'function') this._onDone();
      } catch (e) {
        ui.Dialog.alert(trs('Error'), e.message);
      }
    });
  }

  async show() {
    this._dialog.show();
    await this._load();
    return this;
  }
}
