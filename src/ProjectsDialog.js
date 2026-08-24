/**
 * ProjectsDialog — Projects (F4): «мы заказываем/производим».
 *
 * Справочная подсистема, зеркальная Orders (F3), но строки = ИЗДЕЛИЯ, а не
 * сырые компоненты. ms_prj = шапка проекта (период дат), ms_prjp = строки
 * (изделие, хотим сделать kl_zk, уже сделано kl_sk).
 *
 * Компоненты, нужные для проекта, НЕ хранятся — вычисляются на лету
 * разложением спецификации (spriz/ms_izd) по всем открытым строкам
 * (get_project_components), показываются во вкладке Components.
 *
 * Производство в счёт проекта происходит из формы Workshop (DokStoDialog →
 * кнопка "Project") — там выбирается открытая строка проекта, затем вводится
 * количество; при обработке документа kl_sk увеличивается автоматически,
 * а при полном закрытии позиции/проекта появляется событие в панели событий.
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum } from './docUtils.js';
import { openReport } from './api.js';
import { ReportParamsDialog } from './reports.js';
import { trs } from './i18n.js';

// kd_prn регистрации reports/project_cost_report в sysprn (см. sysprn_params
// для completeness/kd_im) — отчёт вызывается напрямую кнопкой, не через общий
// список F5, поэтому объект отчёта собран здесь руками, а не через get_reports.
const PROJECT_COST_REPORT = { kd_prn: 10059, im_prn: 'Project Cost Report', php_path: 'reports/project_cost_report/project_cost_report.php' };

// ── PrjLineDialog — добавить/редактировать строку проекта ─────────────────
// Выбор изделия — через Combo (фильтр по названию/коду), источник — get_assemblies
// (только товары со спецификацией, иначе разложение компонентов невозможно).

class PrjLineDialog {
  constructor(nmPrj, initial, onSave) {
    this._nmPrj = nmPrj;
    this._init  = initial || null; // null = новая строка
    this._onSave = onSave;
    this._product = initial ? { kd_im: initial.kd_im, im_iz: initial.nm_im, kd_st: initial.kd_st } : null;
  }

  show() {
    const isEdit = !!this._init;
    const dlg = new ui.Dialog(isEdit ? `[522] ${trs('Edit Project Position')}` : `[522] ${trs('New Project Position')}`);
    dlg.setWidth('600px');

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:12px';

    const LBL = 'width:100px;flex-shrink:0;font-size:14px;font-weight:600;color:var(--text-primary);margin:0;';

    const prodRow = document.createElement('div');
    prodRow.style.cssText = 'display:flex;align-items:center;gap:8px';
    const prodLbl = new ui.Label(trs('Product'));
    prodLbl.element.style.cssText = LBL;

    if (isEdit) {
      // Существующую строку проекта изделие не меняем — только показываем.
      const prodVal = document.createElement('div');
      prodVal.style.cssText = 'flex:1;font-size:13px;font-weight:600;padding:4px 0';
      prodVal.textContent = this._product ? (this._product.im_iz || `#${this._product.kd_im}`) : '(not selected)';
      prodRow.append(prodLbl.element, prodVal);
    } else {
      this._prodCombo = new ui.Combo('Type to search product...');
      this._prodCombo.setMinChars(1);
      this._prodCombo.element.style.flex = '1';
      prodRow.append(prodLbl.element, this._prodCombo.element);

      (async () => {
        try {
          const r = await apiPost('get_assemblies', {});
          const rows = r.success ? (r.data || []) : [];
          this._prodCombo.setOptions(rows.map(x => ({
            value: x.kd_im,
            label: (x.im_iz || `#${x.kd_im}`) + (x.kd_st ? ` (${x.kd_st})` : ''),
            item: x,
          })));
        } catch (e) {
          console.error('Failed to load products:', e);
        }
      })();

      this._prodCombo.on('change', ({ option }) => {
        this._product = option ? { kd_im: option.item.kd_im, im_iz: option.item.im_iz, kd_st: option.item.kd_st } : null;
      });
    }
    body.appendChild(prodRow);

    const mkRow = (label, val, key, type = 'text') => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = new ui.Label(label);
      lbl.element.style.cssText = LBL;
      const inp = new ui.Input();
      if (type === 'number') { inp.element.type = 'number'; inp.element.step = 'any'; }
      inp.setValue(val != null ? String(val) : '');
      row.append(lbl.element, inp.element);
      this[`_${key}`] = inp;
      return row;
    };

    body.appendChild(mkRow(trs('Target Qty'), this._init?.kl_zk, 'kl_zk', 'number'));
    if (isEdit) {
      const madeRow = mkRow(trs('Made'), this._init?.kl_sk, 'kl_sk_display', 'text');
      const madeInp = madeRow.querySelector('input');
      madeInp.readOnly = true;
      madeInp.style.cssText = 'background:var(--bg-panel);color:var(--text-muted)';
      body.appendChild(madeRow);
    }
    body.appendChild(mkRow(trs('Comment'), this._init?.text, 'text'));

    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    const okBtn = new ui.Button(trs('Save'), () => this._confirm(dlg));
    okBtn.setType('primary');
    okBtn.setFKey('Enter');
    const cancelBtn = new ui.Button(trs('Cancel'), () => dlg.hide());
    cancelBtn.setFKey('Esc');
    footer.append(okBtn.element, cancelBtn.element);

    dlg.show();
  }

  async _confirm(dlg) {
    if (!this._init && !this._product) { ui.Dialog.alert(trs('Error'), trs('Select a product first')); return; }

    const kl_zkRaw = this._kl_zk.getValue().trim();
    if (!kl_zkRaw) { ui.Dialog.alert(trs('Error'), trs('Quantity is required')); return; }
    const kl_zk = parseFloat(kl_zkRaw);
    if (isNaN(kl_zk) || kl_zk <= 0) { ui.Dialog.alert(trs('Error'), trs('Quantity must be a number > 0')); return; }

    const text = this._text.getValue() || '';

    try {
      let r;
      if (this._init) {
        r = await apiPost('update_prj_line', { nm_zp: this._init.nm_zp, kl_zk, text });
      } else {
        r = await apiPost('add_prj_line', {
          nm_prj: this._nmPrj, kd_im: this._product.kd_im, kd_st: this._product.kd_st || '', kl_zk, text,
        });
      }
      if (!r.success) throw new Error(r.error);
      dlg.hide();
      this._onSave();
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }
}

// ── NewProjectDialog — создание проекта: только шапка (Start/End/Comment) ──
// Отдельная модалка, как создание заказа (NewOrderDialog): New → шапка →
// Save → закрыть. К изделиям переходят через Open (ProjectDetailDialog).

class NewProjectDialog {
  constructor(onCreated) {
    this._onCreated = onCreated;
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[403] New Project'));
    this.dialog.setWidth('480px');

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:12px';

    const LBL = 'width:90px;flex-shrink:0;font-size:14px;font-weight:600;color:var(--text-primary);margin:0;';

    const numRow = document.createElement('div');
    numRow.style.cssText = 'display:flex;align-items:center;gap:8px';
    const numLbl = new ui.Label(trs('Project #'));
    numLbl.element.style.cssText = LBL;
    this._nmPrj = new ui.Input();
    this._nmPrj.element.style.flex = '1';
    numRow.append(numLbl.element, this._nmPrj.element);
    body.appendChild(numRow);

    const startRow = document.createElement('div');
    startRow.style.cssText = 'display:flex;align-items:center;gap:8px';
    const startLbl = new ui.Label(trs('Start'));
    startLbl.element.style.cssText = LBL;
    this._dtStart = new ui.DatePicker();
    this._dtStart.setValue(new Date().toISOString().slice(0, 10));
    startRow.append(startLbl.element, this._dtStart.element);
    body.appendChild(startRow);

    const endRow = document.createElement('div');
    endRow.style.cssText = 'display:flex;align-items:center;gap:8px';
    const endLbl = new ui.Label(trs('End'));
    endLbl.element.style.cssText = LBL;
    this._dtEnd = new ui.DatePicker();
    endRow.append(endLbl.element, this._dtEnd.element);
    body.appendChild(endRow);

    const commentRow = document.createElement('div');
    commentRow.style.cssText = 'display:flex;align-items:center;gap:8px';
    const commentLbl = new ui.Label(trs('Comment'));
    commentLbl.element.style.cssText = LBL;
    this._comment = new ui.Input();
    this._comment.element.style.flex = '1';
    commentRow.append(commentLbl.element, this._comment.element);
    body.appendChild(commentRow);

    this.dialog.setContent(body);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const saveBtn = new ui.Button(trs('Save'), () => this._save());
    saveBtn.setType('primary');
    saveBtn.setFKey('Enter');
    const closeBtn = new ui.Button(trs('Close'), () => this.dialog.hide());
    closeBtn.setFKey('Esc');
    footer.append(saveBtn.element, closeBtn.element);
  }

  show() {
    this.dialog.show();
  }

  async _save() {
    const nm_prj = this._nmPrj.getValue().trim();
    const dt_dks = this._dtStart.getValue();
    const dt_dke = this._dtEnd.getValue() || '';
    const text   = this._comment.getValue() || '';
    if (!nm_prj) { ui.Dialog.alert(trs('Error'), trs('Project # is required')); return; }
    if (!dt_dks) { ui.Dialog.alert(trs('Error'), trs('Start date is required')); return; }

    try {
      const r = await apiPost('add_project', { nm_prj, dt_dks, dt_dke, text });
      if (!r.success) throw new Error(r.error);
      this.dialog.hide();
      if (this._onCreated) this._onCreated();
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }
}

// ── ProjectDetailDialog — шапка проекта + строки-изделия + компоненты
//    (открывается только через Open, шапка — вывод, не редактируется) ──

class ProjectDetailDialog {
  constructor(project, onClose) {
    this._project = project;
    this._onClose = onClose;
    this._lines   = [];
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(`[403] ${trs('Project')} #${this._project.nm_prj}`);
    this.dialog.setWidth('900px');
    this.dialog.setHeight('640px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:10px;padding:10px';

    // ── header (только вывод — Start/End/Comment задаются один раз
    //    при создании проекта в NewProjectDialog, здесь не редактируются) ──
    const hdr = document.createElement('div');
    hdr.style.cssText = 'display:flex;flex-direction:column;gap:3px;border-bottom:1px solid var(--border-color);padding-bottom:6px;flex-shrink:0';

    const LBL_FIXED = 'width:90px;flex-shrink:0;font-size:14px;font-weight:600;color:var(--text-primary);margin:0;';
    const VAL_STYLE = 'flex:1;font-size:13px;color:var(--text-primary);';

    const mkDisplayRow = (label, value) => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = new ui.Label(label);
      lbl.element.style.cssText = LBL_FIXED;
      const val = document.createElement('div');
      val.style.cssText = VAL_STYLE;
      val.textContent = value || '';
      row.append(lbl.element, val);
      return row;
    };

    hdr.appendChild(mkDisplayRow('Start', this._project.dt_dks));
    hdr.appendChild(mkDisplayRow('End', this._project.dt_dke));
    hdr.appendChild(mkDisplayRow('Comment', this._project.text));

    wrap.appendChild(hdr);

    // ── tabs: Products / Components ──
    this._tabs = new ui.Tabs();

    const productsWrap = document.createElement('div');
    productsWrap.style.cssText = 'display:flex;flex-direction:column;height:100%';

    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('hideToolbar', true);
    this.grid.setHeaders([
      { key: 'nm_im',     label: trs('Product'),   width: '240px' },
      { key: 'kd_st',     label: trs('Code'),      width: '90px' },
      { key: 'kl_zk',     label: trs('Target'),    width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'kl_sk',     label: trs('Made'),      width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'remaining', label: trs('Remaining'), width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'status',    label: trs('Status'),    width: '80px' },
    ]);
    this.grid.setRowStyle((row) => row.status === 'Closed' ? { color: 'var(--text-muted)', fontStyle: 'italic' } : null);
    this.grid.on('rowDoubleClick', () => this._onEditLine());

    const gridWrap = document.createElement('div');
    gridWrap.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
    gridWrap.appendChild(this.grid.element);
    productsWrap.appendChild(gridWrap);

    const lineButtons = document.createElement('div');
    lineButtons.style.cssText = 'display:flex;gap:8px;padding-top:8px;flex-shrink:0';
    this._newLineBtn = new ui.Button(trs('New'), () => this._onNewLine());
    this._delLineBtn = new ui.Button(trs('Delete'), () => this._onDeleteLine());
    lineButtons.append(this._newLineBtn.element, this._delLineBtn.element);
    productsWrap.appendChild(lineButtons);

    this._status = new ui.Label(trs(''));
    productsWrap.appendChild(this._status.element);

    // Components tab — вычисляемое разложение BOM, не хранится
    const compsWrap = document.createElement('div');
    compsWrap.style.cssText = 'display:flex;flex-direction:column;height:100%';

    this._compGrid = new ui.Grid();
    this._compGrid.setProperty('multiSelect', false);
    this._compGrid.setProperty('hideToolbar', true);
    this._compGrid.setHeaders([
      { key: 'nm_im',    label: trs('Component'), width: '280px' },
      { key: 'need',     label: trs('Needed'),    width: '100px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'stock',    label: trs('In Stock'),  width: '100px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'deficit',  label: trs('Deficit'),   width: '100px', align: 'right', formatter: v => fmtNum(v, 4) },
    ]);
    this._compGrid.setRowStyle((row) => row.deficit > 0 ? { color: 'var(--error-color)' } : null);

    const compGridWrap = document.createElement('div');
    compGridWrap.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
    compGridWrap.appendChild(this._compGrid.element);
    compsWrap.appendChild(compGridWrap);

    const refreshBtn = new ui.Button(trs('Refresh'), () => this._loadComponents());
    const compBtnRow = document.createElement('div');
    compBtnRow.style.cssText = 'padding-top:8px;flex-shrink:0';
    compBtnRow.appendChild(refreshBtn.element);
    compsWrap.appendChild(compBtnRow);

    this._tabs.addTab('products', 'Products', productsWrap, true);
    this._tabs.addTab('components', 'Components (needed)', compsWrap);
    this._tabs.element.style.cssText = 'flex:1;display:flex;flex-direction:column;min-height:0';
    this._tabs.on('change', (e) => { if (e.activeTab === 'components') this._loadComponents(); });

    wrap.appendChild(this._tabs.element);

    this.dialog.setContent(wrap);
    this.dialog.setFillSpace(true);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    // "Close Project" — ручное закрытие (в обход авто-закрытия по полному
    // изготовлению). Названо не "Close", чтобы не путать с закрытием этого окна.
    this._closeProjectBtn = new ui.Button(trs('Close Project'), () => this._onCloseProject());
    this._closeProjectBtn.element.disabled = this._project.st_prj === '0';
    const costReportBtn = new ui.Button(trs('Report'), () => this._onCostReport());
    const closeBtn = new ui.Button(trs('Close'), () => { this.dialog.hide(); if (this._onClose) this._onClose(); });
    closeBtn.setFKey('Esc');
    footer.append(this._closeProjectBtn.element, costReportBtn.element, closeBtn.element);
  }

  _onCostReport() {
    // perDocument:true — nm_prj уже известен (открыта карточка этого проекта),
    // Query-фильтр (sprzp) не имеет смысла для одного проекта.
    const dlg = new ReportParamsDialog(PROJECT_COST_REPORT, (extra) => {
      const qs = new URLSearchParams({ nm_prj: this._project.nm_prj, ...extra });
      openReport(`${PROJECT_COST_REPORT.php_path}?${qs}`);
    }, { perDocument: true });
    dlg.show();
  }

  _onCloseProject() {
    if (this._project.st_prj === '0') return;
    ui.Dialog.confirm(
      trs('Close project #{num}? It will be marked fulfilled regardless of remaining quantities and will no longer show in the open-projects list.').replace('{num}', this._project.nm_prj),
      async () => {
        try {
          const r = await apiPost('close_project', { nm_zp: this._project.nm_zp });
          if (!r.success) throw new Error(r.error);
          this.dialog.hide();
          if (this._onClose) this._onClose();
        } catch (e) {
          ui.Dialog.alert(trs('Error'), e.message);
        }
      },
    );
  }

  async show() {
    this.dialog.show();
    await this._loadLines();
  }

  async _loadLines() {
    if (!this._project) return;
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_prj_lines', { nm_prj: this._project.nm_prj });
      if (!r.success) throw new Error(r.error);
      this._lines = r.data || [];
      this.grid.setRows(this._lines.map(l => ({
        ...l,
        status: l.st_iz === '0' ? 'Closed' : 'Open',
      })));
      const totalReq = this._lines.reduce((s, l) => s + parseFloat(l.kl_zk || 0), 0);
      const totalMade = this._lines.reduce((s, l) => s + parseFloat(l.kl_sk || 0), 0);
      const noBom = this._lines.filter(l => !l.has_bom).length;
      this._status.element.textContent =
        `Positions: ${this._lines.length}   Target: ${fmtNum(totalReq, 4)}   Made: ${fmtNum(totalMade, 4)}` +
        (noBom ? `   ⚠ ${noBom} without BOM` : '');
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  async _loadComponents() {
    if (!this._project) return;
    try {
      const r = await apiPost('get_project_components', { nm_prj: this._project.nm_prj });
      if (!r.success) throw new Error(r.error);
      this._compGrid.setRows(r.data || []);
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  _currentLine() {
    const idx = this.grid.currentRow;
    return idx >= 0 ? this._lines[idx] : null;
  }

  _onNewLine() {
    if (!this._project) return;
    new PrjLineDialog(this._project.nm_prj, null, () => this._loadLines()).show();
  }

  _onEditLine() {
    const line = this._currentLine();
    if (!line) return;
    new PrjLineDialog(this._project.nm_prj, line, () => this._loadLines()).show();
  }

  _onDeleteLine() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('Select'), trs('Select a position first')); return; }
    ui.Dialog.confirm(trs('Delete position "{name}"?').replace('{name}', line.nm_im), async () => {
      try {
        const r = await apiPost('delete_prj_line', { nm_zp: line.nm_zp });
        if (!r.success) throw new Error(r.error);
        await this._loadLines();
      } catch (e) {
        ui.Dialog.alert(trs('Error'), e.message);
      }
    });
  }
}

// ── ProjectsDialog — список проектов (F4) ───────────────────────────────────

export class ProjectsDialog {
  constructor() {
    this._projects = [];
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[404] Projects'));
    this.dialog.setWidth('54%');
    this.dialog.setHeight('90vh');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:8px;padding:10px';

    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setHeaders([
      { key: 'nm_prj',    label: trs('Project #'), width: '80px' },
      { key: 'dt_dks',    label: trs('Start'),     width: '100px' },
      { key: 'dt_dke',    label: trs('End'),       width: '100px' },
      { key: 'status',    label: trs('Status'),    width: '90px' },
      { key: 'total_req', label: trs('Target'),    width: '90px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'total_shp', label: trs('Made'),      width: '90px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'text',      label: trs('Comment') },
    ]);
    this.grid.setRowStyle((row) => row.status === 'Closed' ? { color: 'var(--text-muted)', fontStyle: 'italic' } : null);
    this.grid.on('rowDoubleClick', () => this._onOpen());

    const gridWrap = document.createElement('div');
    gridWrap.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
    gridWrap.appendChild(this.grid.element);
    wrap.appendChild(gridWrap);

    this._status = new ui.Label(trs(''));
    wrap.appendChild(this._status.element);

    this.dialog.setContent(wrap);
    this.dialog.setFillSpace(true);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const newBtn  = new ui.Button(trs('New'),    () => this._onNew());
    newBtn.setType('primary');
    newBtn.setFKey('Ins');
    const openBtn = new ui.Button(trs('Open'),   () => this._onOpen());
    openBtn.setFKey('Enter');
    const delBtn  = new ui.Button(trs('Delete'), () => this._onDelete());
    delBtn.setFKey('Del');
    // Без выбора строки — отчёт по ВСЕМ открытым проектам разом
    // (reports/project_cost_report понимает пустой nm_prj как "all").
    const costReportBtn = new ui.Button(trs('Report'), () => this._onCostReport());
    const closeBtn = new ui.Button(trs('Close'), () => this.dialog.hide());
    closeBtn.setFKey('Esc');
    footer.append(newBtn.element, openBtn.element, delBtn.element, costReportBtn.element, closeBtn.element);
  }

  async show() {
    this.dialog.show();
    await this._load();
  }

  async _load() {
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_projects', {});
      if (!r.success) throw new Error(r.error);
      this._projects = r.data || [];
      this.grid.setRows(this._projects.map(p => ({
        ...p,
        status: p.st_prj === '0' ? 'Closed' : 'Open',
      })));
      this._status.element.textContent = trs('{count} project(s)').replace('{count}', this._projects.length);
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  _current() {
    const idx = this.grid.currentRow;
    return idx >= 0 ? this._projects[idx] : null;
  }

  _onNew() {
    new NewProjectDialog(() => this._load()).show();
  }

  _onCostReport() {
    // Без perDocument — nm_prj не выбран (список, не карточка), отчёт сам
    // трактует отсутствие nm_prj как "все открытые проекты" (см. .php).
    const dlg = new ReportParamsDialog(PROJECT_COST_REPORT, (extra) => {
      const qs = new URLSearchParams(extra);
      openReport(`${PROJECT_COST_REPORT.php_path}?${qs}`);
    });
    dlg.show();
  }

  _onOpen() {
    const project = this._current();
    if (!project) { ui.Dialog.alert(trs('Select'), trs('Select a project first')); return; }
    new ProjectDetailDialog(project, () => this._load()).show();
  }

  _onDelete() {
    const project = this._current();
    if (!project) { ui.Dialog.alert(trs('Select'), trs('Select a project first')); return; }
    ui.Dialog.confirm(trs('Delete project #{num}?').replace('{num}', project.nm_prj), async () => {
      try {
        const r = await apiPost('delete_project', { nm_zp: project.nm_zp });
        if (!r.success) throw new Error(r.error);
        await this._load();
      } catch (e) {
        ui.Dialog.alert(trs('Error'), e.message);
      }
    });
  }
}

export function showProjectsList() {
  new ProjectsDialog().show();
}
