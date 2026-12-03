/**
 * ReportManagerDialog — управление реестром отчётов (sysprn + sysprn_params).
 * Подключается в Tools → Report Designer.
 */

import * as ui from './UIKit/index.js';
import { apiCall } from './api.js';
import { trs } from './i18n.js';

const TYPE_LABELS = { 2: 'Register', 3: 'Report', 5: 'Inquiry', 10: 'Document' };
const DOK_LABELS  = { 0: 'All', 1: 'Receiving', 2: 'Shipping', 3: 'Cash/Bank', 4: 'Order', 5: 'Sales', 7: 'Workshop', 9: 'Discount' };

export class ReportManagerDialog {
  constructor() {
    this._reports = [];
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(trs('[410] Report Manager'));
    this._dialog.setWidth('750px');
    this._dialog.setHeight('500px');

    this._grid = new ui.Grid();
    this._grid.setProperty('multiSelect', false);
    this._grid.setProperty('filterable', false);
    this._grid.setProperty('hideToolbar', true);
    this._grid.setHeaders([
      { key: 'kd_prn',    label: trs('Code'),   width: '60px' },
      { key: 'type_label',label: trs('Type'),   width: '80px' },
      { key: 'im_prn',    label: trs('Name'), nowrap: true },
      { key: 'dok_label',  label: trs('Doc Type'), width: '90px' },
      { key: 'php_path',  label: trs('Path'),   width: '200px' },
    ]);
    this._grid.element.style.height = '380px';

    this._dialog.setContent(this._grid.element);

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';

    const addBtn = new ui.Button(trs('Add'), () => this._onAdd());
    const editBtn = new ui.Button(trs('Edit'), () => this._onEdit());
    const paramsBtn = new ui.Button(trs('Params'), () => this._onParams());
    const delBtn = new ui.Button(trs('Delete'), () => this._onDelete());
    const closeBtn = new ui.Button(trs('Close'), () => this._dialog.hide());
    closeBtn.setFKey('Esc');

    footer.append(addBtn.element, editBtn.element, paramsBtn.element, delBtn.element, closeBtn.element);

    this._grid.on('rowDoubleClick', () => this._onEdit());
  }

  _selected() {
    const idx = this._grid.currentRow;
    return idx >= 0 ? this._reports[idx] : null;
  }

  async show() {
    this._dialog.show();
    await this._load();
  }

  async _load() {
    try {
      const r = await apiCall('get_all_reports');
      this._reports = (r.data || []).map(rep => ({
        ...rep,
        type_label: TYPE_LABELS[rep.tp_prn] || rep.tp_prn,
        dok_label:  DOK_LABELS[rep.nm_dok] || rep.nm_dok || 'All',
      }));
    } catch { this._reports = []; }
    this._grid.setRows(this._reports);
  }

  _onAdd() {
    this._showForm(null, async (data) => {
      await apiCall('insert_report', data);
      await this._load();
    });
  }

  _onEdit() {
    const rep = this._selected();
    if (!rep) { ui.Dialog.alert(trs('Edit'), trs('Select a report first')); return; }
    this._showForm(rep, async (data) => {
      await apiCall('update_report', { ...data, kd_prn: rep.kd_prn });
      await this._load();
    });
  }

  async _onDelete() {
    const rep = this._selected();
    if (!rep) { ui.Dialog.alert(trs('Delete'), trs('Select a report first')); return; }
    ui.Dialog.confirm(trs('Delete report "{name}" ({code})?').replace('{name}', rep.im_prn).replace('{code}', rep.kd_prn), async () => {
      await apiCall('delete_report', { kd_prn: rep.kd_prn });
      await this._load();
    });
  }

  _showForm(rep, onSave) {
    const dlg = new ui.Dialog(rep ? trs('Edit Report') : trs('New Report'));
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('400px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:10px';

    const mk = (label, val) => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = new ui.Label(label);
      lbl.element.style.cssText = 'min-width:80px;font-size:13px';
      const inp = new ui.Input();
      inp.setValue(val || '');
      inp.element.style.flex = '1';
      row.append(lbl.element, inp.element);
      return { row, inp };
    };

    const mkSel = (label, options, val) => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = new ui.Label(label);
      lbl.element.style.cssText = 'min-width:80px;font-size:13px';
      const sel = new ui.Select();
      sel.setOptions(options);
      sel.setValue(String(val ?? ''));
      sel.element.style.flex = '1';
      row.append(lbl.element, sel.element);
      return { row, sel };
    };

    const fCode = mk(trs('Code'), rep?.kd_prn);
    if (rep) { fCode.inp.element.readOnly = true; fCode.inp.element.style.background = 'var(--bg-panel)'; }
    const fName = mk(trs('Name'), rep?.im_prn);
    const fName2 = mk(trs('Name (RU)'), rep?.im_prn2);
    const fPath = mk(trs('PHP Path'), rep?.php_path);
    const fType = mkSel('Type', [
      { value: '2', label: trs('Register') }, { value: '3', label: trs('Report') },
      { value: '5', label: trs('Inquiry') }, { value: '10', label: trs('Document') },
    ], rep?.tp_prn ?? 10);
    const fDok = mkSel('Doc Type', [
      { value: '0', label: trs('All') }, { value: '1', label: trs('Receiving') },
      { value: '2', label: trs('Shipping') }, { value: '3', label: trs('Cash/Bank') },
      { value: '4', label: trs('Order') }, { value: '5', label: trs('Sales') },
      { value: '7', label: trs('Workshop') }, { value: '9', label: trs('Discount') },
    ], rep?.nm_dok ?? 0);

    wrap.append(fCode.row, fName.row, fName2.row, fType.row, fDok.row, fPath.row);
    dlg.setContent(wrap);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    const saveBtn = new ui.Button(trs('Save'), async () => {
      const code = parseInt(fCode.inp.getValue(), 10);
      if (!code) { ui.Dialog.alert(trs('Error'), trs('Code is required')); return; }
      await onSave({
        kd_prn: code,
        im_prn: fName.inp.getValue(),
        im_prn2: fName2.inp.getValue(),
        tp_prn: parseInt(fType.sel.getValue(), 10),
        nm_dok: parseInt(fDok.sel.getValue(), 10),
        php_path: fPath.inp.getValue(),
      });
      dlg.hide();
    });
    saveBtn.setType('primary');
    const cancelBtn = new ui.Button(trs('Cancel'), () => dlg.hide());
    footer.append(saveBtn.element, cancelBtn.element);
    dlg.show();
  }

  async _onParams() {
    const rep = this._selected();
    if (!rep) { ui.Dialog.alert(trs('Params'), trs('Select a report first')); return; }

    let params = [];
    try {
      const r = await apiCall('get_report_params', { kd_prn: rep.kd_prn });
      params = r.data || [];
    } catch {}

    const dlg = new ui.Dialog(`${trs('Params')}: ${rep.im_prn}`);
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('980px');
    dlg.setHeight('560px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'padding:12px;display:flex;flex-direction:column;gap:0;overflow-y:auto;height:100%';

    // Подсказка
    const hint = document.createElement('div');
    hint.style.cssText = 'font-size:11px;color:var(--text-muted);margin-bottom:6px;line-height:1.5';
    hint.innerHTML = '<b>combo</b> — reference lookup (fill in Ref Table/Code/Name, e.g. sprsk / nm_sk / im_sk) &nbsp; '
      + '<b>radio</b> — fill in Options JSON: [{"v":"val","l":"Label"}] &nbsp; '
      + '<b>Req</b> — required field, printing is blocked until it is filled in';
    wrap.appendChild(hint);

    // Заголовки колонок — тот же grid-template, что и у строк, чтобы подписи не разъезжались.
    const COLS = '90px 110px 90px 90px 70px 70px 70px 90px 40px 24px';
    const headerRow = document.createElement('div');
    headerRow.style.cssText = `display:grid;grid-template-columns:${COLS};gap:4px;font-size:10px;font-weight:600;color:var(--text-muted);text-transform:uppercase;padding:2px 0;border-bottom:2px solid var(--border-color);margin-bottom:2px`;
    ['Key','Label','Type','Group','Ref Table','Ref Code','Ref Name','Default / Options','Req',''].forEach(t => {
      const c = document.createElement('div'); c.textContent = t; headerRow.appendChild(c);
    });
    wrap.appendChild(headerRow);

    const rowsWrap = document.createElement('div');
    wrap.appendChild(rowsWrap);

    const rows = [];
    const GROUPS = ['period', 'completeness', 'filters', 'options'];
    const TYPES  = ['text', 'number', 'date', 'checkbox', 'radio', 'combo'];

    const addParamRow = (p) => {
      const row = document.createElement('div');
      row.style.cssText = `display:grid;grid-template-columns:${COLS};gap:4px;align-items:center;font-size:12px;border-bottom:1px solid var(--border-color);padding:4px 0`;

      const mkI = (v, ph) => {
        const inp = new ui.Input();
        inp.setValue(v || '');
        inp.element.placeholder = ph || '';
        inp.element.style.cssText = 'width:100%;font-size:12px';
        return inp;
      };
      const mkSel = (options, val) => {
        const sel = document.createElement('select');
        sel.style.cssText = 'width:100%;padding:2px;font-size:12px;border:1px solid var(--border-color);border-radius:var(--shape-field, 3px)';
        options.forEach(t => {
          const o = document.createElement('option'); o.value = t; o.textContent = t;
          if (t === val) o.selected = true;
          sel.appendChild(o);
        });
        return sel;
      };

      const key     = mkI(p?.param_key, 'kd_prs');
      const label   = mkI(p?.label, 'Warehouse');
      const type    = mkSel(TYPES, p?.param_type || 'text');
      const group   = mkSel(GROUPS, p?.param_group || 'filters');
      const refTable = mkI(p?.ref_table, 'sprsk');
      const refCode  = mkI(p?.ref_code, 'nm_sk');
      const refName  = mkI(p?.ref_name, 'im_sk');
      // default_val и options делят одну ячейку — оба редко нужны одновременно
      // (options только для radio, default — для остальных типов).
      const defOpt = mkI(
        p?.options ? JSON.stringify(p.options) : (p?.default_val ?? ''),
        'default or [{"v":"a","l":"A"}]'
      );
      const required = document.createElement('input');
      required.type = 'checkbox';
      required.checked = !!p?.required;
      required.style.cssText = 'justify-self:center';

      const delBtn = document.createElement('button');
      delBtn.textContent = '✕';
      delBtn.type = 'button';
      delBtn.style.cssText = 'padding:2px 6px;cursor:pointer;border:1px solid var(--border-color);border-radius:var(--btn-radius);background:var(--bg-panel);color:var(--error-color)';
      delBtn.onclick = () => { row.remove(); const idx = rows.indexOf(entry); if (idx >= 0) rows.splice(idx, 1); };

      row.append(key.element, label.element, type, group, refTable.element, refCode.element, refName.element, defOpt.element, required, delBtn);
      rowsWrap.appendChild(row);

      const entry = { key, label, type, group, refTable, refCode, refName, defOpt, required };
      rows.push(entry);
    };

    params.forEach(p => addParamRow(p));

    const addBtn = document.createElement('button');
    addBtn.type = 'button';
    addBtn.textContent = trs('+ Add Parameter');
    addBtn.style.cssText = 'padding:4px 10px;cursor:pointer;border:1px solid var(--primary-color);border-radius:var(--btn-radius);background:var(--bg-info-subtle);color:var(--primary-color);font-size:12px;align-self:flex-start;margin-top:8px';
    addBtn.onclick = () => addParamRow(null);
    wrap.appendChild(addBtn);

    dlg.setContent(wrap);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    const saveBtn = new ui.Button(trs('Save'), async () => {
      // options JSON распознаём по ведущему '[' — иначе трактуем поле как default_val.
      const data = [];
      for (const r of rows) {
        const key = r.key.getValue().trim();
        if (!key) continue; // пустые строки (не заполненный "+ Add Parameter") не сохраняем
        const raw = r.defOpt.getValue().trim();
        let options, default_val = null;
        if (raw.startsWith('[')) {
          try { options = JSON.parse(raw); }
          catch { ui.Dialog.alert(trs('Error'), trs('Invalid options JSON for "{key}"').replace('{key}', key)); throw new Error('invalid json'); }
        } else if (raw) {
          default_val = raw;
        }
        data.push({
          param_key: key,
          label: r.label.getValue(),
          param_type: r.type.value,
          param_group: r.group.value,
          ref_table: r.refTable.getValue().trim() || undefined,
          ref_code: r.refCode.getValue().trim() || undefined,
          ref_name: r.refName.getValue().trim() || undefined,
          default_val,
          options,
          required: r.required.checked,
        });
      }
      await apiCall('save_report_params', { kd_prn: rep.kd_prn, params: data });
      dlg.hide();
    });
    saveBtn.setType('primary');
    const cancelBtn = new ui.Button(trs('Cancel'), () => dlg.hide());
    footer.append(saveBtn.element, cancelBtn.element);
    dlg.show();
  }
}
