/**
 * AssemblyDialog — справочник изделий и их компонентов (FmSPRIZ + FmSPRIZ1).
 *
 * Та же идеология и внешний вид, что у Price List (PriceListDialog.js):
 * первая таблица — список изделий, вторая — состав конкретного изделия.
 * Разница — нет копирования со склада/другого изделия, только чистый
 * выбор компонента по наименованию (Add Item).
 *
 * spriz  — изделия (рецепты). Каждое изделие = товар (kd_im) + список компонентов.
 * ms_izd — компоненты изделия. kl_iz = количество компонента на 1 единицу изделия.
 *
 * Себестоимость изделия = Σ(kl_iz × max_price_on_stock) по всем компонентам.
 * Нехватка компонентов на складе не блокирует — система только регистрирует.
 *
 * [560] AssemblyDialog — список изделий
 * [561] ComponentBuilder — компоненты одного изделия
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum, esc } from './docUtils.js';
import { openReport } from './api.js';
import { trs } from './i18n.js';

// ── AssemblyDialog — список изделий ─────────────────────────────────────

export class AssemblyDialog {
  constructor() {
    this._assemblies = [];
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(trs('[560] Products / BOM'));
    this._dialog.setWidth('600px');
    this._dialog.setHeight('500px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';

    this._grid = new ui.Grid();
    this._grid.setProperty('hideToolbar', true);
    this._grid.setProperty('highlightRow', true);
    this._grid.setHeaders([
      { key: 'im_iz',   label: trs('Product'),    width: '220px' },
      { key: 'km_iz',   label: trs('Code'),       width: '100px' },
      { key: 'st_izs',  label: trs('Sell Price'), width: '90px', align: 'center', formatter: v => fmtNum(v, 2) },
      { key: 'sb_izs',  label: trs('Cost'),       width: '90px', align: 'center', formatter: v => fmtNum(v, 2) },
    ]);
    this._grid.on('rowDoubleClick', () => this._openSelected());
    this._grid.element.style.flex = '1';
    wrap.appendChild(this._grid.element);

    this._dialog.setContent(wrap);

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    const mkBtn = (label, cb) => { const b = new ui.Button(label, cb); footer.appendChild(b.element); return b; };
    this._newBtn = mkBtn(trs('New'), () => this._createNew()).element;
    mkBtn(trs('Open'), () => this._openSelected());
    mkBtn(trs('Delete'), () => this._deleteSelected());
    mkBtn(trs('Report'), () => this._showRegister());
    mkBtn(trs('Close'), () => this._dialog.hide()).setFKey('Esc');
  }

  // Реестр изделий (Short — список, Full — с составом каждого), PForm2.
  _showRegister() {
    const dlg = new ui.Dialog(trs('Products Register'));
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('300px');
    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:12px;padding:14px';

    const modeRb = new ui.RadioButton();
    modeRb.setOptions([{ value: 'totals', label: trs('Totals only') }, { value: 'short', label: trs('Short') }, { value: 'full', label: trs('Full (with components)') }]);
    modeRb.setValue('short');
    body.appendChild(modeRb.element);
    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    const btnPrint = new ui.Button(trs('Print'), () => {
      openReport(`reports/products_register/products_register.php?mode=${modeRb.getValue()}`);
      dlg.hide();
    });
    btnPrint.setType('primary');
    footer.appendChild(btnPrint.element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
  }

  async _loadAssemblies() {
    const r = await apiPost('get_assemblies', {});
    this._assemblies = r.success ? r.data : [];
    this._grid.setRows(this._assemblies);
  }

  _createNew() {
    import('./ReferenceDialogDynamic.js').then(({ ReferenceDialogDynamic }) => {
      const dlg = new ReferenceDialogDynamic('sprim', trs('Select Product'), 'sprim', async (rec) => {
        const r = await apiPost('add_assembly', { kd_im: rec.kd_im, km_iz: rec.kd_st || rec.im_tb || '' });
        if (r.success) {
          await this._loadAssemblies();
          const asm = this._assemblies.find(a => a.nm_zp === r.nm_zp) || { nm_zp: r.nm_zp, im_iz: rec.im_tb };
          new ComponentBuilder(asm, () => this._loadAssemblies()).show();
        } else {
          ui.Dialog.alert(trs('Error'), r.error || 'Failed');
        }
      });
      dlg.show().then(() => {
        // Dialog.hide() не возвращает фокус сам — без этого после выбора
        // товара (или закрытия без выбора) снова нужна мышь.
        dlg.dialog.on('close', () => this._newBtn?.focus());
      });
    });
  }

  _openSelected() {
    const idx = this._grid.currentRow;
    if (idx < 0) { ui.Dialog.alert(trs('Products'), trs('Select a product')); return; }
    new ComponentBuilder(this._assemblies[idx], () => this._loadAssemblies()).show();
  }

  _deleteSelected() {
    const idx = this._grid.currentRow;
    if (idx < 0) { ui.Dialog.alert(trs('Products'), trs('Select a product')); return; }
    const asm = this._assemblies[idx];
    ui.Dialog.confirm(`${trs('Delete product')} "${asm.im_iz}"? ${trs('All components will be removed.')}`, async () => {
      const r = await apiPost('delete_assembly', { nm_zp: asm.nm_zp });
      if (r.success) await this._loadAssemblies();
      else ui.Dialog.alert(trs('Error'), r.error || 'Failed');
    });
  }

  async show() {
    this._dialog.show();
    await this._loadAssemblies();
    return this;
  }
}

// ═══════════════════════════════ Редактор компонентов изделия ═══════════════════════════════

class ComponentBuilder {
  constructor(assembly, onDone) {
    this._assembly = assembly;
    this._onDone = onDone;
    this._components = [];
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(`${trs('Product')}: ${this._assembly.im_iz || this._assembly.km_iz || ''}`);
    this._dialog.setWidth('672px');
    this._dialog.setHeight(Math.floor(window.innerHeight * 0.8) + 'px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── Toolbar — все действия под одним Options▾ ──
    const bar = document.createElement('div');
    bar.style.cssText = 'display:flex;align-items:center;gap:8px;padding:8px 12px;background:var(--bg-info-subtle);border-bottom:1px solid var(--border-info-subtle);flex-shrink:0';

    const optionsMenu = new ui.DropdownMenu(trs('Options'));
    optionsMenu.addItem(trs('Add Item'), () => this._addItem());
    optionsMenu.addItem(trs('Delete Selected'), () => this._deleteSelected());
    optionsMenu.addItem(trs('Batch Size'), () => this._editBatchSize());
    optionsMenu.addItem(trs('Calculate Cost'), () => this._calculate());
    optionsMenu.addItem(trs('Print'), () => openReport(`reports/product_bom/product_bom.php?nm_zp=${this._assembly.nm_zp}`));
    bar.appendChild(optionsMenu.element);

    wrap.appendChild(bar);

    this._infoBar = document.createElement('div');
    this._infoBar.style.cssText = 'padding:8px 12px;background:var(--bg-panel);border-bottom:1px solid var(--border-color);font-size:13px;flex-shrink:0';
    this._renderInfo();
    wrap.appendChild(this._infoBar);

    // ── Grid ──
    this._grid = new ui.Grid();
    this._grid.setProperty('multiSelect', true);
    this._grid.setProperty('highlightRow', true);
    this._grid.setProperty('sortable', true);
    this._grid.setProperty('editable', true);
    this._grid.setEditableColumn('kl_iz', true);
    this._grid.setHeaders([
      { key: 'nm_im',     label: trs('Component'),  width: '260px', sortable: true },
      { key: 'kd_st',     label: trs('Part #'),     width: '90px', sortable: true },
      { key: 'kl_iz',     label: trs('Qty'),        width: '80px', align: 'center', formatter: v => fmtNum(v, 0) },
      { key: 'st_izs',    label: trs('Unit Price'), width: '90px', align: 'center', formatter: v => fmtNum(v, 2) },
      { key: 'line_cost', label: trs('Cost'),       width: '90px', align: 'center', formatter: v => fmtNum(v, 2) },
    ]);
    this._grid.on('celledit', (e) => this._onQtyEdit(e));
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
    mkBtn(trs('Close'), () => { this._dialog.hide(); if (typeof this._onDone === 'function') this._onDone(); }).setFKey('Esc');
  }

  _renderInfo() {
    const batch = parseFloat(this._assembly.kl_bl) || 1;
    const batchNote = batch > 1 ? ` &nbsp; ${esc(trs('Recipe batch'))}: <b>${fmtNum(batch, 2)}</b> ${esc(trs('units'))}` : '';
    this._infoBar.innerHTML = `<b>${esc(this._assembly.im_iz || '—')}</b> &nbsp; ${esc(trs('Cost'))}: <b>${fmtNum(this._assembly.sb_izs, 2)}</b>${batchNote}`;
  }

  // Размер партии рецепта (kl_bl) — сколько единиц/порций даёт рецепт как он
  // записан у технолога (например "рецепт на 10 порций"). Компоненты в гриде
  // всегда хранятся "на 1 единицу" (kl_iz) — это поле нужно только для
  // удобства ввода в Add Item (см. _addItem), само по себе не меняет
  // себестоимость/списание.
  _editBatchSize() {
    const dlg = new ui.Dialog(trs('Batch Size'));
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('340px');
    const body = document.createElement('div');
    body.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:12px';

    const lbl = new ui.Label(trs('This recipe is written for how many units/portions:'));
    const input = new ui.Input('number', '1');
    input.setValue(String(parseFloat(this._assembly.kl_bl) || 1));

    body.appendChild(lbl.element);
    body.appendChild(input.element);
    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Save'), async () => {
      const kl_bl = parseFloat(input.getValue()) || 1;
      const r = await apiPost('update_assembly_batch', { nm_zp: this._assembly.nm_zp, kl_bl });
      dlg.hide();
      if (r.success) { this._assembly.kl_bl = kl_bl; this._renderInfo(); }
      else ui.Dialog.alert(trs('Error'), r.error || 'Failed');
    }).element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
  }

  async _load() {
    const r = await apiPost('get_assembly_components', { nm_zpi: this._assembly.nm_zp });
    this._components = (r.success ? r.data : []).map(c => ({
      ...c,
      line_cost: parseFloat(c.kl_iz || 0) * parseFloat(c.st_izs || 0),
    }));
    this._grid.setRows(this._components);
    const total = this._components.reduce((s, c) => s + c.line_cost, 0);
    this._status.element.textContent = `${trs('Components')}: ${this._components.length} | ${trs('Cost')}: ${fmtNum(total, 2)}`;
  }

  async _onQtyEdit(e) {
    if (e.column !== 'kl_iz') return;
    const comp = e.row;   // объект строки, не индекс (A3-02)
    if (!comp) return;
    await apiPost('update_assembly_component', { nm_zp: comp.nm_zp, kl_iz: parseFloat(e.value) || 0 });
    await this._load();
  }

  // Ввод количества — как в реальном рецепте: если у изделия задан размер
  // партии (kl_bl > 1), пользователь вводит "сколько нужно на всю партию"
  // (как в тех.карте у технолога), а kl_iz (на 1 единицу) считаем сами.
  async _addItem() {
    const batch = parseFloat(this._assembly.kl_bl) || 1;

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

    const qtyLbl = new ui.Label(batch > 1
      ? `${trs('Qty for the whole batch')} (${trs('makes')} ${fmtNum(batch, 2)} ${trs('units')}):`
      : trs('Qty per unit:'));
    const qtyInput = new ui.Input('number', '0');

    let selected = null;
    combo.on('change', ({ value, label, option }) => { selected = { kd_im: value, im_tb: label, kd_st: option?.kd_st || '' }; });

    body.appendChild(combo.element);
    body.appendChild(qtyLbl.element);
    body.appendChild(qtyInput.element);
    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Add'), async () => {
      if (!selected) { ui.Dialog.alert(trs('Error'), trs('Select an item')); return; }
      const qty = parseFloat(qtyInput.getValue()) || 0;
      if (qty <= 0) { ui.Dialog.alert(trs('Error'), trs('Enter a quantity')); return; }
      const kl_iz = qty / batch;
      const addRes = await apiPost('add_assembly_component', {
        nm_zpi: this._assembly.nm_zp, kd_im: selected.kd_im, kd_st: selected.kd_st || '', kl_iz,
      });
      dlg.hide();
      if (addRes.success) await this._load();
      else ui.Dialog.alert(trs('Error'), addRes.error || 'Failed');
    }).element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
  }

  _deleteSelected() {
    const selected = this._grid.selectedRows || [];
    if (!selected.length) { ui.Dialog.alert(trs('Product'), trs('Select rows to delete')); return; }
    ui.Dialog.confirm(`${trs('Delete')} ${selected.length} ${trs('components')}?`, async () => {
      for (const comp of selected) await apiPost('delete_assembly_component', { nm_zp: comp.nm_zp });
      await this._load();
    });
  }

  async _calculate() {
    const r = await apiPost('calculate_assembly_cost', { nm_zpi: this._assembly.nm_zp, nm_sk: this._assembly.nm_sk || 0 });
    if (!r.success) { ui.Dialog.alert(trs('Error'), r.error || 'Failed'); return; }
    this._assembly.sb_izs = r.cost;
    this._renderInfo();
    await this._load();
  }

  async show() {
    this._dialog.show();
    await this._load();
    return this;
  }
}
