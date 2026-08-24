/**
 * DokRasDialog — форма документа расхода / продажи / скидки.
 *
 * kd_op = '2'  Expenditure  — перемещение со склада: склад FROM → склад TO,
 *                              указывается получатель (ou_sk). pr_op = '-'.
 * kd_op = '5'  Selling      — продажа клиенту (kd_ps). pr_op = '-'.
 * kd_op = '9'  Discount     — корректировка/скидка без привязки к складу.
 *
 * Аналог FmDOKRAS.pas + FmSKLAD.pas:
 *   GOSKLAD      → WarehouseStockDialog (выбор из ms_skl)
 *   QtyDialog    → ввод кол-ва/цены после выбора позиции
 *   Processing   → processExpenditure / processDiscount (OBRRASD / OBRYCND)
 *   Options menu → SumsDialog, ReservationDialog, SerialNumberDialog, ...
 *
 * Раскраска строк:
 *   WarehouseStockDialog: зелёный фон = есть резервирование (kol_rzm>0 или kol_rzs>0),
 *                          красный шрифт = серийные номера (pr_aa>0)
 *   Основной грид: cyan фон = неактивная строка (st_dk='0')
 */

import * as ui from './UIKit/index.js';
import { processDocument }          from './processing.js';
import { addHelpButton }            from './helpSystem.js';
import { apiPost, fmtNum, hrow, makeDocToolbar } from './docUtils.js';
import { SerialNumberDialog }       from './SerialNumberDialog.js';
import { SerialPickDialog }         from './SerialPickDialog.js';
import { ReportPriDialog }          from './ReportPriDialog.js';
import { ReservationDialog }        from './ReservationDialog.js';
import { SumsDialog }               from './SumsDialog.js';
import { acsFeature }               from './access.js';
import { HistoryDialog }            from './HistoryDialog.js';
import { trs } from './i18n.js';

// ── конфиг по типу ────────────────────────────────────────────────────────

const CONFIGS = {
  '2': { title: 'Expenditure', showWarehouseTo: true,  showPartner: true,  partnerLabel: 'Recipient' },
  '5': { title: 'Selling',     showWarehouseTo: false, showPartner: true,  partnerLabel: 'Customer'  },
  '9': { title: 'Discount',    showWarehouseTo: false, showPartner: false, partnerLabel: ''           },
};

// ── WarehouseStockDialog — выбор товара из остатков склада ───────────────
// Аналог FmSKLAD.pas: присутствие на складе + исторический режим (RBTs toggle).
// Раскраска: жёлто-зелёный = уже в документе (kol_in_doc>0),
//            зелёный = есть резерв, красный шрифт = серийные номера.

class WarehouseStockDialog {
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
   */
  constructor(nmSk, dtDk, nmZpd, onSelect, kdImFilter = 0) {
    this.nmSk       = nmSk;
    this.dtDk       = dtDk;
    this.nmZpd      = nmZpd;
    this.onSelect   = onSelect;
    const ctx = (kdImFilter && typeof kdImFilter === 'object') ? kdImFilter : { kdIm: kdImFilter || 0 };
    this.kdImFilter = ctx.kdIm || 0;
    this.filterItemName = ctx.itemName || '';
    this.filterOrderNum  = ctx.orderNum || '';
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
      el.innerHTML = `<b>${label}:</b> ${value}`;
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
    this.onSelect(row);  // не закрываем — можно добавить несколько позиций
  }
}

// ── OrderStockDialog — выбор открытой строки заказа (Orders/F3) ──────────
// «Нам заказали» (ms_zak/ms_opz) — справочная подсистема, не документ.
// Показывает позиции с остатком к отгрузке (kl_zk - kl_sk > 0). После выбора
// строки открывается склад (WarehouseStockDialog), отфильтрованный по этому
// товару — физическую партию для отгрузки всё равно берём со склада.

class OrderStockDialog {
  // nmZak: если в шапке документа указан заказ — показываем строки только
  // этого заказа (жёсткий фильтр). Если не указан — строки могут относиться
  // к разным открытым заказам этого клиента (прежнее поведение).
  constructor(kdPs, onSelect, nmZak) {
    this.kdPs     = kdPs || 0;
    this.nmZak    = nmZak || '';
    this.onSelect = onSelect;
    this.rows     = [];
    this._build();
  }

  _build() {
    const title = this.nmZak ? `[509] ${trs('Open Order Positions')} — ${trs('Order')} #${this.nmZak}` : `[509] ${trs('Open Order Positions')}`;
    this.dialog = new ui.Dialog(title);
    this.dialog.setWidth('820px');
    this.dialog.setHeight('520px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';

    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setProperty('hideToolbar', true);
    this.grid.setHeaders([
      { key: 'nm_zak',    label: trs('Order #'),   width: '70px' },
      { key: 'customer',  label: trs('Customer'),  width: '180px' },
      { key: 'nm_im',     label: trs('Item'),      width: '220px' },
      { key: 'kd_st',     label: trs('Code'),      width: '90px' },
      { key: 'kl_zk',     label: trs('Requested'), width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'kl_sk',     label: trs('Shipped'),   width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'remaining', label: trs('Remaining'), width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
    ]);
    this.grid.on('rowDoubleClick', () => this._select());

    const gw = document.createElement('div');
    gw.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
    gw.appendChild(this.grid.element);
    wrap.appendChild(gw);

    this._status = new ui.Label(trs('Loading…'));
    wrap.appendChild(this._status.element);

    this.dialog.setContent(wrap);
    this.dialog.setFillSpace(true);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const selBtn = new ui.Button(trs('Select'), () => this._select());
    selBtn.setType('primary');
    selBtn.setFKey('Enter');
    const cancelBtn = new ui.Button(trs('Close'), () => this.dialog.hide());
    cancelBtn.setFKey('Esc');
    footer.append(selBtn.element, cancelBtn.element);
  }

  async show() {
    this.dialog.show();
    try {
      const params = {};
      if (this.kdPs) params.kd_ps = this.kdPs;
      if (this.nmZak) params.nm_zak = this.nmZak;
      const r = await apiPost('get_open_order_lines', params);
      if (!r.success) throw new Error(r.error);
      this.rows = r.data || [];
      this.grid.setRows(this.rows);
      this._status.element.textContent = trs('{count} open position(s)').replace('{count}', this.rows.length);
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  _select() {
    const idx = this.grid.currentRow;
    const row = idx >= 0 ? this.rows[idx] : null;
    if (!row) { ui.Dialog.alert(trs('Select'), trs('Select an order position first')); return; }
    this.dialog.hide();
    this.onSelect(row);
  }
}

// ── MassRevaluationDialog — массовая уценка/наценка (Discount, kd_op=9) ───
// В старой программе (FmDOKRAS.pas) строки уценки добавлялись по одной через
// тот же склад, что и расход/продажа — для одной позиции этого достаточно.
// Здесь — расширение поверх того же принципа: расширенный запрос отбирает
// СРАЗУ НЕСКОЛЬКО партий (по названию/группе/поставщику), после чего единый
// параметр наценки/уценки (-%, +%, прямая цена) применяется ко всем найденным
// партиям разом — тонкость, которой не было в старой программе, но нужна
// при переоценке целой товарной группы или партии от одного поставщика.
// ── MassRevalCriteriaDialog — ввод критериев поиска для Mass Revaluation ───
// Отдельное модальное окно (открывается кнопкой Find на MassRevaluationDialog),
// не встроено прямо в форму — сама форма показывает только сводку выбранных
// критериев (см. MassRevaluationDialog._renderCriteriaSummary). OK возвращает
// критерии наружу (в т.ч. label'ы группы/поставщика — для сводки, не только
// коды) и запускает поиск; Cancel закрывает без изменений.

class MassRevalCriteriaDialog {
  constructor(initial, onOk) {
    this._initial = initial;
    this._onOk = onOk;
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[511] Search Criteria'));
    this.dialog.setWidth('420px');

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:12px';

    const LBL = 'width:90px;flex-shrink:0;font-size:13px;color:var(--text-secondary);';
    const row = (labelText, el) => {
      const r = document.createElement('div');
      r.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = new ui.Label(labelText);
      lbl.element.style.cssText = LBL;
      el.style.flex = '1';
      r.append(lbl.element, el);
      return r;
    };

    // Товар — Combo с точным выбором ИЗ справочника (sprim), не текстовый
    // LIKE-поиск. Раньше одно поле искало и по названию, и по коду сразу —
    // по просьбе пользователя разделено: здесь точный товар, код — отдельным
    // текстовым полем ниже (LIKE, может матчить несколько партий одного кода).
    this._item = new ui.Combo('Type to search item...');
    this._item.setMinChars(1);
    this._itemSelected = this._initial.kd_im
      ? { kd_im: this._initial.kd_im, label: this._initial.kd_im_label }
      : null;
    body.appendChild(row(trs('Item'), this._item.element));

    this._code = new ui.Input();
    this._code.element.placeholder = trs('Code contains…');
    this._code.setValue(this._initial.code || '');
    body.appendChild(row(trs('Code'), this._code.element));

    // Combo, не Dropdown — справочники группы/поставщика могут быть длинными
    // списками, Dropdown умеет только раскрыть весь список, набрать текст для
    // фильтрации нельзя (в отличие от Item выше, который уже был Combo).
    this._group = new ui.Combo('Type to search group...');
    this._group.setMinChars(1);
    body.appendChild(row(trs('Group'), this._group.element));

    this._supplier = new ui.Combo('Type to search supplier...');
    this._supplier.setMinChars(1);
    body.appendChild(row(trs('Supplier'), this._supplier.element));

    this._expiryBefore = new ui.Input();
    this._expiryBefore.element.type = 'date';
    this._expiryBefore.setValue(this._initial.dt_god_before || '');
    body.appendChild(row(trs('Expiring by'), this._expiryBefore.element));

    this.dialog.setContent(body);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const okBtn = new ui.Button(trs('Find'), () => this._confirm());
    okBtn.setType('primary');
    okBtn.setFKey('Enter');
    const cancelBtn = new ui.Button(trs('Cancel'), () => this.dialog.hide());
    cancelBtn.setFKey('Esc');
    footer.append(okBtn.element, cancelBtn.element);

    this._loadOptions();
  }

  async _loadOptions() {
    try {
      const [gr, sp, im] = await Promise.all([
        apiPost('get_reference_data', { table: 'sprig', limit: 1000 }),
        apiPost('get_reference_data', { table: 'sprps', limit: 1000 }),
        apiPost('get_reference_data', { table: 'sprim', limit: 2000 }),
      ]);
      // Combo не Dropdown — как и у Item, набранный текст сам по себе не
      // равен выбору (setProperty('value') перезаписывается на каждый ввод
      // символа), надёжный источник истины — событие change при клике по
      // варианту из списка, не getValue()/getOptions() после факта.
      const groups = gr?.data?.data || gr?.data || [];
      this._group.setOptions([{ value: 0, label: trs('Any group') }, ...groups.map(g => ({ value: g.kd_ig, label: g.im_ig || `#${g.kd_ig}` }))]);
      this._groupSelected = this._initial.kd_ig
        ? { value: this._initial.kd_ig, label: this._initial.kd_ig_label }
        : null;
      if (this._initial.kd_ig) this._group.setValue(this._initial.kd_ig);
      this._group.on('change', ({ value, label }) => {
        this._groupSelected = value ? { value, label } : null;
      });

      const suppliers = sp?.data?.data || sp?.data || [];
      this._supplier.setOptions([{ value: 0, label: trs('Any supplier') }, ...suppliers.map(s => ({ value: s.kd_ps, label: s.im_ps || `#${s.kd_ps}` }))]);
      this._supplierSelected = this._initial.kd_ps
        ? { value: this._initial.kd_ps, label: this._initial.kd_ps_label }
        : null;
      if (this._initial.kd_ps) this._supplier.setValue(this._initial.kd_ps);
      this._supplier.on('change', ({ value, label }) => {
        this._supplierSelected = value ? { value, label } : null;
      });

      const items = im?.data?.data || im?.data || [];
      this._item.setOptions(items.map(x => ({
        value: x.kd_im,
        label: (x.im_tb || x.im_tb2 || `#${x.kd_im}`) + (x.kd_st ? ` (${x.kd_st})` : ''),
        item: x,
      })));
      if (this._initial.kd_im) this._item.setValue(this._initial.kd_im);
      this._item.on('change', ({ option }) => {
        this._itemSelected = option ? { kd_im: option.item.kd_im, label: option.label } : null;
      });
    } catch {
      // справочники недоступны — фильтры по товару/группе/поставщику просто
      // не сработают, поиск по коду/дате всё равно работает
    }
  }

  _confirm() {
    this.dialog.hide();
    this._onOk({
      kd_im: this._itemSelected?.kd_im || 0, kd_im_label: this._itemSelected?.label || '',
      code: this._code.getValue().trim(),
      kd_ig: this._groupSelected?.value || 0, kd_ig_label: this._groupSelected?.label || '',
      kd_ps: this._supplierSelected?.value || 0, kd_ps_label: this._supplierSelected?.label || '',
      dt_god_before: this._expiryBefore.getValue() || '',
    });
  }

  show() { this.dialog.show(); }
}

// ── PriceAdjustmentDialog — параметр уценки/наценки для Preview ───────────
// Раньше жил в MassRevalCriteriaDialog вместе с процентом и Direct price
// видимыми одновременно — было неочевидно, какое из двух полей реально
// применяется. Здесь ОДИН RadioButton (взаимоисключающий выбор: −%, +%,
// Direct price) и ОДИН value-инпут, чей смысл однозначно определяется
// выбранным радио — никакой двусмысленности "что из двух победит".
// Не относится к критериям поиска (не влияет на Find) — открывается только
// кнопкой Preview на MassRevaluationDialog, прямо перед пересчётом new_price.

class PriceAdjustmentDialog {
  constructor(initial, onOk) {
    this._initial = initial;
    this._onOk = onOk;
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[512] Price Adjustment'));
    this.dialog.setWidth('340px');

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:12px';

    this._mode = new ui.RadioButton();
    this._mode.setOptions([
      { value: 'down',   label: trs('− % (markdown)') },
      { value: 'up',     label: trs('+ % (markup)') },
      { value: 'direct', label: trs('Direct price') },
    ]);
    this._mode.setValue(this._initial.mode || 'down');
    body.appendChild(this._mode.element);

    const valueRow = document.createElement('div');
    valueRow.style.cssText = 'display:flex;align-items:center;gap:8px';
    this._valueLabel = new ui.Label('');
    this._valueLabel.element.style.cssText = 'font-size:13px;color:var(--text-secondary);width:80px;flex-shrink:0';
    this._value = new ui.Input();
    this._value.element.type = 'number';
    this._value.element.step = 'any';
    this._value.element.style.flex = '1';
    this._value.setValue(String(this._initial.value ?? 10));
    valueRow.append(this._valueLabel.element, this._value.element);
    body.appendChild(valueRow);

    // Подпись поля меняется вместе с выбранным радио — "% скидки"/"% наценки"/
    // "новая цена" — то же взаимоисключение, продублированное текстом, не
    // только положением радио-кнопки.
    const updateValueLabel = () => {
      const m = this._mode.getValue();
      this._valueLabel.element.textContent = m === 'direct' ? trs('New price') : trs('Percent');
    };
    this._mode.on('change', updateValueLabel);
    updateValueLabel();

    this.dialog.setContent(body);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const okBtn = new ui.Button(trs('Preview'), () => this._confirm());
    okBtn.setType('primary');
    okBtn.setFKey('Enter');
    const cancelBtn = new ui.Button(trs('Cancel'), () => this.dialog.hide());
    cancelBtn.setFKey('Esc');
    footer.append(okBtn.element, cancelBtn.element);
  }

  _confirm() {
    this.dialog.hide();
    this._onOk({
      mode: this._mode.getValue(),
      value: parseFloat(this._value.getValue()) || 0,
    });
  }

  show() { this.dialog.show(); }
}

class MassRevaluationDialog {
  constructor(nmSk, onApply) {
    this.nmSk    = nmSk;
    this.onApply = onApply;
    this.rows    = [];       // текущий результат запроса (сырые ms_skl-строки)
    // Критерии поиска — вводятся в отдельном модальном окне
    // (MassRevalCriteriaDialog), здесь только хранятся + показываются сводкой.
    this._criteria = {
      kd_im: 0, kd_im_label: '', code: '',
      kd_ig: 0, kd_ig_label: '', kd_ps: 0, kd_ps_label: '',
      dt_god_before: '',
    };
    // Параметр уценки/наценки — отдельно от критериев поиска (не влияет на
    // Find), задаётся в PriceAdjustmentDialog по кнопке Preview.
    this._adjustment = { mode: 'down', value: 10 };
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[510] Mass Revaluation'));
    const w = Math.min(Math.floor(window.innerWidth * 0.85), 1100);
    const h = Math.min(Math.floor(window.innerHeight * 0.82), 700);
    this.dialog.setWidth(w + 'px');
    this.dialog.setHeight(h + 'px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── сводка активных критериев поиска (только вывод — ввод в модалке) ────
    const criteriaBar = document.createElement('div');
    criteriaBar.style.cssText = 'padding:8px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0;font-size:12px;color:var(--text-secondary);background:var(--bg-panel)';
    this._criteriaSummary = criteriaBar;
    wrap.appendChild(criteriaBar);

    // Preview открывает PriceAdjustmentDialog (параметр уценки/наценки —
    // отдельная модалка, не критерий поиска) и сразу пересчитывает new_price
    // по её результату. Сводка выбранного параметра — рядом с кнопкой.
    const adjBar = document.createElement('div');
    adjBar.style.cssText = 'display:flex;gap:12px;padding:8px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0;align-items:center;background:var(--bg-panel)';
    const previewBtn = new ui.Button(trs('Preview'), () => this._onPreview());
    adjBar.appendChild(previewBtn.element);
    this._adjustmentSummary = new ui.Label('');
    this._adjustmentSummary.element.style.cssText = 'font-size:12px;color:var(--text-secondary)';
    adjBar.appendChild(this._adjustmentSummary.element);
    wrap.appendChild(adjBar);

    // ── результат + предпросмотр новой цены ────────────────────────────────
    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('hideToolbar', true);
    this.grid.setHeaders([
      { key: 'nm_im',    label: trs('Item'),       width: '240px' },
      { key: 'kd_st',    label: trs('Code'),       width: '100px' },
      { key: 'qty',      label: trs('Qty'),        width: '80px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'price',    label: trs('Old price'),  width: '90px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'new_price', label: trs('New price'), width: '90px', align: 'right', formatter: v => v == null ? '' : fmtNum(v, 2) },
      { key: 'kdps',     label: trs('Supplier'),   width: '160px' },
      { key: 'kdig',     label: trs('Group'),      width: '140px' },
      { key: 'dt_god',   label: trs('Expiry'),     width: '90px' },
    ]);

    const gw = document.createElement('div');
    gw.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
    gw.appendChild(this.grid.element);
    wrap.appendChild(gw);

    this._status = new ui.Label(trs('Set filters and click Find.'));
    wrap.appendChild(this._status.element);

    this.dialog.setContent(wrap);
    this.dialog.setFillSpace(true);

    // Find/Clear/Delete — внизу формы (уточняют результат поиска: Delete
    // убирает конкретную найденную строку из результата, не трогая базу —
    // "уточнение поиска руками", когда Find нашёл лишнее). Apply/Close справа
    // как обычно. Порядок слева направо: Find, Clear, Delete, Apply, Close.
    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const findBtn = new ui.Button(trs('Find'), () => this._onOpenCriteria());
    findBtn.setType('primary');
    const clearBtn = new ui.Button(trs('Clear'), () => this._onClearCriteria());
    const delBtn = new ui.Button(trs('Delete'), () => this._onDeleteRow());
    this._applyBtn = new ui.Button(trs('Apply to All Found'), () => this._apply());
    this._applyBtn.setType('primary');
    const cancelBtn = new ui.Button(trs('Close'), () => this.dialog.hide());
    cancelBtn.setFKey('Esc');
    footer.append(findBtn.element, clearBtn.element, delBtn.element, this._applyBtn.element, cancelBtn.element);

    this._renderCriteriaSummary();
    this._renderAdjustmentSummary();
  }

  // Сводка критериев на самой форме (только вывод) — ввод происходит в
  // отдельном модальном окне MassRevalCriteriaDialog, открываемом кнопкой Find.
  _renderCriteriaSummary() {
    const c = this._criteria;
    const parts = [];
    if (c.kd_im) parts.push(`Item: ${c.kd_im_label}`);
    if (c.code) parts.push(`Code: "${c.code}"`);
    if (c.kd_ig) parts.push(`Group: ${c.kd_ig_label}`);
    if (c.kd_ps) parts.push(`Supplier: ${c.kd_ps_label}`);
    if (c.dt_god_before) parts.push(`Expiring by: ${c.dt_god_before}`);
    this._criteriaSummary.textContent = parts.length ? 'Search criteria — ' + parts.join(' · ') : 'No search criteria set (Find will match all stock).';
  }

  // Кнопка Find — открывает модалку критериев; поиск запускается только
  // после явного OK в модалке (см. MassRevalCriteriaDialog), не сразу при клике.
  _onOpenCriteria() {
    new MassRevalCriteriaDialog(this._criteria, (updated) => {
      this._criteria = updated;
      this._renderCriteriaSummary();
      this._runQuery();
    }).show();
  }

  _onClearCriteria() {
    this._criteria = {
      kd_im: 0, kd_im_label: '', code: '',
      kd_ig: 0, kd_ig_label: '', kd_ps: 0, kd_ps_label: '',
      dt_god_before: '',
    };
    this._renderCriteriaSummary();
    this.rows = [];
    this.grid.setRows([]);
    this._status.element.textContent = trs('Set filters and click Find.');
  }

  // Delete — убрать конкретную найденную строку из результата (не из БД —
  // партия просто перестаёт участвовать в этой массовой уценке). Уточнение
  // поиска руками, когда Find/фильтры нашли что-то лишнее, но не хочется
  // подбирать более узкий запрос заново.
  _onDeleteRow() {
    const idx = this.grid.currentRow;
    if (idx < 0 || !this.rows[idx]) { ui.Dialog.alert(trs('Delete'), trs('Select a row first')); return; }
    const row = this.rows[idx];
    this.rows = this.rows.filter((_, i) => i !== idx);
    this.grid.setRows(this.rows);
    this._status.element.textContent = trs('Removed "{name}" — {count} batch(es) remaining').replace('{name}', row.nm_im || row.kd_im).replace('{count}', this.rows.length);
  }

  // Сводка выбранного параметра уценки/наценки — рядом с кнопкой Preview.
  _renderAdjustmentSummary() {
    const a = this._adjustment;
    const label = a.mode === 'direct'
      ? `Direct price ${fmtNum(a.value, 2)}`
      : `${a.mode === 'up' ? '+' : '−'}${fmtNum(a.value, 2)}%`;
    this._adjustmentSummary.setText(label);
  }

  // Preview — сначала спрашивает параметр уценки/наценки (отдельная модалка,
  // не критерий поиска), затем пересчитывает new_price по её результату.
  _onPreview() {
    if (!this.rows.length) { ui.Dialog.alert(trs('Preview'), trs('Run Find first')); return; }
    new PriceAdjustmentDialog(this._adjustment, (updated) => {
      this._adjustment = updated;
      this._renderAdjustmentSummary();
      this._computePreview();
    }).show();
  }

  async _runQuery() {
    this._status.element.textContent = trs('Searching…');
    try {
      const c = this._criteria;
      const r = await apiPost('find_stock_for_revaluation', {
        nm_sk:  this.nmSk,
        kd_im:  c.kd_im || 0,
        code:   c.code || '',
        kd_ig:  c.kd_ig || 0,
        kd_ps:  c.kd_ps || 0,
        dt_god_before: c.dt_god_before || '',
      });
      if (!r.success) throw new Error(r.error);
      this.rows = (r.data || []).map(row => ({ ...row, new_price: null }));
      this.grid.setRows(this.rows);
      this._status.element.textContent = trs('{count} batch(es) found — click Preview').replace('{count}', this.rows.length);
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  // Считает new_price для каждой найденной строки, не отправляя ничего на
  // сервер — пользователь должен увидеть результат ДО применения (массовая
  // операция, откатывать построчно неудобно). Параметр приходит из
  // PriceAdjustmentDialog (this._adjustment), не из критериев поиска.
  _computeNewPrice(oldPrice) {
    const mode = this._adjustment.mode;
    const val  = parseFloat(this._adjustment.value) || 0;
    if (mode === 'down')   return Math.max(0, round2(oldPrice * (1 - val / 100)));
    if (mode === 'up')     return round2(oldPrice * (1 + val / 100));
    return round2(val); // direct price
  }

  _computePreview() {
    if (!this.rows.length) { ui.Dialog.alert(trs('Preview'), trs('Run Find first')); return; }
    this.rows = this.rows.map(row => ({ ...row, new_price: this._computeNewPrice(parseFloat(row.price) || 0) }));
    this.grid.setRows(this.rows);
    this._status.element.textContent = trs('{count} batch(es) — preview ready, click Apply to All Found to create lines').replace('{count}', this.rows.length);
  }

  _apply() {
    if (!this.rows.length) { ui.Dialog.alert(trs('Apply'), trs('Run Find first')); return; }

    // Раньше здесь был молчаливый фолбэк — если Preview не нажимали, Apply
    // сам считал new_price с параметром уценки по умолчанию (-10%), никогда
    // не показывая PriceAdjustmentDialog. Это противоречит смыслу отдельного
    // шага Preview (пользователь должен явно увидеть и подтвердить параметр
    // ДО применения) — теперь вместо тихого расчёта требуем реального клика
    // по Preview.
    if (this.rows.some(r => r.new_price == null)) {
      ui.Dialog.alert(trs('Apply'), trs('Click Preview first to choose the price adjustment'));
      return;
    }

    // Нулевая новая цена почти всегда ошибка ввода (забыли Preview, ставка
    // -100% и т.п.), а не осознанная уценка "в ноль" — документ уценки с
    // ценой 0 портит себестоимость остатка молча. Блокируем Apply целиком
    // (см. core_principle_no_blocking — но это валидация ввода, не бизнес-
    // правило про наличие/резерв, там система действительно не блокирует).
    const zeroRows = this.rows.filter(r => !r.new_price || r.new_price <= 0);
    if (zeroRows.length) {
      ui.Dialog.alert(
        trs('Apply'),
        trs('{count} row(s) have zero/empty new price — fix the adjustment (Preview) or remove them (Delete) before applying:').replace('{count}', zeroRows.length) + '\n' +
        zeroRows.slice(0, 10).map(r => `• ${r.nm_im || r.kd_im}`).join('\n') +
        (zeroRows.length > 10 ? trs('\n… and {count} more').replace('{count}', zeroRows.length - 10) : '')
      );
      return;
    }

    ui.Dialog.confirm(
      trs('Create {count} revaluation line(s) in this document?').replace('{count}', this.rows.length),
      () => {
        this.dialog.hide();
        this.onApply(this.rows);
      }
    );
  }
}

function round2(v) { return Math.round(v * 100) / 100; }

// ── QtyDialog — ввод количества после выбора из склада ───────────────────
// Аналог FmZapKol.pas: ввод qty (klVib) и sale price (stVib).
// sm_op  = sale price (пользовательский ввод)
// sm_op1 = warehouse cost price (sm_tk из ms_skl, только чтение)

class QtyDialog {
  /**
   * @param {object}   item
   * @param {function} onConfirm
   * @param {object}   [orderContext] — если строка выбирается в счёт заказа
   *        (Orders/F3): { nm_zak, kl_zk (заказано), kl_sk (отгружено ранее) }.
   *        Показывает эти два поля для контроля перед вводом количества.
   */
  constructor(item, onConfirm, orderContext = null, presetQty = null, opts = {}) {
    this.item      = item;
    this.onConfirm = onConfirm;
    this.orderContext = orderContext;
    // Discount/revaluation (kd_op=9, OBRYCND): backend требует забирать партию
    // ЦЕЛИКОМ (NECESSARY TO CHOOSE ALL QUANTITY, см. process_discount_doc) —
    // qty всегда = остаток партии, не редактируется. Поля переименованы
    // Cost→Old price / Sale→New price, т.к. смысл другой: не наценка при
    // продаже, а фиксация новой учётной цены той же партии.
    this.discountMode = !!opts.discountMode;
    this.presetQty = this.discountMode ? parseFloat(item.qty) || 0 : presetQty;
    // onExceedsStock(totalQtyNeeded) — если задан, включает авто-добор с
    // других партий при нехватке в выбранной (см. _confirm()).
    this.onExceedsStock = opts.onExceedsStock || null;
    this._build();
  }

  _build() {
    this.dialog = new ui.Dialog(trs('[508] Enter Quantity'));
    this.dialog.setWidth('380px');

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:12px';

    const nameEl = document.createElement('div');
    nameEl.style.cssText = 'font-size:13px;font-weight:600;color:var(--text-primary);padding:4px 0;border-bottom:1px solid var(--border-color)';
    nameEl.textContent = this.item.nm_im || '';
    body.appendChild(nameEl);

    if (this.orderContext) {
      const oc = document.createElement('div');
      oc.style.cssText = 'font-size:12px;color:var(--text-secondary);background:var(--bg-info-subtle);border:1px solid var(--border-info-subtle);border-radius:4px;padding:6px 8px';
      const remaining = (parseFloat(this.orderContext.kl_zk) || 0) - (parseFloat(this.orderContext.kl_sk) || 0);
      oc.innerHTML =
        `Order #${this.orderContext.nm_zak}: ` +
        `Ordered <b>${fmtNum(this.orderContext.kl_zk, 4)}</b> · ` +
        `Shipped so far <b>${fmtNum(this.orderContext.kl_sk, 4)}</b> · ` +
        `Remaining <b>${fmtNum(remaining, 4)}</b>`;
      body.appendChild(oc);
    }

    const mkRow = (label, val, key, type = 'number', readOnly = false) => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;align-items:center;gap:8px';
      const lbl = new ui.Label(label);
      lbl.element.style.cssText = 'width:110px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
      const inp = new ui.Input();
      const inpEl = inp.element;
      if (type === 'number') { inpEl.type = 'number'; inpEl.step = 'any'; }
      if (readOnly) { inpEl.readOnly = true; inpEl.style.cssText = 'background:var(--bg-panel);color:var(--text-muted)'; }
      inp.setValue(val != null ? String(val) : '');
      row.appendChild(lbl.element); row.appendChild(inp.element);
      this[`_${key}`] = inp;
      return row;
    };

    body.appendChild(mkRow(trs('In stock'),    fmtNum(this.item.qty,   4), '_stock',  'text', true));
    body.appendChild(mkRow(this.discountMode ? 'Old price' : 'Cost price', fmtNum(this.item.price, 2), '_sm_op1', 'text', true));
    if (this.item.dt_god) body.appendChild(mkRow(trs('Expiry date'), this.item.dt_god, '_dt_god', 'text', true));
    body.appendChild(mkRow(trs('Qty'),
      this.presetQty != null ? String(this.presetQty) : '',
      'kol_op', 'number', this.presetQty != null));
    if (this.discountMode) {
      const hint = document.createElement('div');
      hint.style.cssText = 'font-size:11px;color:var(--text-muted);margin-top:-4px';
      hint.textContent = trs('Whole batch must be taken (cannot revalue part of a batch)');
      body.appendChild(hint);
    } else if (this.presetQty != null) {
      const hint = document.createElement('div');
      hint.style.cssText = 'font-size:11px;color:var(--text-muted);margin-top:-4px';
      hint.textContent = trs('Set by selected serial numbers — go back to change');
      body.appendChild(hint);
    }
    body.appendChild(mkRow(this.discountMode ? 'New price' : 'Sale price', this.item.price || '', 'sm_op'));
    body.appendChild(mkRow(trs('Unit'),        this.item.ed_iz || '',       'ed_iz',  'text'));

    this.dialog.setContent(body);

    const footer = this.dialog.getFooter();
    footer.innerHTML = '';

    const okBtn = new ui.Button(trs('OK'), () => this._confirm());
    okBtn.setType('primary');
    okBtn.setFKey('Enter');
    const cancelBtn = new ui.Button(trs('Cancel'), () => this.dialog.hide());
    cancelBtn.setFKey('Esc');
    footer.appendChild(okBtn.element);
    footer.appendChild(cancelBtn.element);

    // F2 = open document (справочник операций SPROPS для товара)
    this.dialog.element?.addEventListener('keydown', (e) => {
      if (e.key === 'F2') {
        e.preventDefault();
        this._onOpenDocument();
      }
    });
  }

  _onOpenDocument() {
    // Открытие справочника операций (OPS) для текущего товара
    ui.Dialog.alert(trs('Open Document'), trs('Not yet implemented (F2 — operations reference)'));
  }

  _confirm() {
    const kol = parseFloat(this._kol_op.getValue()) || 0;
    if (kol <= 0) { this._kol_op.element.focus(); ui.Dialog.alert(trs('Error'), trs('Enter quantity > 0')); return; }

    // Введено больше, чем есть в ЭТОЙ партии — вместо тихого превышения
    // (или беготни пользователя по другим строкам склада вручную) предлагаем
    // автоматически добрать с других партий этого же товара (FIFO), как в
    // старой программе (FMZAPKOL.PAS::NEklopExit — "AMOUNT IS MORE THAN REST.
    // CHOOSE SIMILAR ITEMS?"). Не применимо к discountMode (там партия всегда
    // целиком, ни о каком "добрать ещё" речи нет) и к presetQty (количество
    // уже зафиксировано выбранными серийными номерами).
    if (!this.discountMode && this.presetQty == null && this.onExceedsStock) {
      const avail = parseFloat(this.item.qty) || 0;
      if (kol > avail + 0.0001) {
        ui.Dialog.confirm(
          trs('Amount ({amount}) is more than in this batch ({avail}). Auto-pick the rest from other batches of the same item?').replace('{amount}', fmtNum(kol, 4)).replace('{avail}', fmtNum(avail, 4)),
          () => { this.dialog.hide(); this.onExceedsStock(kol); },
          () => { this._kol_op.setValue(String(avail)); this._kol_op.element.focus(); }
        );
        return;
      }
    }

    const smo  = parseFloat(this._sm_op.getValue()) || 0;
    const sm1  = parseFloat(this.item.price)   || 0;  // warehouse cost price → sm_op1
    this.onConfirm({
      kd_im:    this.item.kd_im,
      nm_im:    this.item.nm_im,
      kd_st:    this.item.kd_st    || '',
      kol_op:   kol,
      sm_op:    smo,                // sale price (пользовательский)
      sm_opdl:  0,
      sm_op1:   sm1,                // warehouse cost price
      sm_op1dl: parseFloat(this.item.price_dl) || 0,
      kol_op1:  parseFloat(this.item.qty)      || 0,  // исходный остаток склада
      ed_iz:    this._ed_iz.getValue()  || '',
      bs_iz:    parseFloat(this.item.bs_iz)    || 0,
      // dt_god едет вместе с партией без переввода — не показываем поле для
      // редактирования, при расходе/продаже её не меняют (только на приходе).
      dt_god:   this.item.dt_god   || '',
      // все поля ms_skl для передачи в ms_opr
      nm_zps:   this.item.nm_zp    || 0,
      nm_zpo:   this.item.nm_zpo   || 0,
      nm_zak:   this.item.nm_zak   || '',
      nm_par:   this.item.nm_par   || 0,
      kd_tg:    this.item.kd_tg    || 0,
      kd_kl:    this.item.kd_kl    || 0,
      kd_ps:    this.item.kd_ps    || 0,
      kd_ig:    this.item.kd_ig    || 0,
      kd_ds:    this.item.kd_ds    || 0,
      kd_md:    this.item.kd_md    || '',
      br_kod:   this.item.br_kod   || '',
      pr_aa:    this.item.pr_aa    || 0,
    });
    this.dialog.hide();
  }

  show() {
    this.dialog.show();
    setTimeout(() => this._kol_op.element.focus(), 100);
  }
}

// ── DokRasDialog ──────────────────────────────────────────────────────────

export class DokRasDialog {
  constructor(doc, onRefresh) {
    this.doc       = doc;
    this.onRefresh = onRefresh;
    this.lines     = [];
    this.cfg       = CONFIGS[String(doc.kd_op)] || CONFIGS['2'];
    this._build();
  }

  _build() {
    const { doc, cfg } = this;
    this.dialog = new ui.Dialog(`[102] ${trs(cfg.title)}  №${doc.document_code}  ${doc.document_date}`);
    this.dialog.setProperty('autoFocus', false);

    // Discount — уже (меньше колонок, нет Products-панели, см. грид ниже);
    // остальные типы (Expenditure/Selling) — как раньше, широкая форма.
    const isDiscountDoc = doc.kd_op === '9';
    const w = Math.min(Math.floor(window.innerWidth  * (isDiscountDoc ? 0.6 : 0.88)), isDiscountDoc ? 820 : 1200);
    const h = Math.min(Math.floor(window.innerHeight * 0.85), 740);
    this.dialog.setWidth(w + 'px');
    this.dialog.setHeight(h + 'px');

    const wrap = document.createElement('div');
    wrap.className = 'dpri-wrap';

    // ── toolbar ──────────────────────────────────────────────────────────
    const nyi = (name) => () => ui.Dialog.alert(name, trs('Not yet implemented'));

    const toolbar = makeDocToolbar([
      { label: trs('Processing'), onClick: () => processDocument(doc, () => { this.onRefresh?.(); this.dialog.hide(); }), title: trs('Process document (OBRRASD / OBRYCND)') },
      { label: trs('Reports'),    onClick: () => this._onReports(),  title: trs('Print / export document') },
    ]);

    // Options ▾ — filtered by access
    this._optMenu = new ui.DropdownMenu(trs('Options'));

    if (acsFeature('charges'))        this._optMenu.addItem(trs('Charges'),        () => this._onSums());
    this._optMenu.addItem(trs('---'));
    if (acsFeature('serial_numbers')) this._optMenu.addItem(trs('Serial Numbers'), () => this._onSerialNumber());
    // "Reservation → All" убран — агрегированного вида по всем строкам
    // документа не существует, ReservationDialog умеет работать только с
    // одной строкой (см. [[reservation_tools_backlog]] в памяти — вынести
    // в отдельный инструмент Tools → Reservations).
    if (acsFeature('reservation'))   this._optMenu.addItem(trs('Reservation'), () => this._onReservation());
    if (acsFeature('location'))       this._optMenu.addItem(trs('Location'), () => {
      const line = this._currentLine();
      if (line) import('./LocationDialog.js').then(m => new m.LocationDialog(this.doc, line, () => this._loadLines()).show());
      else ui.Dialog.alert(trs('Location'), trs('Select a line first'));
    });
    this._optMenu.addItem(trs('---'));
    if (acsFeature('personal'))       this._optMenu.addItem(trs('Executors'),   () => import('./PersonalDialog.js').then(m => new m.PersonalDialog(this.doc, () => this._loadLines()).show()));
    // Products — панель справа (не модальное окно): выбранные изделия,
    // количества и кнопки Add/Remove/Collect Components. Этот пункт только
    // показывает/скрывает панель — она же появляется сама, если у документа
    // уже есть привязанные изделия (см. show()).
    if (acsFeature('products'))       this._optMenu.addItem(trs('Products'),    () => this._toggleProductsPanel());
    if (acsFeature('calculate'))      this._optMenu.addItem(trs('Calculate'),   () => import('./CalculateDialog.js').then(m => new m.CalculateDialog(this.doc, () => this._loadLines()).show()));
    this._optMenu.addItem(trs('---'));
    this._optMenu.addItem(trs('Return Items'), () => ui.Dialog.alert(trs('Return'), trs('Use negative quantity in a new line to return items')));
    this._optMenu.addItem(trs('---'));
    if (acsFeature('history'))        this._optMenu.addItem(trs('History'),     () => this._onHistory());
    this._optMenu.addItem(trs('Taxes'), () => this._onTaxExplain());

    // Discount (kd_op=9) — Options временно убрана: ни один из пунктов
    // (Charges/Serial Numbers/Reservation/Location/Executors/Products/
    // Calculate/Return/History) сейчас не имеет смысла для уценки/переоценки.
    if (doc.kd_op !== '9') toolbar.appendChild(this._optMenu.element);

    wrap.appendChild(toolbar);

    // ── header ──
    const hdr = document.createElement('div');
    hdr.className = 'dpri-header';

    const col1 = document.createElement('div');
    col1.className = 'dpri-hcol';
    col1.appendChild(hrow(trs('Number'),    doc.document_code));
    col1.appendChild(hrow(trs('Date'),      doc.document_date));
    col1.appendChild(hrow(trs('Operation'), doc.description));

    const col2 = document.createElement('div');
    col2.className = 'dpri-hcol';
    col2.appendChild(hrow(trs('Warehouse'), doc.warehouse));
    if (cfg.showWarehouseTo && doc.warehouse_out)
      col2.appendChild(hrow(trs('Warehouse (To)'), doc.warehouse_out));
    // Всегда показываем (не только когда заказ выбран) — иначе непонятно,
    // что поле вообще есть и просто не заполнено.
    col2.appendChild(hrow(trs('Order'), doc.order_num));

    const col3 = document.createElement('div');
    col3.className = 'dpri-hcol';
    if (cfg.showPartner && doc.partner_code)
      col3.appendChild(hrow(cfg.partnerLabel, doc.partner_code));
    if (doc.bank_code) col3.appendChild(hrow(trs('Company'), doc.bank_code));
    // Comment — только вывод, не редактируется. Правится исключительно в
    // приходе (DokPriDialog); для расходных/продажных операций комментарий
    // не корректируется — нет устоявшегося сценария, когда это нужно.
    col3.appendChild(hrow(trs('Comment'), doc.text));

    hdr.appendChild(col1); hdr.appendChild(col2); hdr.appendChild(col3);
    wrap.appendChild(hdr);

    // ── grid ──
    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setProperty('hideToolbar', true);
    // Discount (kd_op=9, OBRYCND): sm_op = новая цена, sm_op1 = старая
    // (складская) цена партии — "Price"/"Amount" здесь вводят в заблуждение
    // (sm_op1 это НЕ количество×цена, а именно старая цена за единицу).
    const isDiscount = this.doc.kd_op === '9';
    // Discount — партия уже выбрана со склада целиком (см. GOSKLAD-ветку kd_op=9
    // в _onNew), Unit/Order/Stock здесь ничего не показывают (Order всегда
    // пусто — уценка не привязана к заказу; Stock — партия уже списана в эту
    // строку, "остаток" неприменим), St — служебный флаг обработки, не нужен
    // пользователю на этой форме. Убраны, форма уже — под реальный набор колонок.
    this.grid.setHeaders(isDiscount ? [
      { key: 'nn',        label: trs('#'),       width: '36px',  align: 'right' },
      { key: 'nm_im',     label: trs('Item'),    width: '280px' },
      { key: 'kd_st',     label: trs('Part #'),  width: '130px' },
      { key: 'kol_op',    label: trs('Qty'),     width: '72px',  align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'sm_op',     label: trs('New price'), width: '88px',  align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'sm_op1',    label: trs('Old price'), width: '100px', align: 'right', formatter: v => fmtNum(v, 2) },
    ] : [
      { key: 'nn',        label: trs('#'),       width: '36px',  align: 'right' },
      { key: 'nm_im',     label: trs('Item'),    width: '280px' },
      { key: 'kd_st',     label: trs('Part #'),  width: '130px' },
      { key: 'kol_op',    label: trs('Qty'),     width: '72px',  align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'ed_iz',     label: trs('Unit'),    width: '44px' },
      { key: 'sm_op',     label: trs('Price'),   width: '88px',  align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'sm_op1',    label: trs('Amount'),  width: '100px', align: 'right', formatter: v => fmtNum(v, 2) },
      { key: 'st_dk',     label: trs('St'),      width: '30px' },
      { key: 'order_num', label: trs('Order'),   width: '80px' },
      { key: 'stock_status', label: trs('Stock'), width: '150px' },
    ]);

    // Cyan фон = неактивная строка (st_dk='0'), аналог FmDOKRAS DrawColumnCell.
    // Красный текст = строка-компонент без реального остатка на складе
    // (nm_zps=0, см. get_doc_lines/stock_avail) — не блокируем, только показываем.
    // Синий текст (без нехватки) = собранный компонент (⚙, kd_iz>0, из
    // панели Products) — та же цветовая схема, что и в панели изделий.
    this.grid.setRowStyle((row) => {
      if (row._shortage) return { color: 'var(--error-color)', fontWeight: '600' };
      if (row._component) return { color: 'var(--primary-active)' };
      if (String(row.st_dk) === '0') return { backgroundColor: 'var(--bg-info-subtle)' };
      return null;
    });

    const gw = document.createElement('div');
    gw.className = 'dpri-grid-wrap';
    gw.appendChild(this.grid.element);

    const left = document.createElement('div');
    left.style.cssText = 'display:flex;flex-direction:column;flex:1;min-width:0';
    left.appendChild(gw);

    this._status = new ui.Label(trs('Loading…'));
    this._status.element.className = 'dpri-status';
    left.appendChild(this._status.element);

    // Панель итогов с налогом — превью ДО проведения документа (тем же
    // движком, что и окончательный расчёт при process_expenditure_doc,
    // см. explain_document_taxes/calculate_document_taxes в
    // database/taxes.php), ничего не пишет в БД. Пересчитывается в
    // _refreshTax() после каждого добавления/удаления строки — см.
    // _loadLines() — по аналогии с панелью итогов в POS (PosDialog.js:
    // _refreshCart/pos_preview_tax). Окончательный, обязательный к записи
    // расчёт налога происходит только при проведении документа.
    this._totalsPanel = document.createElement('div');
    // Тот же фон, что у .dpri-status/строк таблицы — продолжение зоны
    // контента, а не отдельная полоса (см. app.css .dpri-status).
    this._totalsPanel.style.cssText = 'display:flex;flex-direction:column;gap:2px;padding:4px 8px;background:var(--app-table-row-even);';
    left.appendChild(this._totalsPanel);

    const splitRow = document.createElement('div');
    splitRow.style.cssText = 'display:flex;flex:1;min-height:0;gap:8px';
    splitRow.appendChild(left);
    splitRow.appendChild(this._buildProductsPanel());
    wrap.appendChild(splitRow);

    this.dialog.setContent(wrap);
    this.dialog.setFillSpace(true);

    // ── footer: строковые операции ───────────────────────────────────────
    const footer = this.dialog.getFooter();
    footer.innerHTML = '';

    const whBtn   = new ui.Button(trs('Warehouse'), () => this._onNew());
    whBtn.setType('primary');
    whBtn.setFKey('Ins');

    const orderBtn = new ui.Button(trs('Order'),    () => this._onOrder());

    const delBtn  = new ui.Button(trs('Delete'),    () => this._onDelete());
    delBtn.setFKey('Del');

    const clearBtn = new ui.Button(trs('Clear'), () => this._onClear());
    clearBtn.element.title = trs('Delete all lines in this document');

    // Close — в футере, как во всех остальных диалогах (раньше сидела
    // отдельной кнопкой в тулбаре сверху справа — несогласованно с остальным UI).
    const closeBtn = new ui.Button(trs('Close'), () => { this.dialog.hide(); if (this.onRefresh) this.onRefresh(); });
    closeBtn.setFKey('Esc');

    // Edit намеренно убран: строка — выбор конкретной партии со склада (или
    // позиции заказа), не свободный ввод. Ошиблись — Delete и выбираем заново,
    // а не правим количество/цену уже привязанной складской партии вручную.
    // Save тоже убран вместе с редактируемым Comment (см. выше) — сохранять нечего.
    if (doc.kd_op === '9') {
      // Order (отгрузка в счёт заказа) не имеет смысла для уценки/переоценки —
      // здесь вместо этого Mass Revaluation (расширенный запрос по складу +
      // единая -%/+%/прямая цена на все найденные партии сразу).
      const massBtn = new ui.Button(trs('Mass Revaluation'), () => this._onMassRevaluation());
      footer.append(whBtn.element, massBtn.element, delBtn.element, clearBtn.element, closeBtn.element);
    } else {
      footer.append(whBtn.element, orderBtn.element, delBtn.element, clearBtn.element, closeBtn.element);
    }

    // Регистрируем F-клавиши в глобальной системе
    this.dialog.setFKeys({
      'Insert': () => this._onNew(),
      'Delete': () => this._onDelete(),
      'Escape': () => { this.dialog.hide(); if (this.onRefresh) this.onRefresh(); },
    });
  }

  async show() {
    this.dialog.show();
    addHelpButton(this.dialog, 'DokRasDialog');
    await this._loadLines();
    // Автопоказ панели изделий, если к документу уже что-то привязано —
    // не заставляем лезть в Options, чтобы узнать, что это не пустой расход.
    if (this._products && this._products.length) this._setProductsPanelVisible(true);
    setTimeout(() => this.grid.element?.querySelector('table')?.focus(), 50);
  }

  // ── data ─────────────────────────────────────────────────────────────────

  async _loadLines() {
    this._status.element.textContent = trs('Loading…');
    try {
      const r = await apiPost('get_doc_lines', { nm_zp: this.doc.nm_zp });
      if (!r.success) throw new Error(r.error);
      this.lines = r.data || [];
      // Изделия (ms_obp) не лежат в ms_opr отдельными строками — без этого
      // запроса в основном виде документа нет вообще никакого следа того,
      // что к документу что-то привязано (видно только через Options→Product).
      const p = await apiPost('get_doc_products', { nm_zpd: this.doc.nm_zp });
      this._products = p.success ? (p.data || []) : [];
      this._renderGrid();
      await this._refreshTax();
    } catch (e) {
      this._status.element.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }

  _renderTotalsRow(label, value, bold) {
    const row = document.createElement('div');
    row.style.cssText = `display:flex;justify-content:space-between;font-size:${bold ? '14px' : '12px'};`
      + (bold ? 'font-weight:bold;color:var(--primary-color);border-top:1px solid var(--border-color);padding-top:4px;margin-top:2px;' : 'color:var(--text-secondary);');
    row.innerHTML = `<span>${label}</span><span>${fmtNum(value, 2)}</span>`;
    return row;
  }

  async _refreshTax() {
    this._totalsPanel.innerHTML = '';
    if (!this.lines.length) return;
    try {
      const r = await apiPost('preview_document_taxes', { nm_zpd: this.doc.nm_zp });
      if (!r.success) return;
      this._totalsPanel.appendChild(this._renderTotalsRow(trs('Subtotal'), r.subtotal));
      (r.steps || []).forEach(s => {
        this._totalsPanel.appendChild(this._renderTotalsRow(`${s.name} (${s.rate}%)`, s.amount));
      });
      if (r.steps && r.steps.length) {
        this._totalsPanel.appendChild(this._renderTotalsRow(trs('Total'), r.total, true));
      }
    } catch (e) { /* превью необязательно — окончательный расчёт всё равно при проведении */ }
  }

  _renderGrid() {
    const rows = this.lines.map((l, i) => {
      // Строки-компоненты (Options→Components) создаются без привязки к
      // конкретной партии склада (nm_zps=0) и не проверялись на остаток —
      // считаем нехватку здесь же, только для подсветки (не блокируем).
      const shortage = !(parseInt(l.nm_zps || 0) > 0)
        && parseFloat(l.kol_op || 0) > parseFloat(l.stock_avail || 0) + 0.0001;
      const isComponent = parseInt(l.kd_iz || 0) > 0;
      return {
        _line:  l,
        _shortage: shortage,
        _component: isComponent,
        nn:     i + 1,
        nm_im:  (isComponent ? '⚙ ' : '') + (l.nm_im || '—'),
        kd_st:  l.kd_st || '',
        kol_op: l.kol_op,
        ed_iz:  l.ed_iz || '',
        sm_op:  l.sm_op,
        sm_op1: l.sm_op1,
        st_dk:  l.st_dk || '',
        order_num: l.order_num || '',
        stock_status: shortage
          ? `Not found (${fmtNum(l.stock_avail || 0, 4)}/${fmtNum(l.kol_op, 4)})`
          : '',
      };
    });
    this.grid.setRows(rows);
    this._renderProductsPanel();

    const totalQty = this.lines.reduce((s, l) => s + parseFloat(l.kol_op || 0), 0);
    const totalAmt = this.lines.reduce((s, l) => s + parseFloat(l.sm_op1 || 0), 0);
    this._status.element.textContent =
      trs('Lines: {lines}   Total qty: {qty}   Total amount: {amt}')
        .replace('{lines}', this.lines.length).replace('{qty}', fmtNum(totalQty, 4)).replace('{amt}', fmtNum(totalAmt, 2));
  }

  _currentLine() {
    const idx = this.grid.currentRow;
    return idx >= 0 ? this.lines[idx] : null;
  }

  // ── actions ───────────────────────────────────────────────────────────────

  _onNew() {
    const nmSk  = this.doc.nm_sk_id || 0;
    const dtDk  = this.doc.document_date || '';
    const nmZpd = this.doc.nm_zp || 0;

    if (this.doc.kd_op === '9') {
      // Discount/revaluation (FmDOKRAS.pas GOSKLAD ветка kd_op='9') — как и
      // в старой программе, строка берётся из реального остатка склада, а не
      // вводится вручную (нельзя переоценить то, чего нет в наличии). Серийные
      // номера пропускаем — старый SERNOM явно исключал kd_op='9' из списка
      // типов документов, для которых спрашивается S/N.
      const stock = new WarehouseStockDialog(nmSk, dtDk, nmZpd, (item) => {
        // pr_op='+' — не расход товара, а замена партии на новую (OBRYCND
        // сам списывает старую и создаёт новую), в отличие от '-' (расход/продажа).
        const qty = new QtyDialog(item, (vals) => this._addLineWithSerials(vals, null, nmSk, stock, { pr_op: '+' }), null, null, { discountMode: true });
        qty.show();
      });
      stock.show();
      return;
    }

    const stock = new WarehouseStockDialog(nmSk, dtDk, nmZpd, async (item) => {
      if (!(await this._checkReservationConflict(item))) return;
      const addLine = (vals, serials) => this._addLineWithSerials(vals, serials, nmSk, stock);
      this._pickSerialsThenQty(item, nmSk, null, addLine, {
        onExceedsStock: (kolNeeded) => this._onAutoConsume(item, nmSk, kolNeeded, stock),
      });
    });
    stock.show();
  }

  // Авто-разбор количества по нескольким партиям товара (FIFO), когда в
  // выбранной партии не хватает — см. QtyDialog.onExceedsStock и docblock
  // auto_consume_stock() в database/core.php. Пользователь уже подтвердил
  // (confirm в QtyDialog._confirm), здесь просто вызываем backend и обновляем грид.
  async _onAutoConsume(item, nmSk, kolNeeded, stock) {
    try {
      const r = await apiPost('auto_consume_stock', {
        nm_zpd: this.doc.nm_zp,
        nm_sk:  nmSk,
        kd_im:  item.kd_im,
        kd_st:  item.kd_st || '',
        kol_needed: kolNeeded,
      });
      if (!r.success) throw new Error(r.error);
      await this._loadLines();
      stock?._loadStock();
      if (r.shortfall > 0) {
        ui.Dialog.alert(trs('Auto-consume'), trs('Created {count} line(s), but stock was short by {shortfall} — not enough in any batch.').replace('{count}', r.lines_created).replace('{shortfall}', fmtNum(r.shortfall, 4)));
      }
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  // Партия зарезервирована (kol_rzm/kol_rzs>0) за клиентом/заказом, который
  // не совпадает с получателем текущего документа — предупреждаем, но не
  // блокируем: OK продолжает выбор, Cancel — ничего не делает (пользователь
  // возвращается к списку склада и может выбрать другую партию).
  async _checkReservationConflict(item) {
    const reserved = parseFloat(item.kol_rzm || 0) > 0 || parseFloat(item.kol_rzs || 0) > 0;
    if (!reserved || !item.nm_zpo) return true;

    try {
      const r = await apiPost('get_batch_reservations', { nm_zpo: item.nm_zpo });
      if (!r.success) return true;

      const mine = (row) =>
        (row.nm_zak && this.doc.order_num && String(row.nm_zak) === String(this.doc.order_num)) ||
        (row.customer_name && this.doc.partner_code && row.customer_name === this.doc.partner_code);
      const others = (r.data || []).filter(row => !mine(row));
      if (!others.length) return true;

      const names = [...new Set(others.map(o => o.customer_name || (o.nm_zak ? trs('Order #{num}').replace('{num}', o.nm_zak) : trs('unknown'))))];
      return await new Promise(resolve => {
        ui.Dialog.confirm(
          trs('This item is reserved for: {names}. Select anyway?').replace('{names}', names.join(', ')),
          () => resolve(true),
          () => resolve(false)
        );
      });
    } catch {
      return true;
    }
  }

  // Товар с pr_aa>0 (серийные номера): сначала выбрать конкретные S/N из
  // остатка склада (SerialPickDialog) — количество строки определяется
  // числом отмеченных серийников, а не вводится вручную. Обычный товар —
  // как раньше, сразу QtyDialog.
  _pickSerialsThenQty(item, nmSk, orderContext, onConfirm, qtyOpts = {}) {
    if (parseInt(item.pr_aa || 0) <= 0) {
      const qty = new QtyDialog(item, (vals) => onConfirm(vals, null), orderContext, null, qtyOpts);
      qty.show();
      return;
    }
    apiPost('get_available_serials', { kd_im: item.kd_im, nm_sk: nmSk }).then(r => {
      if (!r.success) { ui.Dialog.alert(trs('Error'), r.error); return; }
      const available = r.data || [];
      if (!available.length) {
        ui.Dialog.alert(trs('Serial Numbers'), trs('No available serial numbers in stock for this item'));
        return;
      }
      const pick = new SerialPickDialog(item.nm_im, available, (selected) => {
        const qty = new QtyDialog(item, (vals) => onConfirm(vals, selected), orderContext, selected.length);
        qty.show();
      });
      pick.show();
    });
  }

  async _addLineWithSerials(vals, serials, nmSk, stock, extra = {}) {
    try {
      const r = await apiPost('add_opr_line', {
        nm_zpd: this.doc.nm_zp,
        kd_dk:  this.doc.document_code,
        kd_op:  this.doc.kd_op,
        dt_dk:  this.doc.document_date,
        nm_sk:  this.doc.nm_sk_id || 0,
        pr_op:  '-',
        ...vals,
        ...extra,
      });
      if (!r.success) throw new Error(r.error);
      if (serials && serials.length) {
        const cr = await apiPost('consume_serial_numbers', {
          nm_zpo: r.nm_zp,
          nm_zpr: this.doc.nm_zp,
          kd_im:  vals.kd_im,
          nm_sk:  nmSk,
          serials: serials.map(s => s.nm_ser),
        });
        if (!cr.success) throw new Error(cr.error);
      }
      await this._loadLines();
      stock?._loadStock();  // обновить подсветку kol_in_doc
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  // Отгрузка в счёт открытого заказа (Orders/F3): выбрать позицию заказа →
  // выбрать партию на складе (отфильтровано по товару) → ввести кол-во
  // (не больше остатка по заказу) → создать строку с nm_zpg = строка заказа.
  // При обработке документа (process_expenditure_doc) остаток по заказу
  // уменьшится автоматически (fulfill_order_line); полное закрытие — событие.
  _onOrder() {
    const kdPs = this.doc.kd_ps || 0;

    const orderPicker = new OrderStockDialog(kdPs, (orderLine) => {
      const nmSk  = this.doc.nm_sk_id || 0;
      const dtDk  = this.doc.document_date || '';
      const nmZpd = this.doc.nm_zp || 0;
      const remaining = parseFloat(orderLine.remaining) || 0;

      const stock = new WarehouseStockDialog(nmSk, dtDk, nmZpd, async (item) => {
        if (!(await this._checkReservationConflict(item))) return;
        const addLine = (vals, serials) => {
          if (vals.kol_op > remaining + 0.0001) {
            ui.Dialog.alert(trs('Error'), trs('Quantity exceeds order remaining ({remaining})').replace('{remaining}', fmtNum(remaining, 4)));
            return;
          }
          this._addLineWithSerials(vals, serials, nmSk, stock, { nm_zpg: orderLine.nm_zp });
        };
        this._pickSerialsThenQty(item, nmSk, orderLine, addLine);
      }, { kdIm: orderLine.kd_im, itemName: orderLine.nm_im, orderNum: orderLine.nm_zak });
      stock.show();
    }, this.doc.order_num);
    orderPicker.show();
  }

  _onMassRevaluation() {
    const nmSk = this.doc.nm_sk_id || 0;
    const dlg = new MassRevaluationDialog(nmSk, async (rows) => {
      let ok = 0, failed = 0;
      for (const row of rows) {
        try {
          const r = await apiPost('add_opr_line', {
            nm_zpd: this.doc.nm_zp,
            kd_dk:  this.doc.document_code,
            kd_op:  this.doc.kd_op,
            dt_dk:  this.doc.document_date,
            nm_sk:  nmSk,
            pr_op:  '+',
            kd_im:  row.kd_im,
            kd_st:  row.kd_st || '',
            kol_op: parseFloat(row.qty) || 0,
            kol_op1: parseFloat(row.qty) || 0,
            sm_op:  row.new_price,
            sm_op1: parseFloat(row.price) || 0,
            sm_op1dl: parseFloat(row.price_dl) || 0,
            ed_iz:  row.ed_iz || '',
            bs_iz:  parseFloat(row.bs_iz) || 0,
            dt_god: row.dt_god || '',
            nm_zps: row.nm_zp || 0,
            nm_zpo: row.nm_zpo || 0,
            nm_zak: row.nm_zak || '',
            nm_par: row.nm_par || 0,
            kd_tg:  row.kd_tg || 0,
            kd_kl:  row.kd_kl || 0,
            kd_ps:  row.kd_ps || 0,
            kd_ig:  row.kd_ig || 0,
            kd_ds:  row.kd_ds || 0,
            kd_md:  row.kd_md || '',
            br_kod: row.br_kod || '',
            pr_aa:  row.pr_aa || 0,
          });
          if (r.success) ok++; else failed++;
        } catch { failed++; }
      }
      await this._loadLines();
      ui.Dialog.alert(trs('Mass Revaluation'), trs('Created {count} line(s)').replace('{count}', ok) + (failed ? trs(', {count} failed').replace('{count}', failed) : ''));
    });
    dlg.dialog.show();
  }

  _onDelete() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('Delete'), trs('Select a line first')); return; }

    ui.Dialog.confirm(
      trs('Delete line: {name}?').replace('{name}', line.nm_im || '#' + line.nm_zp),
      async () => {
        try {
          const r = await apiPost('delete_opr_line', { nm_zp: line.nm_zp });
          if (!r.success) throw new Error(r.error);
          await this._loadLines();
        } catch (e) {
          ui.Dialog.alert(trs('Error'), e.message);
        }
      }
    );
  }

  _onClear() {
    if (!this.lines.length) { ui.Dialog.alert(trs('Clear'), trs('Document has no lines')); return; }

    ui.Dialog.confirm(
      trs('Delete all {count} line(s) in this document? This cannot be undone.').replace('{count}', this.lines.length),
      async () => {
        try {
          const r = await apiPost('clear_doc_lines', { nm_zpd: this.doc.nm_zp });
          if (!r.success) throw new Error(r.error);
          await this._loadLines();
        } catch (e) {
          ui.Dialog.alert(trs('Error'), e.message);
        }
      }
    );
  }

  // ── Options menu handlers ─────────────────────────────────────────────────

  _onReports() {
    const dlg = new ReportPriDialog(this.doc);
    dlg.show();
  }

  _onHistory() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('History'), trs('Select a line first')); return; }
    new HistoryDialog(line).show();
  }

  // "Как посчитан налог" — по всему документу, не по строке (в отличие от
  // History выше), т.к. налог считается на уровне документа/строк все сразу.
  _onTaxExplain() {
    import('./TaxExplainDialog.js').then(m => new m.TaxExplainDialog(this.doc).show());
  }

  // ── Products panel (справа) ───────────────────────────────────────────────
  // Постоянная панель, не модальное окно: список привязанных изделий +
  // Add/Remove/Collect Components. Скрыта по умолчанию, появляется по
  // Options→Products или сама, если к документу уже что-то привязано (show()).

  _buildProductsPanel() {
    const panel = document.createElement('div');
    panel.style.cssText = 'display:none;flex-direction:column;width:260px;flex-shrink:0;border-left:1px solid var(--border-color);padding-left:8px';
    this._productsPanel = panel;

    const title = document.createElement('div');
    title.style.cssText = 'font-weight:600;font-size:13px;padding:4px 0;color:var(--text-primary)';
    title.textContent = trs('Products');
    panel.appendChild(title);

    this._productsGrid = new ui.Grid();
    this._productsGrid.setProperty('multiSelect', false);
    this._productsGrid.setProperty('highlightRow', true);
    this._productsGrid.setProperty('hideToolbar', true);
    this._productsGrid.setHeaders([
      { key: 'im_iz',     label: trs('Product'),   width: '130px' },
      { key: 'kl_iz',     label: trs('Qty'),       width: '50px', align: 'right', formatter: v => fmtNum(v, 4) },
      { key: 'collected', label: trs('Collected'), width: '70px' },
    ]);
    // Собранные (expanded_count>0) — другим цветом шрифта, отличать от
    // изделий, которые ещё только привязаны, но компоненты не собирали.
    this._productsGrid.setRowStyle((row) => {
      if (row._collected) return { color: 'var(--primary-active)', fontWeight: '600' };
      return null;
    });
    const pgw = document.createElement('div');
    pgw.style.cssText = 'flex:1;min-height:0;display:flex;flex-direction:column';
    pgw.appendChild(this._productsGrid.element);
    panel.appendChild(pgw);

    const btnRow = document.createElement('div');
    btnRow.style.cssText = 'display:flex;flex-direction:row;flex-wrap:wrap;gap:6px;padding-top:6px';
    const addBtn = new ui.Button(trs('Add Product'), () => this._onAddProduct());
    const delBtn = new ui.Button(trs('Remove Product'), () => this._onRemoveProduct());
    const collectBtn = new ui.Button(trs('Collect Components'), () => this._onCollectComponents());
    collectBtn.setType('primary');
    [addBtn, delBtn, collectBtn].forEach(b => btnRow.appendChild(b.element));
    panel.appendChild(btnRow);

    return panel;
  }

  _setProductsPanelVisible(visible) {
    this._productsVisible = visible;
    this._productsPanel.style.display = visible ? 'flex' : 'none';
  }

  _toggleProductsPanel() {
    this._setProductsPanelVisible(!this._productsVisible);
  }

  _renderProductsPanel() {
    const rows = (this._products || []).map(p => ({
      _raw: p,
      _collected: (p.expanded_count || 0) > 0,
      im_iz: p.im_iz || `#${p.kd_im}`,
      kl_iz: p.kl_iz,
      collected: (p.expanded_count || 0) > 0 ? `✓ (${p.expanded_count})` : '',
    }));
    this._productsGrid.setRows(rows);
  }

  async _onAddProduct() {
    try {
      const r = await apiPost('get_assemblies', {});
      if (!r.success || !r.data.length) { ui.Dialog.alert(trs('Product'), trs('No assemblies defined')); return; }

      const linkedIds = new Set((this._products || []).map(p => p.kd_im));

      const dlg = new ui.Dialog(trs('[563] Add Product'));
      dlg.setWidth('420px');
      dlg.setHeight('380px');

      const grid = new ui.Grid();
      grid.setProperty('hideToolbar', true);
      grid.setProperty('highlightRow', true);
      grid.setHeaders([
        { key: 'im_iz',  label: trs('Product'), width: '230px' },
        { key: 'km_iz',  label: trs('Code'),    width: '90px' },
        { key: 'linked', label: trs('Linked'),  width: '55px', formatter: v => v ? '✓' : '' },
      ]);
      grid.setRows(r.data.map(a => ({ ...a, linked: linkedIds.has(a.kd_im) })));

      const wrap = document.createElement('div');
      wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';
      wrap.appendChild(grid.element);
      grid.element.style.flex = '1';
      dlg.setContent(wrap);

      const footer = dlg.getFooter();
      footer.innerHTML = '';
      const addOneBtn = new ui.Button(trs('Add'), async () => {
        const idx = grid.currentRow;
        if (idx < 0) return;
        const asm = r.data[idx];
        try {
          await apiPost('add_doc_product', { nm_zpd: this.doc.nm_zp, nm_zpi: asm.nm_zp, kd_im: asm.kd_im });
          await this._loadLines();
          this._setProductsPanelVisible(true);
          dlg.hide();
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
      });
      addOneBtn.setType('primary');
      footer.appendChild(addOneBtn.element);
      footer.appendChild(new ui.Button(trs('Close'), () => dlg.hide()).element);
      dlg.show();
    } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
  }

  _onRemoveProduct() {
    const idx = this._productsGrid.currentRow;
    const row = idx >= 0 ? (this._products || [])[idx] : null;
    if (!row) { ui.Dialog.alert(trs('Remove Product'), trs('Select a product first')); return; }

    ui.Dialog.confirm(
      trs('Remove product "{name}"? Its collected component lines will be deleted too.').replace('{name}', row.im_iz || row.kd_im),
      async () => {
        try {
          const r = await apiPost('remove_doc_product', { nm_zpd: this.doc.nm_zp, kd_im: row.kd_im });
          if (!r.success) throw new Error(r.error);
          await this._loadLines();
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
      }
    );
  }

  async _onCollectComponents() {
    if (!this._products || !this._products.length) {
      ui.Dialog.alert(trs('Components'), trs('Add a product first'));
      return;
    }
    // Идемпотентно — повторный клик пересобирает набор компонентов (старые
    // строки этого изделия удаляются и создаются заново), а не плодит дубли.
    ui.Dialog.confirm(trs('Collect components for linked products? (safe to repeat)'), async () => {
      try {
        const r = await apiPost('expand_doc_products', {
          nm_zpd: this.doc.nm_zp,
          kd_dk:  this.doc.document_code,
          kd_op:  this.doc.kd_op,
          dt_dk:  this.doc.document_date,
          nm_sk:  this.doc.nm_sk_id || this.doc.nm_sk || 0,
        });
        if (!r.success) throw new Error(r.error);
        ui.Dialog.alert(trs('Components'), trs('Collected {count} component lines').replace('{count}', r.components || 0));
        await this._loadLines();
      } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    });
  }

  _onSums() {
    new SumsDialog(this.doc, () => this._loadLines()).show();
  }

  _onReservation() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('Reservation'), trs('Select a line first')); return; }
    new ReservationDialog(this.doc, line, () => this._loadLines()).show();
  }

  _onSerialNumber() {
    const line = this._currentLine();
    if (!line) { ui.Dialog.alert(trs('Ser.Number'), trs('Select a line first')); return; }
    if (!line.nm_zp) { ui.Dialog.alert(trs('Ser.Number'), trs('Save the line first')); return; }

    // Серийные номера доступны только для kd_op 2/5 (FmDOKRAS: ou_sk=0 AND kd_op IN (2,5,7))
    if (!['2', '5'].includes(String(this.doc.kd_op))) {
      ui.Dialog.alert(trs('Ser.Number'), trs('Serial numbers are available for Expenditure and Selling only'));
      return;
    }

    const dlg = new SerialNumberDialog({
      nm_zp:  line.nm_zp,
      nm_zpr: this.doc.nm_zp,
      kd_im:  line.kd_im,
      nm_im:  line.nm_im,
      kol_op: line.kol_op,
    });
    dlg.show();
  }
}
