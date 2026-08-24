/**
 * SeekDialog — универсальный диалог выбора записи из справочника.
 * Аналог fSeekCHK / fSeekPS / fSeekSK в Delphi.
 *
 * Использование:
 *   new SeekDialog('sprchk', 'pr_ch', 'im_ch', 'Operations').show((code, name) => { ... });
 */

import * as ui from './UIKit/index.js';
import { apiCall } from './api.js';
import { trs } from './i18n.js';

export class SeekDialog {
  /**
   * @param {string} table      - таблица справочника (sprchk, sprps, sprsk)
   * @param {string} codeField  - поле кода (kd_op, kd_ps, nm_sk)
   * @param {string} nameField  - поле названия (im_chk, im_ps, im_sk)
   * @param {string} title      - заголовок диалога
   */
  constructor(table, codeField, nameField, title) {
    this._table     = table;
    this._codeField = codeField;
    this._nameField = nameField;
    this._title     = title;
    this._allRows   = [];
  }

  show(onSelect) {
    const dialog = new ui.Dialog(this._title);
    dialog.setWidth('480px');
    dialog.setHeight('420px');

    // Поле поиска
    const searchWrap = document.createElement('div');
    searchWrap.style.cssText = 'padding:8px 10px 6px;';
    const searchInput = document.createElement('input');
    searchInput.type = 'text';
    searchInput.placeholder = trs('Search…');
    searchInput.style.cssText = 'width:100%;box-sizing:border-box;padding:5px 8px;border:1px solid var(--border-color);border-radius:4px;font-size:13px;outline:none;';
    searchWrap.appendChild(searchInput);

    // Grid
    const grid = new ui.Grid();
    grid.setProperty('multiSelect', false);
    grid.setProperty('hideToolbar', true);
    grid.setProperty('highlightRow', true);
    grid.setProperty('keyboard', true);
    grid.setHeaders([
      { key: this._codeField, label: trs('Code'), hidden: true },
      { key: this._nameField, label: trs('Name') },
    ]);

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;height:100%;';
    body.appendChild(searchWrap);
    body.appendChild(grid.element);
    grid.element.style.flex = '1';
    dialog.setContent(body);

    // Кнопки
    const footer = dialog.getFooter();
    footer.innerHTML = '';

    const doSelect = () => {
      const idx = grid.currentRow;
      if (idx < 0 || !this._filtered[idx]) return;
      const row  = this._filtered[idx];
      const code = row[this._codeField];
      const name = row[this._nameField];
      dialog.hide();
      onSelect(code, name);
    };

    const selBtn = new ui.Button(trs('Select'), doSelect);
    selBtn.element.classList.add('primary');
    const cancelBtn = new ui.Button(trs('Cancel'), () => dialog.hide());
    footer.appendChild(selBtn.element);
    footer.appendChild(cancelBtn.element);

    // Клавиатура
    dialog.element.addEventListener('keydown', e => {
      if (e.key === 'Enter')  { e.preventDefault(); doSelect(); }
      if (e.key === 'Escape') { dialog.hide(); }
    });

    grid.on('rowDoubleClick', doSelect);

    // Поиск всегда по this._allRows — слушатель добавляется один раз здесь,
    // не внутри _loadData, чтобы не зависеть от момента завершения запроса
    const applySearch = () => {
      const q = searchInput.value.toLowerCase();
      this._filtered = q
        ? this._allRows.filter(row =>
            String(row[this._nameField] || '').toLowerCase().includes(q) ||
            String(row[this._codeField] || '').toLowerCase().includes(q)
          )
        : [...this._allRows];
      grid.setRows(this._filtered);
    };
    searchInput.addEventListener('input', applySearch);

    // Загрузка данных
    this._loadData(grid, applySearch);

    dialog.show();
    setTimeout(() => searchInput.focus(), 150);
  }

  async _loadData(grid, applySearch) {
    try {
      const r = await apiCall('get_reference_data', {
        table: this._table, search: '', limit: 500,
      });
      const raw = r.success ? r.data : null;
      this._allRows = Array.isArray(raw) ? raw : (raw?.data || []);
      this._filtered = [...this._allRows];
      // Применяем текущий текст поиска (если пользователь уже что-то ввёл)
      applySearch();
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }
}
