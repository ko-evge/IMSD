/**
 * ReservationDialog — резервирование товара из текущей строки документа.
 *
 * Вызывается из DokPriDialog стоя на конкретной строке.
 * Показывает существующие резервации по этой позиции и позволяет добавить новую.
 *
 * [520] ReservationDialog
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum } from './docUtils.js';
import { trs } from './i18n.js';

export class ReservationDialog {
  /**
   * @param {object}   doc     — шапка документа {nm_zp, document_code, ...}
   * @param {object}   line    — текущая строка ms_opr {nm_zp, kd_im, nm_im, kd_st, kol_op, ...}
   * @param {function} onDone  — callback после изменений
   */
  constructor(doc, line, onDone) {
    this._doc    = doc;
    this._line   = line;
    this._onDone = onDone;
    this._reservations = [];
    this._build();
  }

  _build() {
    const line = this._line;
    this._dialog = new ui.Dialog(`[520] ${trs('Reservation')} — ${line.nm_im || trs('Item')}`);
    this._dialog.setWidth('700px');
    this._dialog.setHeight('420px');
    this._dialog.setProperty('autoFocus', false);

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── Info: что резервируем ──
    const info = document.createElement('div');
    info.style.cssText = 'padding:8px 10px;background:var(--bg-panel);border-bottom:1px solid var(--border-color);font-size:13px';
    info.innerHTML =
      `<b>${line.nm_im || '—'}</b> &nbsp; Part#: ${line.kd_st || '—'} &nbsp; ` +
      `Qty in doc: <b>${fmtNum(line.kol_op, 2)}</b> &nbsp; Unit: ${line.ed_iz || ''}`;
    wrap.appendChild(info);

    // ── Грид: существующие резервации по этой позиции ──
    this._grid = new ui.Grid();
    this._grid.setProperty('hideToolbar', true);
    this._grid.setProperty('multiSelect', false);
    this._grid.setProperty('highlightRow', true);
    this._grid.setHeaders([
      { key: 'kl_rs',  label: trs('Qty'),     width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'kl_is',  label: trs('Issued'),  width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'nm_zak', label: trs('Order #'), width: '120px' },
      { key: 'dt_rs',  label: trs('Date'),    width: '100px' },
      { key: 'st_rs',  label: trs('Status'),  width: '60px'  },
    ]);

    const gridSection = document.createElement('div');
    gridSection.style.cssText = 'flex:1;display:flex;flex-direction:column;min-height:0';
    gridSection.appendChild(this._grid.element);
    this._grid.element.style.flex = '1';

    this._status = new ui.Label(trs(''));
    this._status.element.className = 'docs-statusbar';
    gridSection.appendChild(this._status.element);
    wrap.appendChild(gridSection);

    // ── Ввод: кол-во + заказ ──
    const inputRow = document.createElement('div');
    inputRow.style.cssText = 'display:flex;gap:10px;align-items:center;padding:8px 10px;border-top:1px solid var(--border-color);background:var(--bg-panel)';

    const mkInp = (label, key, width, type = 'text') => {
      const lbl = document.createElement('span');
      lbl.style.cssText = 'font-size:13px;color:var(--text-secondary)';
      lbl.textContent = label;
      const inp = new ui.Input();
      inp.element.style.width = width;
      if (type === 'number') { inp.element.type = 'number'; inp.element.step = 'any'; }
      inputRow.appendChild(lbl);
      inputRow.appendChild(inp.element);
      this[`_inp_${key}`] = inp;
    };

    mkInp(trs('Reserve:'), 'qty', '100px', 'number');
    mkInp(trs('Order #:'), 'nm_zak', '120px');

    wrap.appendChild(inputRow);
    this._dialog.setContent(wrap);

    // ── Кнопки ──
    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    const mkBtn = (label, cb, type) => {
      const b = new ui.Button(label, cb);
      if (type) b.setType(type);
      footer.appendChild(b.element);
      return b;
    };
    mkBtn(trs('Reserve'), () => this._onReserve(), 'primary');
    mkBtn(trs('Delete'), () => this._onDelete());
    mkBtn(trs('Close'), () => this._dialog.hide());
  }

  // ── Load ────────────────────────────────────────────────────────────────────

  async _load() {
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_reservations', {
        nm_zpd: this._doc.nm_zp,
        kd_im:  this._line.kd_im,
      });
      this._reservations = r.success ? (r.data || []) : [];
      this._grid.setRows(this._reservations);

      const totalRes = this._reservations.reduce((s, r) => s + parseFloat(r.kl_rs || 0), 0);
      this._status.element.textContent =
        `Reserved: ${fmtNum(totalRes, 2)} of ${fmtNum(this._line.kol_op, 2)}`;
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  // ── Reserve ─────────────────────────────────────────────────────────────────

  async _onReserve() {
    const qty = parseFloat(this._inp_qty.getValue()) || 0;
    if (qty <= 0) { ui.Dialog.alert(trs('Reserve'), trs('Enter quantity')); return; }

    try {
      const r = await apiPost('add_reservation', {
        nm_zpd: this._doc.nm_zp,
        nm_zpo: this._line.nm_zp,
        kd_im:  this._line.kd_im,
        kd_st:  this._line.kd_st || '',
        kl_rs:  qty,
        nm_zak: this._inp_nm_zak.getValue() || '',
        kd_p:   1,
      });
      if (!r.success) throw new Error(r.error || 'Reserve failed');
      this._inp_qty.setValue('');
      this._inp_nm_zak.setValue('');
      await this._load();
      if (typeof this._onDone === 'function') this._onDone();
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  // ── Delete ──────────────────────────────────────────────────────────────────

  async _onDelete() {
    const idx = this._grid.currentRow;
    if (idx < 0 || !this._reservations[idx]) {
      ui.Dialog.alert(trs('Delete'), trs('Select a reservation first'));
      return;
    }
    const res = this._reservations[idx];

    ui.Dialog.confirm(
      trs('Delete reservation?  Qty: {qty}  Order: {order}').replace('{qty}', res.kl_rs).replace('{order}', res.nm_zak || '—'),
      async () => {
        try {
          const r = await apiPost('delete_reservation', { nm_zp: res.nm_zp });
          if (r.success) {
            await this._load();
            if (typeof this._onDone === 'function') this._onDone();
          } else {
            ui.Dialog.alert(trs('Error'), r.error || trs('Delete failed'));
          }
        } catch (e) {
          ui.Dialog.alert(trs('Error'), e.message);
        }
      }
    );
  }

  async show() {
    this._dialog.show();
    await this._load();
    setTimeout(() => this._inp_qty.element.focus(), 50);
    return this;
  }
}
