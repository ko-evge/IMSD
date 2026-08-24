/**
 * SerialPickDialog — выбор конкретных серийных номеров из остатка склада
 * при расходе/продаже товара с pr_aa>0.
 *
 * В отличие от SerialNumberDialog (приход — свободный ввод новых S/N),
 * здесь список ограничен тем, что реально числится в остатке (см.
 * get_available_serials) — выбираются существующие номера, не вводятся новые.
 * Количество строки (kol_op) = количество отмеченных серийников, а не
 * отдельное поле ввода.
 */

import * as ui from './UIKit/index.js';
import { trs } from './i18n.js';

export class SerialPickDialog {
  /**
   * @param {string} itemName
   * @param {Array}  available — [{ nm_zp, nm_ser, nm_srp }]
   * @param {function} onConfirm — вызывается с массивом выбранных строк
   */
  constructor(itemName, available, onConfirm) {
    this.itemName  = itemName;
    this.available = available;
    this.onConfirm = onConfirm;
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[509] Select Serial Numbers'));
    this.dialog.setWidth('460px');
    this.dialog.setHeight('480px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    const itemBar = document.createElement('div');
    itemBar.style.cssText = 'padding:8px 12px;background:var(--bg-info-subtle);border-bottom:1px solid var(--border-info-subtle);flex-shrink:0;font-weight:600;font-size:13px;color:var(--text-primary)';
    itemBar.textContent = this.itemName || '';
    wrap.appendChild(itemBar);

    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', true);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setProperty('filterable', false);
    this.grid.setProperty('sortable', false);
    this.grid.setProperty('hideToolbar', true);
    this.grid.setHeaders([
      { key: 'nm_ser', label: trs('Serial #') },
      { key: 'nm_srp', label: trs('Part #') },
    ]);
    this.grid.setRows(this.available);
    this.grid.on('selectionchange', () => this._updateCounter());

    const gridWrap = document.createElement('div');
    gridWrap.style.cssText = 'flex:1;min-height:0;display:flex;flex-direction:column';
    gridWrap.appendChild(this.grid.element);
    wrap.appendChild(gridWrap);

    this._counter = new ui.Label(trs(''));
    this._counter.element.style.cssText = 'padding:6px 12px;font-size:12px;color:var(--text-muted);border-top:1px solid var(--border-color)';
    wrap.appendChild(this._counter.element);
    this._updateCounter();

    this.dialog.setContent(wrap);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';

    this._useBtn = new ui.Button(trs('Use Selected'), () => this._confirm());
    this._useBtn.setType('primary');
    this._useBtn.element.disabled = true;

    const cancelBtn = new ui.Button(trs('Cancel'), () => this.dialog.hide());
    cancelBtn.setFKey('Esc');

    footer.appendChild(this._useBtn.element);
    footer.appendChild(cancelBtn.element);
  }

  _updateCounter() {
    const n = this.grid.getSelectedRows().length;
    this._counter.element.textContent = trs('{n} of {total} selected').replace('{n}', n).replace('{total}', this.available.length);
    this._useBtn.element.disabled = n === 0;
  }

  _confirm() {
    const selected = this.grid.getSelectedRows();
    if (!selected.length) return;
    this.onConfirm(selected);
    this.dialog.hide();
  }

  show() {
    this.dialog.show();
  }
}
