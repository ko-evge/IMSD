/**
 * LogViewerDialog — Tools → Log Viewer (admin-only).
 *
 * Читает logs/action-N.log / logs/error-N.log (N = число месяца, см.
 * services/Logger.php) через action get_logs. action-лог — цепочка действий
 * оператора (для разбора ошибок ЛОГИКИ), error-лог — ошибки КОДА (PHP
 * exceptions/warnings + необработанные JS-ошибки + отказы отчётов).
 *
 * [590] LogViewerDialog
 */

import * as ui from './UIKit/index.js';
import { apiPost } from './docUtils.js';
import { trs } from './i18n.js';

export class LogViewerDialog {
  constructor() {
    this._type = 'action';
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(trs('[590] Log Viewer'));
    this._dialog.setWidth(Math.floor(window.innerWidth * 0.85) + 'px');
    this._dialog.setHeight(Math.floor(window.innerHeight * 0.8) + 'px');
    this._dialog.setProperty('autoFocus', false);

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── Фильтры ──
    const bar = document.createElement('div');
    bar.style.cssText = 'display:flex;align-items:center;gap:16px;padding:10px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0';

    // Обёрнуто рамкой отдельно от остальных фильтров: радио — это ИЛИ (один
    // журнал вместо другого), а день/поиск/Failed only ниже комбинируются
    // через И (все применяются одновременно к уже выбранному журналу) —
    // граница визуально показывает эту разницу в логике, не просто эстетика.
    const typeRb = new ui.RadioButton();
    typeRb.setOptions([
      { value: 'action', label: trs('Actions') },
      { value: 'error',  label: trs('Errors') },
    ]);
    typeRb.setValue('action');
    typeRb.element.style.cssText = 'display:flex;flex-direction:row;align-items:center;gap:12px';
    typeRb.on('change', () => {
      this._type = typeRb.getValue();
      this._failedOnly.element.style.display = this._type === 'action' ? '' : 'none';
      this._load();
    });
    const typeGroup = document.createElement('div');
    typeGroup.style.cssText = 'display:flex;align-items:center;border:1px solid var(--border-color);border-radius:var(--shape-box, 4px);padding:6px 12px';
    typeGroup.appendChild(typeRb.element);

    // .ui-label по умолчанию несёт margin-bottom (для подписи НАД полем в
    // вертикальных формах) — в горизонтальной строке фильтров эта асимметрия
    // сдвигает текст вверх относительно остальных centered-элементов (радио,
    // чекбокс, инпуты), из-за чего радио визуально выглядят чуть ниже, хотя
    // геометрически выровнены. Сброс margin — тот же паттерн, что и в
    // reports.js для инлайн-лейблов.
    const dayLabel = new ui.Label(trs('Day of month:'));
    dayLabel.element.style.margin = '0';
    const dayInput = new ui.Input('number', '');
    dayInput.setValue(String(new Date().getDate()));
    dayInput.element.style.width = '60px';
    dayInput.element.min = 1;
    dayInput.element.max = 31;

    const searchInput = new ui.Input('text', trs('Search…'));
    searchInput.element.style.width = '220px';

    // Имеет смысл только для Actions (у Errors success/error нет по определению
    // — там ВСЁ уже ошибка) — показываем/прячем при переключении типа.
    const failedOnly = new ui.Checkbox(trs('Failed only'));
    failedOnly.on('change', () => this._load());

    const loadBtn = new ui.Button(trs('Load'), () => this._load());
    loadBtn.setType('primary');

    bar.appendChild(typeGroup);
    bar.appendChild(dayLabel.element);
    bar.appendChild(dayInput.element);
    bar.appendChild(searchInput.element);
    bar.appendChild(failedOnly.element);
    bar.appendChild(loadBtn.element);
    wrap.appendChild(bar);

    this._dayInput = dayInput;
    this._searchInput = searchInput;
    this._failedOnly = failedOnly;

    // ── Грид ──
    this._grid = new ui.Grid();
    this._grid.setProperty('hideToolbar', true);
    this._grid.setProperty('highlightRow', true);
    this._grid.element.style.flex = '1';
    this._setActionHeaders();
    wrap.appendChild(this._grid.element);

    this._status = new ui.Label('');
    this._status.element.className = 'docs-statusbar';
    wrap.appendChild(this._status.element);

    this._dialog.setContent(wrap);

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Close'), () => this._dialog.hide()).element);
  }

  _setActionHeaders() {
    this._grid.setHeaders([
      { key: 'dt_tm',       label: trs('Time'),     width: '150px', nowrap: true },
      { key: 'user_id',     label: trs('User'),     width: '60px' },
      { key: 'action',      label: trs('Action'),   width: '180px', nowrap: true },
      { key: 'params',      label: trs('Params'),   width: '260px', formatter: v => v ? JSON.stringify(v) : '' },
      { key: 'success',     label: trs('OK'),       width: '50px',  formatter: v => v === true ? '✅' : v === false ? '❌' : '' },
      { key: 'error',       label: trs('Error') },
      { key: 'duration_ms', label: trs('ms'),       width: '60px', align: 'right' },
    ]);
  }

  _setErrorHeaders() {
    this._grid.setHeaders([
      { key: 'dt_tm',   label: trs('Time'),    width: '150px', nowrap: true },
      { key: 'user_id', label: trs('User'),    width: '60px' },
      { key: 'source',  label: trs('Source'),  width: '70px' },
      { key: 'action',  label: trs('Action'),  width: '150px', nowrap: true },
      { key: 'message', label: trs('Message'), width: '280px' },
      { key: 'trace',   label: trs('Trace') },
      { key: 'url',     label: trs('URL') },
    ]);
  }

  async _load() {
    this._type === 'error' ? this._setErrorHeaders() : this._setActionHeaders();
    this._status.setText(trs('Loading…'));
    try {
      const r = await apiPost('get_logs', {
        type: this._type,
        day: parseInt(this._dayInput.getValue(), 10) || new Date().getDate(),
        search: this._searchInput.getValue() || '',
      });
      let rows = r.success ? (r.data || []) : [];
      if (this._type === 'action' && this._failedOnly.isChecked()) {
        rows = rows.filter(row => row.success === false);
      }
      this._grid.setRows(rows);
      this._status.setText(r.success
        ? trs('{n} rows').replace('{n}', rows.length)
        : (r.error || trs('Failed')));
    } catch (e) {
      this._grid.setRows([]);
      this._status.setText(e.message);
    }
  }

  async show() {
    this._dialog.show();
    await this._load();
    return this;
  }
}
