/**
 * DiscountDialog — управление акциями (sprds): имя, период действия, процент.
 *
 * Проще Price List — одна таблица, без строк-товаров: акция накладывается
 * процентом сверх базовой цены (склад/Price List) на весь период действия,
 * см. PosDialog._resolvePrice. Вызывается из Tools → Discount.
 */

import * as ui from './UIKit/index.js';
import { apiPost } from './docUtils.js';
import { trs } from './i18n.js';

export class DiscountDialog {
  constructor() {
    this._rows = [];
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(trs('[421] Discounts'));
    this._dialog.setWidth('560px');
    this._dialog.setHeight('460px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';

    this._grid = new ui.Grid();
    this._grid.setProperty('hideToolbar', true);
    this._grid.setProperty('multiSelect', false);
    this._grid.setProperty('highlightRow', true);
    this._grid.setProperty('editable', true);
    this._grid.setEditableColumn('im_ds', true);
    this._grid.setEditableColumn('dt_from', true);
    this._grid.setEditableColumn('dt_to', true);
    this._grid.setEditableColumn('pr_skd', true);
    this._grid.setHeaders([
      { key: 'im_ds',   label: trs('Name'),   width: '180px' },
      { key: 'dt_from', label: trs('From'),   width: '110px', align: 'center' },
      { key: 'dt_to',   label: trs('To'),     width: '110px', align: 'center' },
      { key: 'pr_skd',  label: trs('Percent'), width: '90px', align: 'center', formatter: v => v != null ? `${v}%` : '' },
    ]);
    this._grid.on('celledit', (e) => this._onCellEdit(e));
    this._grid.element.style.flex = '1';
    wrap.appendChild(this._grid.element);

    this._dialog.setContent(wrap);

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    const mkBtn = (label, cb) => { const b = new ui.Button(label, cb); footer.appendChild(b.element); return b; };
    mkBtn(trs('New'), () => this._createNew());
    mkBtn(trs('Delete'), () => this._deleteSelected());
    mkBtn(trs('Close'), () => this._dialog.hide()).setFKey('Esc');
  }

  async _load() {
    const r = await apiPost('discount_get_all', {});
    this._rows = r.success ? r.data : [];
    this._grid.setRows(this._rows);
  }

  async _onCellEdit(e) {
    const row = e.row;
    const value = e.column === 'pr_skd' ? (parseFloat(e.value) || 0) : e.value;
    const r = await apiPost('discount_update', {
      kd_ds: row.kd_ds,
      im_ds: e.column === 'im_ds' ? value : row.im_ds,
      dt_from: e.column === 'dt_from' ? value : row.dt_from,
      dt_to: e.column === 'dt_to' ? value : row.dt_to,
      pr_skd: e.column === 'pr_skd' ? value : row.pr_skd,
    });
    if (!r.success) ui.Dialog.alert(trs('Error'), r.error || 'Failed');
    await this._load();
  }

  _createNew() {
    const dlg = new ui.Dialog(trs('New Discount'));
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('340px');
    const body = document.createElement('div');
    body.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:12px';

    const nameLbl = new ui.Label(trs('Name:'));
    const nameInput = new ui.Input('text', trs('e.g. "Spring Sale"'));
    const fromLbl = new ui.Label(trs('From (optional):'));
    const fromDp = new ui.DatePicker();
    const toLbl = new ui.Label(trs('To (optional):'));
    const toDp = new ui.DatePicker();
    const pctLbl = new ui.Label(trs('Percent off:'));
    const pctInput = new ui.Input('number', '%');

    body.appendChild(nameLbl.element);
    body.appendChild(nameInput.element);
    body.appendChild(fromLbl.element);
    body.appendChild(fromDp.element);
    body.appendChild(toLbl.element);
    body.appendChild(toDp.element);
    body.appendChild(pctLbl.element);
    body.appendChild(pctInput.element);
    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Create'), async () => {
      const name = nameInput.getValue().trim();
      if (!name) { ui.Dialog.alert(trs('Error'), trs('Enter a name')); return; }
      const dt_from = fromDp.getValue() || null;
      const dt_to = toDp.getValue() || null;
      if (dt_from && dt_to && dt_to < dt_from) { ui.Dialog.alert(trs('Error'), trs('"To" date cannot be before "From" date')); return; }
      const pctRaw = pctInput.getValue().trim();
      if (pctRaw === '') { ui.Dialog.alert(trs('Error'), trs('Enter a percent (0 if none)')); return; }
      const r = await apiPost('discount_create', {
        im_ds: name, dt_from, dt_to, pr_skd: parseFloat(pctRaw),
      });
      dlg.hide();
      if (r.success) await this._load();
      else ui.Dialog.alert(trs('Error'), r.error || 'Failed');
    }).element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
  }

  _deleteSelected() {
    const idx = this._grid.currentRow;
    if (idx < 0) { ui.Dialog.alert(trs('Discounts'), trs('Select a discount')); return; }
    const row = this._rows[idx];
    ui.Dialog.confirm(`${trs('Delete discount')} "${row.im_ds}"?`, async () => {
      const r = await apiPost('discount_delete', { kd_ds: row.kd_ds });
      if (r.success) await this._load();
      else ui.Dialog.alert(trs('Error'), r.error || 'Failed');
    });
  }

  async show() {
    this._dialog.show();
    await this._load();
    return this;
  }
}
