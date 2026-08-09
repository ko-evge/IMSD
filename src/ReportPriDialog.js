/**
 * ReportPriDialog — выбор и печать отчётов по документу.
 *
 * Grid со списком отчётов из sysprn (tp_prn=10, nm_dok=kd_op документа).
 * При выборе — модальное окно ReportParamsDialog с параметрами.
 */

import * as ui from './UIKit/index.js';
import { apiCall, openReport } from './api.js';
import { ReportParamsDialog, translateReportNames } from './reports.js';
import { trs } from './i18n.js';

export class ReportPriDialog {
  constructor(doc) {
    this._doc     = doc;
    this._reports = [];
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(trs('[301] Document Reports'));
    this._dialog.setWidth('520px');
    this._dialog.setHeight('380px');
    this._dialog.setProperty('autoFocus', false);

    this._grid = new ui.Grid();
    this._grid.setHeaders([
      { key: 'im_prn', label: trs('Report'), nowrap: true },
    ]);
    this._grid.setProperty('multiSelect', false);
    this._grid.setProperty('filterable', false);
    this._grid.setProperty('sortable', false);
    this._grid.setProperty('hideToolbar', true);
    this._grid.element.style.height = '280px';

    this._dialog.setContent(this._grid.element);

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';

    this._selectBtn = new ui.Button(trs('Select'), () => this._openParams());
    this._selectBtn.setType('primary');
    this._selectBtn.element.disabled = true;

    this._grid.on('rowselect', () => {
      this._selectBtn.element.disabled = false;
    });
    this._grid.on('rowDoubleClick', () => this._openParams());

    const closeBtn = new ui.Button(trs('Close'), () => this._dialog.hide());
    closeBtn.setFKey('Esc');
    footer.appendChild(this._selectBtn.element);
    footer.appendChild(closeBtn.element);
  }

  _openParams() {
    const idx = this._grid.currentRow;
    if (idx < 0) return;
    const rep = this._reports[idx];
    if (!rep) return;

    const nm_zpd = this._doc.nm_zp;
    const paramsDlg = new ReportParamsDialog(rep, (extra) => {
      const qs  = new URLSearchParams({ nm_zpd, ...extra });
      openReport(`${rep.php_path}?${qs}`);
    }, { perDocument: true });
    paramsDlg.show();
  }

  async show() {
    this._selectBtn.element.disabled = true;
    this._dialog.show();

    try {
      const r = await apiCall('get_reports', {
        nm_dok: this._doc.kd_op ?? 0,
        tp_prn: 10,
        // pr_ch — уточнить набор отчётов внутри одного kd_op (напр. kd_op=7:
        // Correction pr_ch=70 vs Manufacture pr_ch=71 — разные отчёты).
        pr_ch: this._doc.pr_ch ?? null,
      });
      this._reports = translateReportNames(r.success ? (r.data || []) : []);
    } catch {
      this._reports = [];
    }

    this._grid.setRows(this._reports);
  }
}
