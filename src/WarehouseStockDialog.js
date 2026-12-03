/**
 * WarehouseStockDialog — выбор товара из остатков склада (ms_skl).
 * Аналог FmSKLAD.pas: присутствие на складе + исторический режим (RBTs toggle).
 *
 * Общий компонент для DokRasDialog (Expenditure/Selling/Discount) и
 * DokStoDialog (Workshop/STO) — раньше был задублирован в обоих файлах
 * (независимо разошедшиеся копии), консолидирован в один источник.
 *
 * Раскраска: жёлто-зелёный = уже в документе (kol_in_doc>0),
 *            зелёный = есть резерв, красный шрифт = серийные номера.
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum, esc } from './docUtils.js';
import { trs } from './i18n.js';

export class WarehouseStockDialog {
  /**
   * @param {number}   nmSk     — код склада-источника (nm_sk)
   * @param {string}   dtDk     — дата документа (для исторического режима)
   * @param {number}   nmZpd    — PK документа (nm_zp из ms_dok) — для подсветки уже выбранных
   * @param {function} onSelect   — вызывается с полной строкой ms_skl
   * @param {number|object} [kdImFilter] — если задан, показывать только этот товар
   *                                  (используется кнопкой "Order" — выбор со
   *                                  склада строго под открытую позицию заказа).
   *                                  Можно передать число (kd_im) либо объект
   *                                  { kdIm, itemName, orderNum } — второе даёт
   *                                  панели активных фильтров показать, ПОЧЕМУ
   *                                  список ограничен (не только чем).
   * @param {object}   [opts]
   * @param {boolean}  [opts.closeOnSelect] — закрывать диалог сразу после выбора
   *                                  строки (нужно DokStoDialog: там одна строка
   *                                  за раз). По умолчанию false — DokRasDialog
   *                                  оставляет диалог открытым, чтобы можно было
   *                                  добавить в документ несколько позиций подряд.
   */
  constructor(nmSk, dtDk, nmZpd, onSelect, kdImFilter = 0, opts = {}) {
    this.nmSk       = nmSk;
    this.dtDk       = dtDk;
    this.nmZpd      = nmZpd;
    this.onSelect   = onSelect;
    const ctx = (kdImFilter && typeof kdImFilter === 'object') ? kdImFilter : { kdIm: kdImFilter || 0 };
    this.kdImFilter = ctx.kdIm || 0;
    this.filterItemName = ctx.itemName || '';
    this.filterOrderNum  = ctx.orderNum || '';
    this.closeOnSelect = !!opts.closeOnSelect;
    this._showAll   = false;
    this.rows       = [];
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[507] Select from Warehouse Stock'));
    const w = Math.min(Math.floor(window.innerWidth * 0.82), 1060);
    const h = Math.min(Math.floor(window.innerHeight * 0.78), 660);
    this.dialog.setWidth(w + 'px');
    this.dialog.setHeight(h + 'px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── toolbar: search ──────────────────────────────────────────────────
    const bar = document.createElement('div');
    bar.style.cssText = 'display:flex;gap:8px;padding:8px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0;align-items:center';

    this._search = new ui.Input();
    this._search.element.placeholder = trs('Search by name or part #… (Enter to search)');
    this._search.element.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        this._applyFilter();
        setTimeout(() => this.grid.element?.querySelector('table')?.focus(), 50);
      }
    });

    bar.appendChild(this._search.element);

    // Full — сброс всех фильтров разом (поиск + привязка к заказу/товару).
    // Пользователи почти всегда сначала ищут конкретную строку через фильтры,
    // но регулярно хотят вернуться к полному складу — это должно быть одной кнопкой.
    const fullBtn = new ui.Button(trs('Full'), () => this._onFullReset());
    fullBtn.element.title = trs('Clear all filters — show entire warehouse');
    bar.appendChild(fullBtn.element);

    wrap.appendChild(bar);

    // ── активные фильтры: явно видно, чем сейчас ограничен список склада
    // (заказ/товар — заданы контекстом вызова; поиск — вводится тут же) ──
    this._filterBar = document.createElement('div');
    this._filterBar.style.cssText = 'padding:6px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0;font-size:12px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;background:var(--bg-panel)';
    wrap.appendChild(this._filterBar);

    // ── grid — колонки как в FmSKLAD.dfm ─────────────────────────────────
    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setProperty('hideToolbar', true);  // скрыть встроенный поиск Grid
    this.grid.setHeaders([
      { key: 'nm_im',      label: trs('Item'),      width: '260px' },
      { key: 'kd_st',      label: trs('Code'),      width: '110px' },
      { key: 'ed_iz',      label: trs('Unit'),      width: '44px'  },
      { key: 'qty',        label: trs('Qty'),        width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'price',      label: trs('Price'),      width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'kol_rzm',    label: trs('Reserved'),   width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'kdps',       label: trs('Company'),    width: '160px' },
      { key: 'dt_prs',     label: trs('Date(In)'),   width: '90px' },
      { key: 'dt_god',     label: trs('Expiry'),     width: '90px' },
    ]);

    // Раскраска: синий шрифт/недоступно = партия поступила ПОСЛЕ даты документа
    //            (видна только в режиме Full, выбрать нельзя — см. _select()).
    //            Серый текст (var(--text-muted)) был слишком незаметен — синий выделяется
    //            на фоне остальных строк (жёлтых/зелёных/чёрных).
    //            жёлто-зелёный = уже в документе (kol_in_doc > 0, как kol_ms в FmSKLAD),
    //            зелёный = есть резерв, красный шрифт = серийные номера.
    this.grid.setRowStyle((row) => {
      if (row._unavailable) {
        return { backgroundColor: 'var(--border-color)', color: 'var(--primary-color)', fontStyle: 'italic' };
      }
      if (parseFloat(row.kol_in_doc || 0) > 0) {
        return { backgroundColor: 'var(--bg-warning-subtle)' };
      }
      if (parseFloat(row.kol_rzm || 0) > 0 || parseFloat(row.kol_rzs || 0) > 0) {
        return { backgroundColor: 'var(--bg-success-subtle)' };
      }
      if (parseInt(row.pr_aa || 0) > 0) {
        return { color: 'var(--error-color)' };
      }
      return null;
    });

    this.grid.on('rowDoubleClick', () => this._select());

    const gw = document.createElement('div');
    gw.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
    gw.appendChild(this.grid.element);
    wrap.appendChild(gw);

    this._status = new ui.Label(trs('Loading…'));
    this._status.element.className = 'dpri-status';
    wrap.appendChild(this._status.element);

    this.dialog.setContent(wrap);
    this.dialog.setFillSpace(true);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';

    const selBtn = new ui.Button(trs('Add to Document'), () => this._select());
    selBtn.setType('primary');
    selBtn.setFKey('Ins');

    const cancelBtn = new ui.Button(trs('Close'), () => this.dialog.hide());
    cancelBtn.setFKey('Esc');

    footer.appendChild(selBtn.element);
    footer.appendChild(cancelBtn.element);
  }

  _applyFilter() {
    const q = this._search.getValue().toLowerCase().trim();
    const filtered = q
      ? this.rows.filter(r => (r.nm_im || '').toLowerCase().includes(q) || (r.kd_st || '').toLowerCase().includes(q))
      : this.rows;
    this.grid.setRows(filtered);
    this._status.element.textContent = trs('{shown} / {total} items').replace('{shown}', filtered.length).replace('{total}', this.rows.length);
    this._filtered = filtered;
    this._renderFilterBar();
  }

  // Full — сбрасывает поиск и привязку к заказу/товару, И показывает партии,
  // поступившие ПОСЛЕ даты документа (обычно скрыты backend-фильтром dt_prs<=dt_dk).
  // Идея: пользователь ищет товар, не находит, не понимает почему — Full
  // показывает вообще весь склад, а "недоступные по дате" строки видно
  // серым/курсивом, а не молча выброшенными из списка.
  _onFullReset() {
    this._search.setValue('');
    this.kdImFilter = 0;
    this.filterItemName = '';
    this.filterOrderNum = '';
    this._showAll = true;
    this._loadStock();
  }

  // Явный список всех ограничений, применённых к текущему виду склада —
  // и заданных контекстом вызова (заказ/товар), и введённых тут же (поиск).
  // Без этого непонятно, ПОЧЕМУ список короче, чем весь склад.
  _renderFilterBar() {
    const chips = [];
    const chip = (label, value, color) => {
      const el = document.createElement('span');
      el.style.cssText = `display:inline-flex;gap:4px;padding:2px 8px;border-radius:10px;background:${color};color:#fff;white-space:nowrap`;
      el.innerHTML = `<b>${esc(label)}:</b> ${esc(value)}`;
      return el;
    };
    if (this.dtDk) {
      chips.push(this._showAll
        ? chip('Stock as of', `${this.dtDk} (Full: later arrivals shown greyed out, not selectable)`, '#595959')
        : chip('Stock as of', this.dtDk, '#595959'));
    }
    if (this.filterOrderNum) chips.push(chip('Order', `#${this.filterOrderNum}`, 'var(--primary-color)'));
    if (this.kdImFilter) chips.push(chip('Item locked', this.filterItemName || `#${this.kdImFilter}`, '#722ed1'));
    const q = this._search?.getValue().trim();
    if (q) chips.push(chip('Search', `"${q}"`, '#13a394'));

    this._filterBar.innerHTML = '';
    if (!chips.length) {
      const none = document.createElement('span');
      none.style.cssText = 'color:var(--text-muted)';
      none.textContent = trs('No filters applied — showing all warehouse stock');
      this._filterBar.appendChild(none);
      return;
    }
    const lbl = document.createElement('span');
    lbl.style.cssText = 'color:var(--text-muted);font-weight:600';
    lbl.textContent = trs('Active filters:');
    this._filterBar.appendChild(lbl);
    chips.forEach(c => this._filterBar.appendChild(c));
  }

  async _loadStock() {
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_warehouse_stock', {
        nm_sk:  this.nmSk,
        // В режиме Full не передаём dt_dk backend'у — получаем вообще весь
        // склад, включая партии позже даты документа; "недоступность"
        // вычисляем на клиенте (this.dtDk у нас всё равно есть) для раскраски.
        dt_dk:  this._showAll ? '' : (this.dtDk || ''),
        nm_zpd: this.nmZpd || 0,
      });
      if (!r.success) throw new Error(r.error);
      let rows = this.kdImFilter
        ? (r.data || []).filter(row => (row.kd_im || 0) == this.kdImFilter)
        : (r.data || []);
      if (this.dtDk) {
        rows = rows.map(row => ({ ...row, _unavailable: !!(row.dt_prs && row.dt_prs > this.dtDk) }));
      }
      this.rows = rows;
      this._filtered = this.rows;
      this.grid.setRows(this.rows);
      const unavailableCount = rows.filter(r2 => r2._unavailable).length;
      this._status.element.textContent = unavailableCount
        ? `${this.rows.length} items (${unavailableCount} greyed out — arrived after document date)`
        : `${this.rows.length} items`;
      this._renderFilterBar();
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  async show() {
    this.dialog.show();
    await this._loadStock();
    setTimeout(() => this._search.element.focus(), 100);
  }

  _select() {
    const idx = this.grid.currentRow;
    const src = this._filtered || this.rows;
    const row = idx >= 0 ? src[idx] : null;
    if (!row) { ui.Dialog.alert(trs('Select'), trs('Select an item first')); return; }
    if (row._unavailable) {
      ui.Dialog.alert(trs('Not available'),
        trs('This batch arrived {date}, after the document date ({docDate}). It cannot be used for this document.').replace('{date}', row.dt_prs).replace('{docDate}', this.dtDk));
      return;
    }
    if (this.closeOnSelect) this.dialog.hide();
    this.onSelect(row);
  }
}
