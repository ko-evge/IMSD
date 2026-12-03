/**
 * QueryBuilderDialog — визуальный конструктор запросов (sprzp).
 *
 * Пользователь НЕ видит AND/OR/скобки. Вместо этого:
 *   - Каждое поле = отдельная группа с тегами-чипами
 *   - Внутри группы: OR (любой из выбранных)
 *   - Между группами: AND (все условия одновременно)
 *   - Живой счётчик "Найдено: N документов"
 *
 * [430] Query Builder
 */

import * as ui from './UIKit/index.js';
import { apiPost } from './docUtils.js';
import { trs } from './i18n.js';

// Ключи должны совпадать с белым списком на сервере — см. аудит 2026-07-23,
// reports/report_query_helper.php::QUERY_FILTER_FIELDS (там же — почему
// это белый список полей, а не свободный SQL с клиента).
const FIELDS = [
  { key: 'kd_ps', label: trs('Companies'),  table: 'sprps',  code: 'kd_ps', name: 'im_ps' },
  { key: 'nm_sk', label: trs('Warehouses'), table: 'sprsk',  code: 'nm_sk', name: 'im_sk' },
  { key: 'kd_im', label: trs('Items'),      table: 'sprim',  code: 'kd_im', name: 'im_tb' },
  { key: 'pr_ch', label: trs('Operations'), table: 'sprchk', code: 'pr_ch', name: 'im_ch' },
  { key: 'kd_tg', label: trs('Groups'),     table: 'sprtg',  code: 'kd_tg', name: 'im_tg' },
];

export class QueryBuilderDialog {
  constructor() {
    this._queries = [];
    this._groups = {};  // key → [{code, name}]
    FIELDS.forEach(f => this._groups[f.key] = []);
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(trs('[430] Query Builder'));
    this._dialog.setWidth('700px');
    this._dialog.setHeight('600px');
    this._dialog.setProperty('autoFocus', false);

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    this._tabs = new ui.Tabs();

    // ── Tab 1: Saved ──
    this._listGrid = new ui.Grid();
    this._listGrid.setProperty('hideToolbar', true);
    this._listGrid.setProperty('highlightRow', true);
    this._listGrid.setHeaders([
      { key: 'im_zp', label: trs('Query Name'), width: '200px' },
      { key: 'op_zp', label: trs('Description'), width: '430px' },
    ]);
    this._listGrid.on('rowDoubleClick', () => this._onLoadQuery());

    // ── Tab 2: Builder ──
    this._builderArea = document.createElement('div');
    this._builderArea.style.cssText = 'padding:12px;display:flex;flex-direction:column;gap:0;overflow-y:auto;flex:1';
    this._buildBuilderUI();

    this._tabs.addTab('list', 'Saved Queries', this._listGrid.element, true);
    this._tabs.addTab('build', 'Build Query', this._builderArea);
    this._tabs.element.style.cssText = 'flex:1;display:flex;flex-direction:column;min-height:0';
    wrap.appendChild(this._tabs.element);

    this._dialog.setContent(wrap);

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('New'), () => { this._clearBuilder(); this._tabs.activateTab('build'); }).element);
    footer.appendChild(new ui.Button(trs('Load'), () => this._onLoadQuery()).element);
    footer.appendChild(new ui.Button(trs('Delete'), () => this._onDelete()).element);
    footer.appendChild(new ui.Button(trs('Close'), () => this._dialog.hide()).element);
  }

  _buildBuilderUI() {
    const area = this._builderArea;
    area.innerHTML = '';

    // Name
    const nameRow = document.createElement('div');
    nameRow.style.cssText = 'display:flex;align-items:center;gap:8px;margin-bottom:12px';
    const nameLbl = document.createElement('span');
    nameLbl.style.cssText = 'font-size:13px;font-weight:bold;color:var(--text-primary)';
    nameLbl.textContent = trs('Query name:');
    this._nameInput = new ui.Input('text', 'e.g. Region 1, VIP clients...');
    this._nameInput.element.style.flex = '1';
    nameRow.appendChild(nameLbl);
    nameRow.appendChild(this._nameInput.element);
    area.appendChild(nameRow);

    // ── Field groups ──
    this._chipAreas = {};
    FIELDS.forEach(field => {
      const section = document.createElement('div');
      section.style.cssText = 'margin-bottom:10px;border:1px solid var(--border-color);border-radius:var(--shape-box, 6px);padding:10px;background:var(--bg-panel)';

      // Header: label + Add button
      const hdr = document.createElement('div');
      hdr.style.cssText = 'display:flex;justify-content:space-between;align-items:center;margin-bottom:6px';

      const title = document.createElement('span');
      title.style.cssText = 'font-size:13px;font-weight:bold;color:var(--primary-color)';
      title.textContent = trs('Include {label}:').replace('{label}', field.label);

      const addBtn = document.createElement('button');
      addBtn.textContent = trs('+ Add');
      addBtn.style.cssText = 'background:var(--primary-color);color:#fff;border:none;border-radius:var(--btn-radius);padding:3px 10px;font-size:11px;cursor:pointer';
      addBtn.onclick = () => this._addValue(field);

      hdr.appendChild(title);
      hdr.appendChild(addBtn);
      section.appendChild(hdr);

      // Chips area
      const chips = document.createElement('div');
      chips.style.cssText = 'display:flex;flex-wrap:wrap;gap:6px;min-height:28px';
      chips.innerHTML = '<span style="color:var(--text-disabled);font-size:11px;padding:4px">All (no filter)</span>';
      this._chipAreas[field.key] = chips;
      section.appendChild(chips);

      // Explanation
      const explain = document.createElement('div');
      explain.style.cssText = 'font-size:11px;color:var(--text-muted);margin-top:4px';
      explain.className = 'qb-explain-' + field.key;
      section.appendChild(explain);

      area.appendChild(section);
    });

    // ── Live counter ──
    this._counterEl = document.createElement('div');
    this._counterEl.style.cssText = 'padding:10px;background:var(--bg-info-subtle);border:1px solid var(--border-info-subtle);border-radius:var(--shape-box, 6px);font-size:14px;font-weight:bold;text-align:center;margin-top:8px';
    this._counterEl.textContent = trs('Add filters to see results');
    area.appendChild(this._counterEl);

    // ── Save ──
    const saveRow = document.createElement('div');
    saveRow.style.cssText = 'margin-top:10px;text-align:right';
    const saveBtn = document.createElement('button');
    saveBtn.textContent = trs('Save Query');
    saveBtn.style.cssText = 'background:var(--success-color);color:#fff;border:none;border-radius:var(--btn-radius);padding:8px 20px;font-size:13px;cursor:pointer;font-weight:bold';
    saveBtn.onclick = () => this._onSave();
    saveRow.appendChild(saveBtn);
    area.appendChild(saveRow);
  }

  _addValue(field) {
    import('./SeekDialog.js').then(({ SeekDialog }) => {
      new SeekDialog(field.table, field.code, field.name, trs('Select {label}').replace('{label}', field.label)).show((code, name) => {
        if (this._groups[field.key].find(v => String(v.code) === String(code))) return;
        this._groups[field.key].push({ code: String(code), name: name || String(code) });
        this._renderChips(field.key);
        this._updateCounter();
      });
    });
  }

  _renderChips(key) {
    const chips = this._chipAreas[key];
    const values = this._groups[key];

    if (!values.length) {
      chips.innerHTML = '<span style="color:var(--text-disabled);font-size:11px;padding:4px">All (no filter)</span>';
      return;
    }

    chips.innerHTML = '';
    values.forEach((v, i) => {
      const chip = document.createElement('span');
      chip.style.cssText = 'display:inline-flex;align-items:center;gap:4px;background:var(--bg-info-subtle);border:1px solid var(--border-info-subtle);border-radius:12px;padding:2px 8px 2px 10px;font-size:12px;color:var(--primary-active)';
      chip.textContent = v.name;

      const del = document.createElement('span');
      del.textContent = '✕';
      del.style.cssText = 'cursor:pointer;color:var(--text-muted);font-size:10px;margin-left:2px';
      del.onclick = () => { values.splice(i, 1); this._renderChips(key); this._updateCounter(); };
      chip.appendChild(del);

      chips.appendChild(chip);
    });

    // Explanation
    const explain = this._builderArea.querySelector('.qb-explain-' + key);
    if (explain) {
      const field = FIELDS.find(f => f.key === key);
      if (values.length === 1) {
        explain.textContent = trs('→ Only where {field} is "{value}"')
          .replace('{field}', field.label.toLowerCase()).replace('{value}', values[0].name);
      } else {
        explain.textContent = trs('→ Where {field} is any of: {values}')
          .replace('{field}', field.label.toLowerCase()).replace('{values}', values.map(v => v.name).join(', '));
      }
    }
  }

  async _updateCounter() {
    const filters = this._buildFilters();
    if (!Object.keys(filters).length) {
      this._counterEl.textContent = trs('Add filters to see results');
      this._counterEl.style.background = 'var(--bg-info-subtle)';
      return;
    }

    try {
      const r = await apiPost('count_query_results', { filters });
      if (r.success) {
        const n = r.count;
        this._counterEl.textContent = (n === 1 ? trs('Found: {n} document') : trs('Found: {n} documents')).replace('{n}', n);
        this._counterEl.style.background = n > 0 ? 'var(--bg-success-subtle)' : 'var(--bg-error-subtle)';
      }
    } catch {
      this._counterEl.textContent = trs('Cannot count');
    }
  }

  // Структура {field: [codes...]}, не SQL-текст — сервер сам строит
  // параметризованный запрос по белому списку полей (см. аудит 2026-07-23,
  // reports/report_query_helper.php). Раньше здесь собирался готовый SQL-
  // фрагмент и отправлялся текстом — SQL-инъекция при подмене запроса.
  _buildFilters() {
    const filters = {};
    FIELDS.forEach(field => {
      const values = this._groups[field.key];
      if (!values.length) return;
      filters[field.key] = values.map(v => v.code);
    });
    return filters;
  }

  _buildDescription() {
    const parts = [];
    FIELDS.forEach(field => {
      const values = this._groups[field.key];
      if (!values.length) return;
      if (values.length === 1) {
        parts.push(`${field.label}: ${values[0].name}`);
      } else {
        parts.push(`${field.label}: ${values.map(v => v.name).join(', ')}`);
      }
    });
    return parts.join(' | ');
  }

  async _onSave() {
    const name = this._nameInput.getValue().trim();
    if (!name) { ui.Dialog.alert(trs('Query'), trs('Enter a query name')); return; }
    const filters = this._buildFilters();
    if (!Object.keys(filters).length) { ui.Dialog.alert(trs('Query'), trs('Add at least one filter')); return; }
    const desc = this._buildDescription();

    try {
      const r = await apiPost('save_query', { im_zp: name, tx_zp: JSON.stringify(filters), op_zp: desc });
      if (r.success) {
        ui.Dialog.alert(trs('Saved'), `Query "${name}" saved`);
        this._clearBuilder();
        this._tabs.activateTab('list');
        await this._loadQueries();
      } else {
        ui.Dialog.alert(trs('Error'), r.error);
      }
    } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
  }

  _clearBuilder() {
    FIELDS.forEach(f => this._groups[f.key] = []);
    this._nameInput?.setValue('');
    FIELDS.forEach(f => this._renderChips(f.key));
    if (this._counterEl) {
      this._counterEl.textContent = trs('Add filters to see results');
      this._counterEl.style.background = 'var(--bg-info-subtle)';
    }
    // Clear explanations
    FIELDS.forEach(f => {
      const el = this._builderArea.querySelector('.qb-explain-' + f.key);
      if (el) el.textContent = '';
    });
  }

  async _onLoadQuery() {
    const idx = this._listGrid.currentRow;
    if (idx < 0) return;
    const q = this._queries[idx];

    // Parse saved query back into groups (best effort from op_zp)
    this._clearBuilder();
    this._nameInput.setValue(q.im_zp || '');
    this._tabs.activateTab('build');
    // Can't fully reconstruct chips from SQL, show description
    this._counterEl.textContent = trs('Loaded: "{name}". Edit and re-save if needed.').replace('{name}', q.im_zp);
    this._counterEl.style.background = 'var(--bg-warning-subtle)';
  }

  async _onDelete() {
    const idx = this._listGrid.currentRow;
    if (idx < 0) { ui.Dialog.alert(trs('Delete'), trs('Select a query')); return; }
    const q = this._queries[idx];
    ui.Dialog.confirm(trs('Delete query "{name}"?').replace('{name}', q.im_zp), async () => {
      await apiPost('delete_query', { kd_zp: q.kd_zp });
      await this._loadQueries();
    });
  }

  async _loadQueries() {
    try {
      const r = await apiPost('get_queries', {});
      this._queries = r.success ? r.data : [];
      this._listGrid.setRows(this._queries);
    } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
  }

  async show() {
    this._dialog.show();
    await this._loadQueries();
    return this;
  }
}
