/**
 * EventLogDialog — журнал событий + правила отслеживания (FmEventLog + sprev).
 *
 * Две вкладки:
 *   Events — журнал ms_eve (результаты проверок)
 *   Rules  — правила sprev (что отслеживать, как часто)
 *
 * Кнопка "Check Now" — запускает ObrEvent (проверку всех активных правил).
 *
 * [580] EventLogDialog
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum, localToday } from './docUtils.js';
import { trs } from './i18n.js';

export class EventLogDialog {
  constructor() {
    this._events = [];
    this._rules = [];
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(trs('[580] Event Log'));
    this._dialog.setWidth(Math.floor(window.innerWidth * 0.85) + 'px');
    this._dialog.setHeight(Math.floor(window.innerHeight * 0.8) + 'px');
    this._dialog.setProperty('autoFocus', false);

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── Tabs ──
    this._tabs = new ui.Tabs();

    // Events grid
    this._evGrid = new ui.Grid();
    this._evGrid.setProperty('hideToolbar', false);
    this._evGrid.setProperty('highlightRow', true);
    this._evGrid.setProperty('sortable', true);
    this._evGrid.setHeaders([
      { key: 'dt_ev',   label: trs('Date'),      width: '90px',  sortable: true },
      { key: 'nm_im',   label: trs('Item'),      width: '180px', sortable: true },
      { key: 'ps_name', label: trs('Company'),   width: '140px' },
      { key: 'op_name', label: trs('Operation'), width: '110px' },
      { key: 'nm_zak',  label: trs('Order #'),   width: '80px' },
      { key: 'kl_op',   label: trs('Expected'),  width: '70px',  align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'kl_ev',   label: trs('Actual'),    width: '70px',  align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'st_ev',   label: trs('Status'),    width: '60px',  formatter: v => v == 0 ? '⏳ Open' : '✅ Done' },
    ]);
    this._evGrid.setRowStyle(row => row.st_ev == 0 ? { background: 'var(--bg-warning-subtle)' } : {});

    // Rules grid
    this._rulesGrid = new ui.Grid();
    this._rulesGrid.setProperty('hideToolbar', true);
    this._rulesGrid.setProperty('highlightRow', true);
    this._rulesGrid.setHeaders([
      { key: 'ps_name', label: trs('Company'),   width: '140px' },
      { key: 'nm_im',   label: trs('Item'),      width: '150px' },
      { key: 'sk_name', label: trs('Warehouse'), width: '110px' },
      { key: 'op_name', label: trs('Operation'), width: '110px' },
      { key: 'kl_op',   label: trs('Threshold'), width: '80px', align: 'right', formatter: v => v > 0 ? fmtNum(v, 0) : '' },
      { key: 'pe_ev',   label: trs('Period'),    width: '90px' },
      { key: 'dt_ev',   label: trs('Next Check'),width: '90px' },
      { key: 'dt_st',   label: trs('Start'),     width: '90px' },
      { key: 'dt_en',   label: trs('End'),       width: '90px' },
      { key: 'st_ev',   label: trs('Active'),    width: '60px', formatter: v => v == 1 ? '✅' : '—' },
    ]);

    this._tabs.addTab('events', 'Events', this._evGrid.element, true);
    this._tabs.addTab('rules',  'Rules',  this._rulesGrid.element);
    this._tabs.element.style.cssText = 'flex:1;display:flex;flex-direction:column;min-height:0';

    wrap.appendChild(this._tabs.element);

    this._status = new ui.Label(trs(''));
    this._status.element.className = 'docs-statusbar';
    wrap.appendChild(this._status.element);

    this._dialog.setContent(wrap);

    // ── Footer ──
    const footer = this._dialog.getFooter();
    footer.innerHTML = '';

    const checkBtn = new ui.Button(trs('Check Now'), () => this._onCheck());
    checkBtn.setType('primary');
    footer.appendChild(checkBtn.element);

    const addBtn = new ui.Button(trs('Add Rule'), () => this._onAddRule());
    footer.appendChild(addBtn.element);

    // Close — деактивирует правило и закрывает его открытые сообщения на
    // панели алертов главного экрана (единственный способ их закрыть, см.
    // eventMonitor.js — на самой панели кнопки "убрать" больше нет).
    const closeBtn = new ui.Button(trs('Close Rule'), () => this._onCloseRule());
    footer.appendChild(closeBtn.element);

    const delBtn = new ui.Button(trs('Delete Rule'), () => this._onDeleteRule());
    footer.appendChild(delBtn.element);

    const filterMenu = new ui.DropdownMenu(trs('Filter'));
    filterMenu.addItem(trs('All'), () => this._loadEvents());
    filterMenu.addItem(trs('Open only'), () => this._loadEvents({ st_ev: 0 }));
    filterMenu.addItem(trs('---'));
    filterMenu.addItem(trs('By Company'), () => this._filterByRef('sprps', 'kd_ps', 'im_ps', trs('Companies')));
    filterMenu.addItem(trs('By Item'), () => this._filterByRef('sprim', 'kd_im', 'im_tb', trs('Items')));
    footer.appendChild(filterMenu.element);

    footer.appendChild(new ui.Button(trs('Close'), () => this._dialog.hide()).element);
  }

  async _loadEvents(extra = {}) {
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_event_log', extra);
      this._events = r.success ? r.data : [];
      this._evGrid.setRows(this._events);
      const open = this._events.filter(e => e.st_ev == 0).length;
      this._status.element.textContent = trs('Events: {count} ({open} open)').replace('{count}', this._events.length).replace('{open}', open);
    } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
  }

  async _loadRules() {
    try {
      const r = await apiPost('get_event_rules', {});
      this._rules = r.success ? r.data : [];
      this._rulesGrid.setRows(this._rules);
    } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
  }

  async _onCheck() {
    try {
      const r = await apiPost('obr_event', { date: localToday() });
      if (r.success) {
        ui.Dialog.alert(trs('Check Events'), r.message);
        await this._loadEvents();
        await this._loadRules();
      } else {
        ui.Dialog.alert(trs('Error'), r.error);
      }
    } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
  }

  async _onAddRule() {
    const dlg = new ui.Dialog(trs('[581] New Event Rule'));
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('420px');
    dlg.setProperty('autoFocus', false);

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:12px';

    const mkField = (label, type = 'text', value = '') => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = document.createElement('span');
      lbl.style.cssText = 'width:130px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
      lbl.textContent = label;
      const inp = new ui.Input(type, '');
      inp.setValue(value);
      row.appendChild(lbl);
      row.appendChild(inp.element);
      body.appendChild(row);
      return inp;
    };

    // Combo — поиск по имени вместо сырых ID (все опциональны, кроме периода/дат).
    const mkCombo = (label, placeholder) => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = document.createElement('span');
      lbl.style.cssText = 'width:130px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
      lbl.textContent = label;
      const combo = new ui.Combo(placeholder);
      combo.element.style.flex = '1';
      row.appendChild(lbl);
      row.appendChild(combo.element);
      body.appendChild(row);
      return combo;
    };

    const note = document.createElement('div');
    note.style.cssText = 'font-size:11px;color:var(--text-muted);padding:4px 0';
    note.textContent = trs('Period format: W;2;6 (weekly Mon+Fri) or M;1;15 (monthly 1st+15th). Empty = one-time.');
    body.appendChild(note);

    const inpPeriod = mkField(trs('Period'), 'text', 'W;2;6');
    const inpDateSt = mkField(trs('Start Date'), 'date', localToday());
    const inpDateEn = mkField(trs('End Date'), 'date', '2099-12-31');

    const comboCompany = mkCombo(trs('Company'), trs('Search company... (optional)'));
    const comboItem    = mkCombo(trs('Item'), trs('Search item... (optional)'));
    const comboOp      = mkCombo(trs('Operation'), trs('Search operation... (optional)'));
    const inpNmZak      = mkField(trs('Order #'), 'text', '');
    const inpThreshold  = mkField(trs('Min Stock Threshold'), 'number', '');
    // Склад — необязательно. Если не задан, порог проверяется по сумме
    // остатка со всех складов; если задан — только по этому складу (важно,
    // когда расход идёт с конкретного склада, а не откуда угодно, см.
    // обсуждение в obr_event()).
    const comboWarehouse = mkCombo(trs('Warehouse (for threshold)'), trs('Search warehouse... (optional)'));

    let kdPs = 0, kdIm = 0, prCh = 0, nmSk = 0;
    comboCompany.on('change', ({ value }) => { kdPs = parseInt(value) || 0; });
    comboItem.on('change', ({ value }) => { kdIm = parseInt(value) || 0; });
    comboOp.on('change', ({ value }) => { prCh = parseInt(value) || 0; });
    comboWarehouse.on('change', ({ value }) => { nmSk = parseInt(value) || 0; });

    const [companies, items, ops, warehouses] = await Promise.all([
      apiPost('get_reference_data', { table: 'sprps', limit: 5000 }),
      apiPost('get_reference_data', { table: 'sprim', limit: 5000 }),
      apiPost('search_ref', { table: 'sprchk', query: '' }),
      apiPost('search_ref', { table: 'sprsk', query: '' }),
    ]);
    comboCompany.setOptions((companies?.data?.data || companies?.data || []).map(x => ({ value: x.kd_ps, label: x.im_ps || `#${x.kd_ps}` })));
    comboItem.setOptions((items?.data?.data || items?.data || []).map(x => ({ value: x.kd_im, label: x.im_tb || `#${x.kd_im}` })));
    comboOp.setOptions((ops.data || []).map(x => ({ value: x.pr_ch, label: x.im_ch || `#${x.pr_ch}` })));
    comboWarehouse.setOptions((warehouses.data || []).map(x => ({ value: x.nm_sk, label: x.im_sk || `#${x.nm_sk}` })));

    dlg.setContent(body);
    const footer = dlg.getFooter();
    footer.innerHTML = '';
    const okBtn = new ui.Button(trs('Create'), async () => {
      try {
        const r = await apiPost('add_event_rule', {
          pe_ev: inpPeriod.getValue(), dt_st: inpDateSt.getValue(), dt_en: inpDateEn.getValue(),
          kd_ps: kdPs, kd_im: kdIm, pr_ch: prCh, nm_sk: nmSk,
          kl_op: inpThreshold.getValue() || 0,
          nm_zak: inpNmZak.getValue(), pr_ev: inpPeriod.getValue() ? 0 : 1,
        });
        if (r.success) { dlg.hide(); await this._loadRules(); }
        else ui.Dialog.alert(trs('Error'), r.error);
      } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    });
    okBtn.setType('primary');
    footer.appendChild(okBtn.element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
  }

  async _onCloseRule() {
    const idx = this._rulesGrid.currentRow;
    if (idx < 0) { ui.Dialog.alert(trs('Close Rule'), trs('Select a rule on the Rules tab')); return; }
    const rule = this._rules[idx];
    ui.Dialog.confirm(`${trs('Close rule and clear its open alerts')} — "${rule.nm_im || rule.ps_name || '#' + rule.nm_zp}"?`, async () => {
      try {
        const r = await apiPost('close_event_rule', { nm_zp: rule.nm_zp });
        if (r.success) await this._loadRules();
        else ui.Dialog.alert(trs('Error'), r.error);
      } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    });
  }

  async _onDeleteRule() {
    const idx = this._rulesGrid.currentRow;
    if (idx < 0) { ui.Dialog.alert(trs('Delete'), trs('Select a rule on the Rules tab')); return; }
    const rule = this._rules[idx];
    ui.Dialog.confirm(trs('Delete rule #{num}?').replace('{num}', rule.nm_zp), async () => {
      try {
        await apiPost('delete_event_rule', { nm_zp: rule.nm_zp });
        await this._loadRules();
      } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    });
  }

  _filterByRef(table, codeField, nameField, title) {
    import('./SeekDialog.js').then(({ SeekDialog }) => {
      new SeekDialog(table, codeField, nameField, title).show((code) => {
        this._loadEvents({ [codeField]: code });
      });
    });
  }

  async show() {
    this._dialog.show();
    await Promise.all([this._loadEvents(), this._loadRules()]);
    return this;
  }
}
