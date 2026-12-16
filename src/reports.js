/**
 * ReportsDialog — раздел F5.
 * Grid со списком всех отчётов. При нажатии View/Print —
 * отдельный модальный диалог параметров (ReportParamsDialog).
 * Только UIKit компоненты.
 */

import * as ui    from './UIKit/index.js';
import { apiCall, openReport } from './api.js';
import { trs } from './i18n.js';
import { DocPickerDialog } from './DocPickerDialog.js';
import { localToday } from './docUtils.js';

// Названия отчётов (im_prn) приходят из БД (sysprn) как обычные данные —
// не строка шаблона UI, поэтому не покрываются массовой обёрткой trs() по
// исходникам; переводим их так же, как метки/подписи параметров (те же ключи
// в sprtr, что и весь остальной UI-словарь).
export function translateReportNames(rows) {
  return (rows || []).map(r => ({ ...r, im_prn: trs(r.im_prn) }));
}

/* ── Диалог параметров конкретного отчёта ─────────────────────────────────── */

export class ReportParamsDialog {
  /**
   * @param {object} report
   * @param {function} onPrint
   * @param {object} [opts]
   * @param {boolean} [opts.perDocument] — печать по одному уже выбранному документу
   *   (nm_zpd известен заранее — накладные, счета, слипы). Глобальный фильтр
   *   Query Builder (sprzp) применим только к списковым отчётам (Reports/F5,
   *   сканирующим много строк), поэтому для perDocument сохранённые query
   *   не запрашиваются и не показываются — иначе отчёт без единого собственного
   *   параметра всё равно показал бы диалог только из-за фильтров,
   *   не имеющих смысла для одного документа.
   */
  constructor(report, onPrint, opts = {}) {
    this._report     = report;
    this._onPrint     = onPrint;
    this._perDocument = !!opts.perDocument;
    this._params  = [];
    this._inputs  = {};
  }

  _row(parent) {
    const row = document.createElement('div');
    row.style.cssText = 'display:flex;align-items:center;gap:8px;margin-bottom:6px';
    parent.appendChild(row);
    return row;
  }

  _buildPeriod(parent, items) {
    const today    = localToday();
    const firstDay = today.slice(0, 8) + '01';

    if (items.find(p => p.param_key === 'report_date')) {
      const row = this._row(parent);
      const lbl = new ui.Label(trs('Date'));
      lbl.element.style.cssText = 'font-size:13px;min-width:36px';
      const dp = new ui.DatePicker();
      dp.setValue(today);
      this._inputs['report_date'] = { getValue: () => dp.getValue() };
      row.appendChild(lbl.element);
      row.appendChild(dp.element);
    }
    if (items.find(p => p.param_key === 'date_from')) {
      const row = this._row(parent);
      const lbl = new ui.Label(trs('From'));
      lbl.element.style.cssText = 'font-size:13px;min-width:36px';
      const dp = new ui.DatePicker();
      dp.setValue(firstDay);
      this._inputs['date_from'] = { getValue: () => dp.getValue() };
      row.appendChild(lbl.element);
      row.appendChild(dp.element);
    }
    if (items.find(p => p.param_key === 'date_to')) {
      const row = this._row(parent);
      const lbl = new ui.Label(trs('To'));
      lbl.element.style.cssText = 'font-size:13px;min-width:36px';
      const dp = new ui.DatePicker();
      dp.setValue(today);
      this._inputs['date_to'] = { getValue: () => dp.getValue() };
      row.appendChild(lbl.element);
      row.appendChild(dp.element);
    }
  }

  // Взаимоувязанные варианты одного параметра (completeness: Totals/Documents/
  // Full, grouping: None/Supplier/Warehouse) — в одну строку, не столбцом
  // (дефолт .ui-radio-group — column), иначе выбор не читается как единый набор.
  _buildInlineRadio(parent, items) {
    for (const p of items) {
      if (!p.options) continue;
      const rb = new ui.RadioButton();
      // setOptions() один раз — не addOption() в цикле: addOption() каждый раз
      // пересобирает весь DOM группы (innerHTML=''), стирая setValue(),
      // сделанный на предыдущей итерации — по умолчанию ничего не отмечалось.
      rb.setOptions(p.options.map(opt => ({ value: opt.v, label: trs(opt.l) })));
      rb.setValue(p.options[0].v);
      rb.element.style.cssText = 'display:flex;flex-direction:row;flex-wrap:nowrap;gap:14px';
      this._inputs[p.param_key] = { getValue: () => rb.getValue() };
      parent.appendChild(rb.element);
    }
  }

  _buildField(parent, p) {
    if (p.param_type === 'checkbox') {
      // .ui-checkbox-wrapper — inline-flex без отступов между соседями;
      // без обёртки-строки несколько чекбоксов подряд лепятся вплотную
      // друг к другу (см. Show Location/Group by Category).
      const row = document.createElement('div');
      row.style.cssText = 'margin-bottom:6px';
      const cb = new ui.Checkbox(p.label ? trs(p.label) : p.param_key);
      if (p.default_val === '1') cb.setChecked(true);
      this._inputs[p.param_key] = { getValue: () => cb.isChecked() ? '1' : '0' };
      row.appendChild(cb.element);
      parent.appendChild(row);
      return;
    }
    if (p.param_type === 'radio' && p.options) {
      if (p.label) {
        const lbl = new ui.Label(trs(p.label));
        lbl.element.style.cssText = 'font-size:13px;color:var(--text-muted);margin-bottom:4px';
        parent.appendChild(lbl.element);
      }
      const rb = new ui.RadioButton();
      // setOptions() один раз — addOption() в цикле пересобирает DOM на каждом
      // вызове (innerHTML=''), стирая ранее выставленный setValue().
      rb.setOptions(p.options.map(opt => ({ value: opt.v, label: trs(opt.l) })));
      const defaultOpt = p.options.find(opt => opt.v === (p.default_val ?? '')) || p.options[0];
      rb.setValue(defaultOpt.v);
      this._inputs[p.param_key] = { getValue: () => rb.getValue() };
      parent.appendChild(rb.element);
      return;
    }
    if (p.param_type === 'combo' && p.ref_table) {
      // Поиск по справочнику (напр. Customer → sprps) вместо ручного набора текста.
      const row = this._row(parent);
      const fieldLabel = p.label ? trs(p.label) : p.param_key;
      const lbl = new ui.Label(fieldLabel + (p.required ? ' *' : ''));
      lbl.element.style.cssText = 'font-size:13px;min-width:100px';
      const combo = new ui.Combo(trs('Search {label}...').replace('{label}', fieldLabel));
      combo.setMinChars(1);
      combo.element.style.flex = '1';
      let selectedValue = '';
      this._inputs[p.param_key] = { getValue: () => selectedValue };
      combo.on('change', ({ option }) => { selectedValue = option ? option.value : ''; });
      row.append(lbl.element, combo.element);

      apiCall('get_reference_data', { table: p.ref_table, limit: 1000 }).then((r) => {
        const rows = r?.data?.data || [];
        combo.setOptions(rows.map((x) => ({
          value: x[p.ref_code], label: x[p.ref_name] || `#${x[p.ref_code]}`,
        })));
      }).catch(() => {});
      return;
    }
    const row = this._row(parent);
    const lbl = new ui.Label(p.label ? trs(p.label) : p.param_key);
    lbl.element.style.cssText = 'font-size:13px;min-width:100px';
    const inp = new ui.Input();
    inp.setValue(p.default_val || '');
    if (p.param_type === 'number') inp.element.type = 'number';
    this._inputs[p.param_key] = { getValue: () => inp.getValue() };
    row.appendChild(lbl.element);
    row.appendChild(inp.element);
  }

  _submit(format = '') {
    const extra = {};
    for (const [key, ctrl] of Object.entries(this._inputs)) extra[key] = ctrl.getValue();

    // Обязательные параметры (required в sysprn_params) — блокируем печать,
    // не полагаемся на то, что бэкенд отчёта сам вежливо откажет (сейчас там
    // просто `die('nm_sk required')` без объяснения на экране).
    for (const p of this._params) {
      if (p.required && !extra[p.param_key]) {
        ui.Dialog.alert(trs('Validation'), trs('{label} is required').replace('{label}', p.label ? trs(p.label) : p.param_key));
        return;
      }
    }

    // format=xlsx: тот же отчёт, но файлом Excel (хук report_xlsx_hook в reports/_report_engine.php);
    // отчёт строится заново — данные актуальны на момент нажатия.
    if (format) extra.format = format;
    this._dialog.hide();
    this._onPrint(extra);
  }

  async show() {
    try {
      const calls = [apiCall('get_report_params', { kd_prn: this._report.kd_prn })];
      if (!this._perDocument) calls.push(apiCall('get_queries', {}));
      const [rp, rq] = await Promise.all(calls);
      this._params  = rp.success ? (rp.data || []) : [];
      this._queries = rq && rq.success ? (rq.data || []) : [];
    } catch {
      this._params = [];
      this._queries = [];
    }

    this._dialog = new ui.Dialog(`[302] ${this._report.im_prn}`);
    this._dialog.setWidth('520px');
    this._dialog.setProperty('autoFocus', false);
    this._dialog.setContent(this._buildBody());

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    const printBtn = new ui.Button(trs('View / Print'), () => this._submit());
    printBtn.setType('primary');
    printBtn.setFKey('Enter');
    const excelBtn = new ui.Button(trs('Open in Excel'), () => this._submit('xlsx'));
    const closeBtn = new ui.Button(trs('Cancel'), () => this._dialog.hide());
    closeBtn.setFKey('Esc');
    footer.appendChild(printBtn.element);
    footer.appendChild(excelBtn.element);
    footer.appendChild(closeBtn.element);

    this._dialog.show();
  }

  _buildBody() {
    this._inputs = {};
    const wrap = document.createElement('div');
    wrap.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:12px';

    if (!this._params.length) {
      const lbl = new ui.Label(trs('No parameters — report will run with defaults.'));
      lbl.element.style.cssText = 'font-size:13px;color:var(--text-muted)';
      wrap.appendChild(lbl.element);
      return wrap;
    }

    const groups = {};
    for (const p of this._params) {
      const g = p.param_group || 'options';
      if (!groups[g]) groups[g] = [];
      groups[g].push(p);
    }
    const groupLabels = {
      period: trs('Report Period'), completeness: trs('Report Type'),
      grouping: trs('Group By'), filters: trs('Filters'), options: trs('Options'),
    };
    // Порядок блоков в диалоге — не порядок из БД (там ORDER BY param_group
    // алфавитный), а логический: период → тип отчёта → группировка → фильтры.
    const GROUP_ORDER = ['period', 'completeness', 'grouping', 'filters', 'options'];
    const orderedGroups = Object.entries(groups).sort(
      ([a], [b]) => GROUP_ORDER.indexOf(a) - GROUP_ORDER.indexOf(b)
    );

    for (const [grp, items] of orderedGroups) {
      const fs = document.createElement('fieldset');
      fs.style.cssText = 'border:1px solid var(--border-color);border-radius:var(--shape-box, 4px);padding:8px 12px;margin:0';
      const legend = document.createElement('legend');
      legend.textContent = groupLabels[grp] || grp;
      legend.style.cssText = 'font-size:11px;color:var(--text-muted);padding:0 4px';
      fs.appendChild(legend);

      if (grp === 'period')                                     this._buildPeriod(fs, items);
      else if (grp === 'completeness' || grp === 'grouping')     this._buildInlineRadio(fs, items);
      else                                                       items.forEach(p => this._buildField(fs, p));

      wrap.appendChild(fs);
    }

    // Query filter dropdown (если есть сохранённые запросы)
    if (this._queries && this._queries.length) {
      const qfs = document.createElement('fieldset');
      qfs.style.cssText = 'border:1px solid var(--border-color);border-radius:var(--shape-box, 4px);padding:8px 12px;margin:0';
      const qleg = document.createElement('legend');
      qleg.textContent = trs('Saved query filter (optional)');
      qleg.style.cssText = 'font-size:11px;color:var(--text-muted);padding:0 4px';
      qfs.appendChild(qleg);

      // Это Dropdown (выпадающий список), а не кнопка — выглядит как кнопка,
      // потому что сам компонент рендерится в виде button-триггера.
      // Даём сразу понятный текст вместо голого "No filter", чтобы не приходилось
      // кликать, чтобы понять, что это.
      const qdd = new ui.Dropdown(trs('No filter (all data)'));
      // .ui-dropdown-wrapper по умолчанию inline-block (сжимается по контенту) —
      // растягиваем на всю ширину панели, иначе выглядит как маленькая кнопка.
      qdd.element.style.display = 'block';
      qdd.element.style.width = '100%';
      const opts = [{ value: '0', label: trs('No filter (all data)') }];
      this._queries.forEach(q => opts.push({ value: String(q.kd_zp), label: `${q.im_zp} — ${q.op_zp || ''}`.slice(0, 80) }));
      qdd.setOptions(opts);
      qdd.setValue('0');
      qfs.appendChild(qdd.element);
      this._inputs['kd_zp'] = qdd;

      wrap.appendChild(qfs);
    }

    return wrap;
  }
}

/* ── Главный диалог: одна вкладка на категорию ────────────────────────────
 * Двухуровневая структура (2026-07-13) — раньше все ~35 отчётов были одним
 * плоским списком, найти нужный было тяжело. Категории — то же поле tp_prn,
 * что уже отдавал get_reports, просто переразметили значения, схему не
 * меняли. Деление всегда условно — то, что не подошло однозначно ни в одну
 * категорию, осталось в "General Reports", а не втиснуто силой куда-то ещё.
 *
 * Реализовано через ui.Tabs (не отдельный экран-список категорий) — внутри
 * каждой вкладки простой список без поиска/сортировки: максимум ~20 отчётов
 * на категорию, искать по ним нечего.
 * ──────────────────────────────────────────────────────────────────────── */

const CATEGORIES = [
  { tp_prn: 10, key: 'document', label: 'Documents', hint: 'Print a report for one specific, already-created document' },
  { tp_prn: 2,  key: 'register', label: 'Registers',  hint: 'Lists of operations over a period, in various layouts' },
  { tp_prn: 6,  key: 'status',   label: 'Stock',      hint: 'A snapshot of current state (stock/warehouse) at a moment or date' },
  { tp_prn: 7,  key: 'turnover', label: 'Turnover',   hint: 'Opening balance + movement + closing balance over a period' },
  { tp_prn: 3,  key: 'general',  label: 'General',    hint: "Miscellaneous reports that don't fit neatly elsewhere" },
  { tp_prn: 5,  key: 'inquiry',  label: 'Inquiries',  hint: 'Reference lookups (prices, products)' },
  { tp_prn: 8,  key: 'charts',   label: 'Charts',     hint: 'Interactive charts and dashboards (trends, comparisons over time)' },
];

export class ReportsDialog {
  constructor() {
    this._grids = {};       // key -> ui.Grid
    this._reports = {};     // key -> report rows currently in that grid
    this._activeDocRow = {};// key -> document chosen for Document Reports tab
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(trs('[F5] Reports & Registers'));
    this._dialog.setWidth('700px');
    this._dialog.setHeight('600px');
    this._dialog.setProperty('autoFocus', false);

    this._tabs = new ui.Tabs();
    this._tabs.element.style.cssText = 'flex:1;display:flex;flex-direction:column;min-height:0';

    CATEGORIES.forEach((c, i) => {
      this._tabs.addTab(c.key, trs(c.label), this._buildCategoryTab(c), i === 0);
    });

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';
    wrap.appendChild(this._tabs.element);

    this._dialog.setContent(wrap);
    this._dialog.setFillSpace(true);

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    footer.style.cssText = 'display:flex;justify-content:flex-end;padding:8px 14px';
    footer.appendChild(new ui.Button(trs('Close'), () => this._dialog.hide()).element);
  }

  _buildCategoryTab(c) {
    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';

    // Короткие имена вкладок компактнее, но сами по себе не всегда понятны
    // (например "Turnover") — расшифровка сверху над таблицей, один раз на
    // вкладку, а не в каждой строке списка.
    const hint = document.createElement('div');
    hint.style.cssText = 'padding:8px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0;font-size:12px;color:var(--text-muted)';
    hint.textContent = trs(c.hint);
    wrap.appendChild(hint);

    // Document Reports — отчёт зависит от конкретного документа (nm_zpd),
    // список нельзя построить заранее: сначала находим документ.
    if (c.tp_prn === 10) {
      const bar = document.createElement('div');
      bar.style.cssText = 'padding:10px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0';
      const pickBtn = new ui.Button(trs('Find document…'), () => {
        new DocPickerDialog((docRow) => this._loadDocumentReports(c.key, docRow)).show();
      });
      pickBtn.setType('primary');
      bar.appendChild(pickBtn.element);
      this._docInfoLabel = new ui.Label('');
      this._docInfoLabel.element.style.cssText = 'margin-left:10px;font-size:13px;color:var(--text-secondary)';
      bar.appendChild(this._docInfoLabel.element);
      wrap.appendChild(bar);
    }

    const grid = new ui.Grid();
    grid.setProperty('multiSelect', false);
    grid.setProperty('filterable', false);
    grid.setProperty('sortable', false);
    grid.setProperty('hideToolbar', true);
    grid.setProperty('highlightRow', true);
    grid.setHeaders([{ key: 'im_prn', label: trs('Report'), nowrap: true }]);
    grid.element.style.flex = '1';
    grid.on('rowDoubleClick', () => this._openParams(c));
    this._grids[c.key] = grid;

    const gw = document.createElement('div');
    gw.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
    gw.appendChild(grid.element);
    wrap.appendChild(gw);

    // Select — та же логика, что и двойной клик по строке, кнопкой (не у
    // всех есть удобный способ дважды кликнуть, например с тачпада/тача).
    // Кнопки в контентных панелях (не в футере диалога) — всегда слева,
    // как у бара "Find document…" выше.
    const selectBar = document.createElement('div');
    selectBar.style.cssText = 'padding:8px 12px;border-top:1px solid var(--border-color);flex-shrink:0';
    const selectBtn = new ui.Button(trs('Select'), () => this._openParams(c));
    selectBtn.setType('primary');
    selectBar.appendChild(selectBtn.element);
    wrap.appendChild(selectBar);

    return wrap;
  }

  async _loadDocumentReports(key, docRow) {
    this._activeDocRow[key] = docRow;
    this._docInfoLabel.element.textContent =
      `${docRow.kd_dk} — ${String(docRow.dt_dk).substring(0, 10)} — ${docRow.op_name || ''}`;
    const r = await apiCall('get_reports', { tp_prn: 10, nm_dok: docRow.kd_op, pr_ch: docRow.pr_ch });
    this._reports[key] = r.success ? translateReportNames(r.data) : [];
    this._grids[key].setRows(this._reports[key]);
  }

  _openParams(c) {
    const grid = this._grids[c.key];
    const rep = (this._reports[c.key] || [])[grid.currentRow];
    if (!rep) return;

    if (c.tp_prn === 10 && this._activeDocRow[c.key]) {
      this._runReport(rep, { nm_zpd: this._activeDocRow[c.key].nm_zp }, true);
      return;
    }
    this._runReport(rep, {}, false);
  }

  _runReport(rep, presetParams, perDocument) {
    const paramsDlg = new ReportParamsDialog(rep, (extra) => {
      const qs  = new URLSearchParams({ ...presetParams, ...extra });
      openReport(`${rep.php_path}?${qs}`);
    }, { perDocument });
    paramsDlg.show();
  }

  async show() {
    this._dialog.show();

    // Document Reports (tp_prn=10) не грузим здесь — набор зависит от
    // документа, который ещё не выбран (см. _loadDocumentReports).
    const countable = CATEGORIES.filter(c => c.tp_prn !== 10);
    try {
      const results = await Promise.all(
        countable.map(c => apiCall('get_reports', { tp_prn: c.tp_prn }))
      );
      countable.forEach((c, i) => {
        this._reports[c.key] = results[i].success ? translateReportNames(results[i].data) : [];
        this._grids[c.key].setRows(this._reports[c.key]);
      });
    } catch { /* оставляем пустые гриды */ }
  }
}
