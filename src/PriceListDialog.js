/**
 * PriceListDialog — управление прайс-листами (sprprs + ms_prs).
 *
 * Прайс-лист редко набирается с нуля: обычно это заготовка — копия остатков
 * склада или другого прайс-листа (целиком или по фильтру поиска), которую
 * дальше правят руками (удалить лишнее, поправить цену) или массово
 * корректируют (+N% / -N% / +сумма). Вызывается из Tools → Price List.
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum } from './docUtils.js';
import { openReport } from './api.js';
import { trs } from './i18n.js';

export class PriceListDialog {
  constructor() {
    this._lists = [];
    this._buildListView();
  }

  // ═══════════════════════════════ Список прайс-листов ═══════════════════════════════

  _buildListView() {
    this._dialog = new ui.Dialog(trs('[420] Price Lists'));
    this._dialog.setWidth('600px');
    this._dialog.setHeight('500px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';

    this._grid = new ui.Grid();
    this._grid.setProperty('highlightRow', true);
    this._grid.setHeaders([
      { key: 'im_prs',  label: trs('Name'),     width: '220px' },
      { key: 'ps_name', label: trs('Client'),   width: '150px' },
      { key: 'dt_prs',  label: trs('Date'),     width: '100px' },
      { key: 'lines',   label: trs('Lines'),    width: '70px', align: 'right' },
    ]);
    this._grid.on('rowDoubleClick', () => this._openSelected());
    this._grid.element.style.flex = '1';
    wrap.appendChild(this._grid.element);

    this._dialog.setContent(wrap);

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    const mkBtn = (label, cb) => { const b = new ui.Button(label, cb); footer.appendChild(b.element); return b; };
    mkBtn(trs('New'), () => this._createNew());
    mkBtn(trs('Open'), () => this._openSelected());
    mkBtn(trs('Delete'), () => this._deleteSelected());
    mkBtn(trs('Close'), () => this._dialog.hide()).setFKey('Esc');
  }

  async _loadLists() {
    const r = await apiPost('pricelist_get_all', {});
    this._lists = r.success ? r.data : [];
    this._grid.setRows(this._lists);
  }

  _createNew() {
    const dlg = new ui.Dialog(trs('New Price List'));
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('340px');
    const body = document.createElement('div');
    body.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:12px';
    const nameInput = new ui.Input('text', trs('Name'));
    body.appendChild(nameInput.element);
    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Create'), async () => {
      const name = nameInput.getValue().trim();
      if (!name) { ui.Dialog.alert(trs('Error'), trs('Enter a name')); return; }
      const r = await apiPost('pricelist_create', { im_prs: name });
      dlg.hide();
      if (r.success) {
        await this._loadLists();
        new PriceListBuilder(r.kd_prs, name).show();
      } else {
        ui.Dialog.alert(trs('Error'), r.error || 'Failed');
      }
    }).element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
  }

  _openSelected() {
    const idx = this._grid.currentRow;
    if (idx < 0) { ui.Dialog.alert(trs('Price Lists'), trs('Select a price list')); return; }
    const row = this._lists[idx];
    new PriceListBuilder(row.kd_prs, row.im_prs).show();
  }

  _deleteSelected() {
    const idx = this._grid.currentRow;
    if (idx < 0) { ui.Dialog.alert(trs('Price Lists'), trs('Select a price list')); return; }
    const row = this._lists[idx];
    ui.Dialog.confirm(`${trs('Delete price list')} "${row.im_prs}"?`, async () => {
      const r = await apiPost('pricelist_delete', { kd_prs: row.kd_prs });
      if (r.success) await this._loadLists();
      else ui.Dialog.alert(trs('Error'), r.error || 'Failed');
    });
  }

  async show() {
    this._dialog.show();
    await this._loadLists();
    return this;
  }
}

// ═══════════════════════════════ Редактор строк прайс-листа ═══════════════════════════════

class PriceListBuilder {
  constructor(kd_prs, name) {
    this._kd_prs = kd_prs;
    this._name = name;
    this._rows = [];
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(`${trs('Price List')}: ${this._name}`);
    this._dialog.setWidth('672px');
    this._dialog.setHeight(Math.floor(window.innerHeight * 0.8) + 'px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── Toolbar — все действия под одним Options▾, чтобы не загромождать ──
    const bar = document.createElement('div');
    bar.style.cssText = 'display:flex;align-items:center;gap:8px;padding:8px 12px;background:var(--bg-info-subtle);border-bottom:1px solid var(--border-info-subtle);flex-shrink:0';

    const optionsMenu = new ui.DropdownMenu(trs('Options'));
    optionsMenu.addItem(trs('Add Item'), () => this._addItem());
    optionsMenu.addItem(trs('Copy from Warehouse'), () => this._copyFromWarehouse());
    optionsMenu.addItem(trs('Copy from Price List'), () => this._copyFromPriceList());
    optionsMenu.addItem(trs('Adjust Prices'), () => this._adjustPrices());
    optionsMenu.addItem(trs('Delete Selected'), () => this._deleteSelected());
    optionsMenu.addItem(trs('Print (by name)'), () => openReport(`reports/pricelist/pricelist.php?kd_prs=${this._kd_prs}&sort=name`));
    optionsMenu.addItem(trs('Print (by category)'), () => openReport(`reports/pricelist/pricelist.php?kd_prs=${this._kd_prs}&sort=group`));
    bar.appendChild(optionsMenu.element);

    wrap.appendChild(bar);

    // ── Grid ──
    this._grid = new ui.Grid();
    this._grid.setProperty('multiSelect', true);
    this._grid.setProperty('highlightRow', true);
    this._grid.setProperty('sortable', true);
    this._grid.setProperty('editable', true);
    this._grid.setEditableColumn('sm_sp', true);
    this._grid.setHeaders([
      { key: 'im_tb',  label: trs('Item'),   width: '280px', sortable: true },
      { key: 'kd_st',  label: trs('Part #'), width: '110px', sortable: true },
      { key: 'sm_sp',  label: trs('Price'),  width: '110px', align: 'center', formatter: v => fmtNum(v, 2) },
    ]);
    this._grid.on('celledit', (e) => this._onPriceEdit(e));
    this._grid.element.style.flex = '1';

    const gridWrap = document.createElement('div');
    gridWrap.style.cssText = 'flex:1;display:flex;flex-direction:column;min-height:0';
    gridWrap.appendChild(this._grid.element);

    this._status = new ui.Label('');
    this._status.element.className = 'docs-statusbar';
    gridWrap.appendChild(this._status.element);
    wrap.appendChild(gridWrap);

    this._dialog.setContent(wrap);

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    const mkBtn = (label, cb) => { const b = new ui.Button(label, cb); footer.appendChild(b.element); return b; };
    mkBtn(trs('Close'), () => this._dialog.hide()).setFKey('Esc');
  }

  async _load() {
    const r = await apiPost('pricelist_get_lines', { kd_prs: this._kd_prs });
    this._rows = r.success ? r.data : [];
    this._grid.setRows(this._rows);
    this._status.element.textContent = `${trs('Lines')}: ${this._rows.length}`;
  }

  async _addItem() {
    const dlg = new ui.Dialog(trs('Add Item'));
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('380px');
    const body = document.createElement('div');
    body.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:12px';

    const combo = new ui.Combo(trs('Search item... (space = show all)'));
    combo.setMinChars(1);
    combo.element.style.width = '100%';
    const r = await apiPost('get_reference_data', { table: 'sprim', limit: 5000 });
    const rows = r?.data?.data || r?.data || [];
    combo.setOptions(rows.map(x => ({ value: x.kd_im, label: x.im_tb || `#${x.kd_im}`, kd_st: x.kd_st })));

    const priceLbl = new ui.Label(trs('Price:'));
    const priceInput = new ui.Input('number', '0.00');

    let selected = null;
    combo.on('change', ({ value, label }) => { selected = { kd_im: value, im_tb: label }; });

    body.appendChild(combo.element);
    body.appendChild(priceLbl.element);
    body.appendChild(priceInput.element);
    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Add'), async () => {
      if (!selected) { ui.Dialog.alert(trs('Error'), trs('Select an item')); return; }
      const price = parseFloat(priceInput.getValue()) || 0;
      const addRes = await apiPost('pricelist_add_line', { kd_prs: this._kd_prs, kd_im: selected.kd_im, sm_sp: price });
      dlg.hide();
      if (addRes.success) await this._load();
      else ui.Dialog.alert(trs('Error'), addRes.error || 'Failed');
    }).element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
  }

  async _onPriceEdit(e) {
    if (e.column !== 'sm_sp') return;
    const row = e.row;
    const val = parseFloat(e.value) || 0;
    await apiPost('pricelist_update_line_price', { nm_zp: row.nm_zp, sm_sp: val });
    await this._load();
  }

  async _copyFromWarehouse() {
    const dlg = new ui.Dialog(trs('Copy from Warehouse'));
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('360px');
    const body = document.createElement('div');
    body.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:12px';

    const whLbl = new ui.Label(trs('Copy stock from which warehouse:'));
    const whSelect = new ui.Dropdown(trs('Warehouse'));
    const r = await apiPost('search_ref', { table: 'sprsk', query: '' });
    const opts = [{ value: '0', label: trs('All Warehouses') }];
    if (r.success && r.data) r.data.forEach(w => opts.push({ value: String(w.nm_sk), label: w.im_sk || `#${w.nm_sk}` }));
    whSelect.setOptions(opts);

    body.appendChild(whLbl.element);
    body.appendChild(whSelect.element);
    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Copy'), async () => {
      const nm_sk = parseInt(whSelect.getValue()) || 0;
      const res = await apiPost('pricelist_copy_from_warehouse', { kd_prs: this._kd_prs, nm_sk, search: '' });
      dlg.hide();
      if (res.success) {
        ui.Dialog.alert(trs('Price List'), `${trs('Added')}: ${res.added}, ${trs('Skipped (already in list)')}: ${res.skipped}`);
        await this._load();
      } else ui.Dialog.alert(trs('Error'), res.error || 'Failed');
    }).element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
  }

  async _copyFromPriceList() {
    const dlg = new ui.Dialog(trs('Copy from Price List'));
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('360px');
    const body = document.createElement('div');
    body.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:12px';

    const listLbl = new ui.Label(trs('Copy from which price list:'));
    const listSelect = new ui.Dropdown(trs('Source Price List'));
    const r = await apiPost('pricelist_get_all', {});
    const opts = [];
    if (r.success && r.data) r.data.forEach(p => { if (p.kd_prs != this._kd_prs) opts.push({ value: String(p.kd_prs), label: p.im_prs }); });
    listSelect.setOptions(opts);

    body.appendChild(listLbl.element);
    body.appendChild(listSelect.element);
    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Copy'), async () => {
      const src_kd_prs = parseInt(listSelect.getValue()) || 0;
      if (!src_kd_prs) { ui.Dialog.alert(trs('Error'), trs('Select a source price list')); return; }
      const res = await apiPost('pricelist_copy_from_pricelist', { kd_prs: this._kd_prs, src_kd_prs, search: '' });
      dlg.hide();
      if (res.success) {
        ui.Dialog.alert(trs('Price List'), `${trs('Added')}: ${res.added}, ${trs('Skipped (already in list)')}: ${res.skipped}`);
        await this._load();
      } else ui.Dialog.alert(trs('Error'), res.error || 'Failed');
    }).element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
  }

  async _adjustPrices() {
    const selected = this._grid.selectedRows || [];
    const scope = selected.length ? `${selected.length} ${trs('selected lines')}` : trs('all lines');

    const dlg = new ui.Dialog(`${trs('Adjust Prices')} (${scope})`);
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('340px');
    const body = document.createElement('div');
    body.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:12px';

    const pctLbl = new ui.Label(trs('Percent (e.g. 10 or -15):'));
    const pctInput = new ui.Input('number', '%');
    const amtLbl = new ui.Label(trs('Amount (fixed +/-, optional):'));
    const amtInput = new ui.Input('number', '+/-');

    body.appendChild(pctLbl.element);
    body.appendChild(pctInput.element);
    body.appendChild(amtLbl.element);
    body.appendChild(amtInput.element);
    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Apply'), async () => {
      const percent = pctInput.getValue() !== '' ? parseFloat(pctInput.getValue()) : null;
      const amount = amtInput.getValue() !== '' ? parseFloat(amtInput.getValue()) : null;
      if (percent === null && amount === null) { ui.Dialog.alert(trs('Error'), trs('Enter percent or amount')); return; }
      const lines = selected.length ? selected.map(r => r.nm_zp) : null;
      const res = await apiPost('pricelist_adjust_prices', { kd_prs: this._kd_prs, percent, amount, lines });
      dlg.hide();
      if (res.success) { ui.Dialog.alert(trs('Price List'), `${trs('Updated')}: ${res.updated}`); await this._load(); }
      else ui.Dialog.alert(trs('Error'), res.error || 'Failed');
    }).element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
  }

  _deleteSelected() {
    const selected = this._grid.selectedRows || [];
    if (!selected.length) { ui.Dialog.alert(trs('Price List'), trs('Select rows to delete')); return; }
    ui.Dialog.confirm(`${trs('Delete')} ${selected.length} ${trs('lines')}?`, async () => {
      for (const row of selected) await apiPost('pricelist_delete_line', { nm_zp: row.nm_zp });
      await this._load();
    });
  }

  async show() {
    this._dialog.show();
    await this._load();
    return this;
  }
}
