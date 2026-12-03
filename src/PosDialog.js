/**
 * PosDialog — Point of Sale terminal.
 *
 * Аналог FmOprKas.pas (TFOPRKAS):
 *   — поиск товара по коду учёта / штрих-коду / наименованию
 *   — корзина (in-memory, до нажатия SELL)
 *   — мгновенная продажа: INSERT ms_opr + UPDATE ms_skl без промежуточного st_dk='1'
 *   — итог по кассе за день (ITKAS)
 *
 * Hotkeys: F1=Sell, F2=Clear cart, F5=Sales register, Escape=Close
 */

import * as ui        from './UIKit/index.js';
import { apiPost }    from './docUtils.js';
import { openReport } from './api.js';
import { appState }   from './state.js';
import { trs } from './i18n.js';
import { localToday, esc } from './docUtils.js';

export class PosDialog {
  constructor() {
    this._cart  = [];
    this._total = 0;
    this._taxTotal   = 0;
    this._grandTotal = 0;
    this._found = [];
    this._keyBound = false;
    // Warehouse / Price List / Account — обязательны, действуют на всю
    // сессию POS до смены; 0/null = ещё не выбрано.
    this._warehouse    = 0;
    // Price List (sprprs/ms_prs) — базовая цена по клиенту/случаю (наша
    // обычная работа), необязательна: если не выбрана или товара в ней нет —
    // цена берётся со склада. Discount (sprds/ms_dis) — накладывается СВЕРХ
    // базовой цены, как временная акция; если для товара есть запись в
    // выбранном discount-листе, она побеждает (см. _resolvePrice).
    this._priceList    = null;
    this._discountList = null;
    this._account      = 0;
    this._buildUI();
  }

  // ── Public ──────────────────────────────────────────────────────────────

  show() {
    this._dialog.show();
    if (!this._keyBound) {
      this._keyBound = true;
      this._dialog.element.addEventListener('keydown', e => this._onKey(e));
    }
    setTimeout(() => this._searchInput.element.focus(), 150);
  }

  hide() { this._dialog.hide(); }

  // ── Build UI ─────────────────────────────────────────────────────────────

  _buildUI() {
    this._dialog = new ui.Dialog(trs('Point of Sale'));
    this._dialog.setWidth('1140px');
    this._dialog.setHeight('720px');
    this._dialog.setFillSpace(true);

    // ── body ──
    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:8px;padding:10px 14px;height:100%;box-sizing:border-box';

    // 0. Params row — Warehouse / Price List / Account. Combo (не Select) —
    // чтобы можно было искать по названию, а не листать длинный список.
    // Действуют на всю сессию POS, пока не сменят выбор в этих же полях.
    const paramsRow = document.createElement('div');
    paramsRow.style.cssText = 'display:flex;gap:10px;align-items:flex-end';

    const mkComboField = (labelText, placeholder) => {
      const wrap = document.createElement('div');
      wrap.style.cssText = 'display:flex;flex-direction:column;gap:1px';
      const l = new ui.Label(labelText);
      l.element.style.cssText = 'font-size:10px;color:var(--text-muted)';
      const combo = new ui.Combo(placeholder);
      combo.element.style.width = '220px';
      wrap.appendChild(l.element);
      wrap.appendChild(combo.element);
      return { wrap, combo };
    };

    // Warehouse и Account обязательны (см. _requireParams). Price List и
    // Discount — оба необязательны и независимы: Price List даёт базовую
    // цену по клиенту, Discount накладывается сверху как временная акция.
    // "All Warehouses" исключён: продажа должна идти с конкретного склада.
    const whF = mkComboField(trs('Warehouse:'),   trs('Select warehouse...'));
    const plF = mkComboField(trs('Price List:'),  trs('Select price list...'));
    const dsF = mkComboField(trs('Discount:'),    trs('Select discount (optional)...'));
    const acF = mkComboField(trs('Account:'),     trs('Select account...'));
    this._warehouseCombo = whF.combo;
    this._priceListCombo = plF.combo;
    this._discountCombo  = dsF.combo;
    this._accountCombo   = acF.combo;

    paramsRow.appendChild(whF.wrap);
    paramsRow.appendChild(plF.wrap);
    paramsRow.appendChild(dsF.wrap);
    paramsRow.appendChild(acF.wrap);
    body.appendChild(paramsRow);

    apiPost('search_ref', { table: 'sprsk', query: '' }).then(r => {
      const rows = r.success ? r.data : [];
      this._warehouseCombo.setOptions(rows.map(w => ({ value: String(w.nm_sk), label: w.im_sk || `Warehouse ${w.nm_sk}` })));
    }).catch(() => {});
    this._warehouseCombo.on('change', ({ value }) => { this._warehouse = parseInt(value) || 0; });

    apiPost('pricelist_get_all', {}).then(r => {
      const rows = r.success ? r.data : [];
      this._priceListCombo.setOptions(rows.map(p => ({ value: String(p.kd_prs), label: p.im_prs })));
    }).catch(() => {});
    this._priceListCombo.on('change', ({ value }) => {
      this._priceList = value ? parseInt(value) : null;
    });

    apiPost('pos_get_pricelists', {}).then(r => {
      const rows = r.success ? r.data : [];
      this._discountCombo.setOptions(rows.map(d => ({ value: String(d.kd_ds), label: d.im_ds })));
    }).catch(() => {});
    this._discountCombo.on('change', ({ value }) => {
      this._discountList = value ? parseInt(value) : null;
    });

    apiPost('get_accounts', {}).then(r => {
      const rows = r?.data || [];
      this._accountCombo.setOptions(rows.map(a => ({ value: String(a.nm_ka), label: a.im_ka })));
    }).catch(() => {});
    this._accountCombo.on('change', ({ value }) => { this._account = parseInt(value) || 0; });

    // Панели одного уровня: слева — заголовок поиска (отдельно) над таблицей
    // результатов (отдельно), в середине — qty/price, справа — заголовок
    // корзины (отдельно) над таблицей корзины (отдельно). Разделение шапка/
    // таблица на свои панели даёт внутри каждой независимое выравнивание.
    // Токены темы, не хардкод — иначе панель остаётся светлой в тёмных темах
    // (инлайн-стиль ничем из CSS темы не перебить).
    const PANEL_STYLE = 'border:1px solid var(--border-color);border-radius:var(--shape-box, 6px);background:var(--bg-panel);padding:8px;';
    // Единый размер для всех кнопок диалога (UIKit по умолчанию даёт
    // разную высоту в зависимости от контекста — здесь фиксируем одну).
    const BTN_STYLE = 'height:30px;padding:0 14px;font-size:13px;box-sizing:border-box;';
    const styleBtn = b => { b.element.style.cssText += BTN_STYLE; return b; };

    const workRow = document.createElement('div');
    workRow.style.cssText = 'display:flex;gap:14px;align-items:stretch;flex:1;min-height:0;margin-top:6px';

    // ── Left column: search header panel + search grid panel ──
    const searchCol = document.createElement('div');
    searchCol.style.cssText = 'flex:3;min-width:0;display:flex;flex-direction:column;gap:8px';

    const searchHeaderPanel = document.createElement('div');
    searchHeaderPanel.style.cssText = PANEL_STYLE + 'display:flex;align-items:center;gap:6px;flex:0 0 auto';

    this._searchInput = new ui.Input();
    const searchEl = this._searchInput.element;
    searchEl.placeholder = trs('Enter code, barcode, or item name and press Enter');
    searchEl.style.width = '260px';
    searchEl.addEventListener('keydown', e => {
      if (e.key === 'Enter') { e.stopPropagation(); this._doLookup(); }
    });
    searchHeaderPanel.appendChild(this._searchInput.element);

    const btnSearch = new ui.Button(trs('Search'), () => this._doLookup());
    btnSearch.setType('primary');
    styleBtn(btnSearch);
    searchHeaderPanel.appendChild(btnSearch.element);

    const btnClear = styleBtn(new ui.Button(trs('Clear'), () => {
      this._searchInput.setValue('');
      this._resultGrid.setRows([]);
      this._found = [];
      this._searchInput.element.focus();
    }));
    searchHeaderPanel.appendChild(btnClear.element);
    searchCol.appendChild(searchHeaderPanel);

    const searchGridPanel = document.createElement('div');
    searchGridPanel.style.cssText = PANEL_STYLE + 'flex:1;min-height:0;display:flex;flex-direction:column';

    this._resultGrid = new ui.Grid();
    this._resultGrid.setProperty('hideToolbar', true);
    this._resultGrid.setProperty('pageSize', 5);
    this._resultGrid.setHeaders([
      { key: 'im_name', label: trs('Item'),  width: 280 },
      { key: 'kd_st',   label: trs('Code'),  width: 160 },
      { key: 'kol_tk',  label: trs('Qty'),   width: 70  },
      { key: 'sm_tk',   label: trs('Price'), width: 80  },
    ]);
    this._resultGrid.element.style.flex = '1';
    this._resultGrid.element.style.minHeight = '120px';
    // payload rowDoubleClick = { event, row: индекс в filteredRows } — не объект строки, поэтому берём текущую запись (A3-03)
    this._resultGrid.on('rowDoubleClick', () => { const rec = this._resultGrid.getCurrentRecord(); if (rec) this._addToCart(rec); });
    this._resultGrid.on('rowselect', async ({ row }) => {
      this._priceEl.setValue((await this._resolvePrice(row)).toFixed(2));
    });
    searchGridPanel.appendChild(this._resultGrid.element);
    searchCol.appendChild(searchGridPanel);
    workRow.appendChild(searchCol);

    // ── Panel 2: Qty / Price / Add (узкая) ──
    const qtyPanel = document.createElement('div');
    qtyPanel.style.cssText = PANEL_STYLE + 'flex:0 0 110px;display:flex;flex-direction:column;justify-content:center;gap:8px';

    const mkField = (labelText) => {
      const wrap = document.createElement('div');
      wrap.style.cssText = 'display:flex;flex-direction:column;gap:2px';
      const l = new ui.Label(labelText);
      l.element.style.cssText = 'font-size:11px;color:var(--text-muted)';
      const inp = new ui.Input();
      inp.element.style.width = '100%';
      inp.element.style.boxSizing = 'border-box';
      wrap.appendChild(l.element);
      wrap.appendChild(inp.element);
      return { wrap, inp };
    };

    const qtyF   = mkField(trs('Qty:'));
    const priceF = mkField(trs('Price:'));
    this._qtyEl   = qtyF.inp;
    this._priceEl = priceF.inp;
    this._qtyEl.setValue('1');
    // Прайс-лист обязателен (см. _requireParams) — цена всегда считается
    // сервером (прайс-лист, иначе склад), вручную не редактируется.
    this._priceEl.element.readOnly = true;

    const btnAdd = new ui.Button(trs('Add ↓'), () => {
      const sel = this._resultGrid.getSelectedRows();
      if (sel.length) this._addToCart(sel[0]);
      else ui.Dialog.alert(trs('POS'), trs('Select item first'));
    });
    btnAdd.setType('primary');
    styleBtn(btnAdd);
    btnAdd.element.style.width = '100%';

    qtyPanel.appendChild(qtyF.wrap);
    qtyPanel.appendChild(priceF.wrap);
    qtyPanel.appendChild(btnAdd.element);
    workRow.appendChild(qtyPanel);

    // ── Right column: cart header panel + cart grid panel (широкая) ──
    const cartCol = document.createElement('div');
    cartCol.style.cssText = 'flex:4;min-width:0;display:flex;flex-direction:column;gap:8px';

    const cartHeaderPanel = document.createElement('div');
    cartHeaderPanel.style.cssText = PANEL_STYLE + 'display:flex;justify-content:space-between;align-items:center;flex:0 0 auto';

    // Номер чека этой POS-сессии — счётчик проданных чеков (не БД-ключ, тот
    // (ms_opr.pr_2) сервер генерирует только при самой продаже, см. docblock
    // pos_sell_items()). Здесь — просто "какой по счёту чек сейчас собираем".
    this._receiptNo = 1;
    this._cartTitle = document.createElement('strong');
    this._cartTitle.textContent = trs('Cart — Receipt #{num}').replace('{num}', this._receiptNo);

    const cartRight = document.createElement('div');
    cartRight.style.cssText = 'display:flex;gap:8px;align-items:center';

    // Account/Kassa — выбирается в params row выше, действует при F1 Sell:
    // при продаже создаётся кассовая операция (kd_op=3) на сумму продажи —
    // см. docblock pos_sell_items() в database/pos_cash.php.
    //
    // Clear/Cancel item относятся к самой таблице корзины (не ко всей
    // продаже) — раньше жили в общем футере вперемешку с Sell/Total/Report,
    // теперь рядом с таблицей, которую они и меняют.
    const btnClearCart = styleBtn(new ui.Button(trs('Clear'), () => this._clearCart()));
    const btnCancelItem = styleBtn(new ui.Button(trs('Delete'), () => this._removeSelected()));

    cartRight.appendChild(btnClearCart.element);
    cartRight.appendChild(btnCancelItem.element);
    cartHeaderPanel.appendChild(this._cartTitle);
    cartHeaderPanel.appendChild(cartRight);
    cartCol.appendChild(cartHeaderPanel);

    const cartGridPanel = document.createElement('div');
    cartGridPanel.style.cssText = PANEL_STYLE + 'flex:1;min-height:0;display:flex;flex-direction:column';

    this._cartGrid = new ui.Grid();
    this._cartGrid.setProperty('hideToolbar', true);
    this._cartGrid.setHeaders([
      { key: 'im_name', label: trs('Item'),   width: 300 },
      { key: 'kd_st',   label: trs('Code'),   width: 110 },
      { key: 'kol_op',  label: trs('Qty'),    width: 60  },
      { key: 'sm_op',   label: trs('Price'),  width: 70  },
      { key: '_line',   label: trs('Amount'), width: 80  },
    ]);
    this._cartGrid.element.style.flex = '1';
    this._cartGrid.element.style.minHeight = '120px';
    cartGridPanel.appendChild(this._cartGrid.element);
    cartCol.appendChild(cartGridPanel);

    // Итоговая панель — постоянно на виду под таблицей корзины: Subtotal,
    // каждый налог отдельной строкой (не одной слитной суммой), Total.
    // Пересчитывается в _refreshCart() после каждого добавления/удаления
    // позиции (превью тем же движком, что и реальная продажа, ничего не
    // пишет в БД — см. pos_preview_cart_tax в database/pos_cash.php).
    const totalsPanel = document.createElement('div');
    totalsPanel.style.cssText = PANEL_STYLE + 'flex:0 0 auto;display:flex;flex-direction:column;gap:2px';
    this._totalsPanel = totalsPanel;
    totalsPanel.appendChild(this._renderTotalsRow(trs('Total'), 0, true));
    cartCol.appendChild(totalsPanel);

    workRow.appendChild(cartCol);
    body.appendChild(workRow);

    this._dialog.setContent(body);

    // ── footer ──
    const footer = this._dialog.getFooter();
    footer.style.cssText = 'display:flex;gap:6px;align-items:center;padding:8px 14px;flex-wrap:wrap';

    const mkBtn = (label, fn, type) => {
      const b = new ui.Button(label, fn);
      if (type) b.setType(type);
      styleBtn(b);
      return b.element;
    };

    // Close — прижат влево, отдельно от рабочих кнопок продажи справа.
    footer.appendChild(mkBtn(trs('Close'), () => this.hide()));

    const spacer = document.createElement('span');
    spacer.style.flex = '1';
    footer.appendChild(spacer);

    // F1 SELL — провести продажу (PROD). Clear/Cancel item — см. панель Cart.
    // Total (day) убран — заменён постоянной панелью итогов под корзиной,
    // которая всегда актуальна и не требует отдельного запроса.
    footer.appendChild(mkBtn(trs('F1 Sell'), () => this._doSell(), 'primary'));
    // F5 REPORT — реестр продаж за день
    footer.appendChild(mkBtn(trs('F5 Report'), () => this._showDailyReport()));
  }

  // ── Logic ────────────────────────────────────────────────────────────────

  // Warehouse, Price List и Account — обязательны перед любым поиском/продажей
  // (Price List — наша обычная база цен, без неё не продаём). Discount —
  // опционален, это лишь временная акция сверху, не у каждой сессии есть.
  _requireParams() {
    if (!this._warehouse) { ui.Dialog.alert(trs('POS'), trs('Select a warehouse first'));  return false; }
    if (!this._priceList) { ui.Dialog.alert(trs('POS'), trs('Select a price list first'));  return false; }
    if (!this._account)   { ui.Dialog.alert(trs('POS'), trs('Select an account first'));   return false; }
    return true;
  }

  async _doLookup() {
    const q = this._searchInput.getValue().trim();
    if (!q) return;
    if (!this._requireParams()) return;
    try {
      const r = await apiPost('pos_lookup', { query: q, nm_sk: this._warehouse, lg: 0 });
      if (!r.success) { ui.Dialog.alert(trs('POS'), r.error); return; }
      this._found = r.rows;
      this._resultGrid.setRows(r.rows.map(row => ({
        ...row,
        kol_tk: parseFloat(row.kol_tk).toFixed(2),
        sm_tk:  parseFloat(row.sm_tk).toFixed(2),
      })));
      if (r.rows.length === 0) {
        ui.Dialog.alert(trs('POS'), trs('Item not found'));
      } else if (r.rows.length === 1) {
        this._priceEl.setValue((await this._resolvePrice(r.rows[0])).toFixed(2));
        this._resultGrid.selectRow(0);
      }
    } catch (e) {
      ui.Dialog.alert(trs('POS'), e.message);
    }
  }

  // Слоями: 1) склад (sm_tk) — база по умолчанию; 2) Price List (sprprs)
  // — если товар в нём есть, заменяет базу на клиентскую цену; 3) Discount
  // (sprds: имя+период+процент) — если акция активна на сегодня, снижает
  // цену на процент СВЕРХ всего (временная акция поверх постоянного прайса,
  // не заменяет его). Вручную цена не задаётся.
  async _resolvePrice(orig) {
    let price = parseFloat(orig.sm_tk) || 0;

    if (this._priceList && orig.kd_im) {
      try {
        const pr = await apiPost('pricelist_get_item_price', { kd_prs: this._priceList, kd_im: orig.kd_im });
        if (pr.success && pr.found) price = pr.price;
      } catch (e) { /* fallback to whatever price already resolved */ }
    }

    if (this._discountList) {
      try {
        const dr = await apiPost('pos_get_discount_price', { kd_ds: this._discountList, dt_dk: localToday() });
        if (dr.success && dr.found) price = price * (1 - dr.percent / 100);
      } catch (e) { /* fallback to whatever price already resolved */ }
    }

    return price;
  }

  async _addToCart(row) {
    const orig = this._found.find(r => r.nm_zp === row.nm_zp) ?? row;
    const qty   = parseFloat(this._qtyEl.getValue()) || 1;
    const price = await this._resolvePrice(orig);
    const avail = parseFloat(orig.kol_tk);

    if (qty <= 0 || qty > avail) {
      ui.Dialog.alert(trs('POS'), `Invalid qty. Available: ${avail}`);
      return;
    }

    this._cart.push({
      nm_zp:    orig.nm_zp,
      nm_zpo:   orig.nm_zpo   ?? 0,
      nm_sk:    orig.nm_sk,
      kd_im:    orig.kd_im    ?? 0,
      kd_st:    orig.kd_st    ?? '',
      kd_ps:    orig.kd_ps    ?? 0,
      kd_tg:    orig.kd_tg    ?? 0,
      kd_ig:    orig.kd_ig    ?? 0,
      // Прайс-лист/скидка, реально применённые к этой строке (не путать со
      // старым orig.kd_ds — тот был мусорным полем со склада, никакого
      // отношения к применённой цене не имел) — нужно, чтобы потом было
      // видно, откуда взялась именно такая цена продажи.
      kd_prs:   this._priceList    ?? 0,
      kd_ds:    this._discountList ?? 0,
      kd_kl:    orig.kd_kl    ?? 0,
      kd_md:    orig.kd_md    ?? '',
      nm_zpr:   orig.nm_zpr   ?? 0,
      bs_iz:    orig.bs_iz    ?? 0,
      ed_iz:    orig.ed_iz    ?? '',
      pr_aa:    orig.pr_aa    ?? 0,
      im_name:  orig.im_name  ?? '',
      kol_op:   qty,
      sm_op:    price,
      sm_opdl:  parseFloat(orig.sm_tkdl) || 0,
      kol_op1:  avail,
      sm_op1:   parseFloat(orig.sm_tk),
      sm_op1dl: parseFloat(orig.sm_tkdl) || 0,
    });

    this._refreshCart();
    this._searchInput.setValue('');
    this._qtyEl.setValue('1');
    this._priceEl.setValue('');
    this._resultGrid.setRows([]);
    this._found = [];
    setTimeout(() => this._searchInput.element.focus(), 50);
  }

  _removeSelected() {
    const sel = this._cartGrid.getSelectedRows();
    if (!sel.length) return;
    sel.forEach(s => {
      const i = this._cart.findIndex(
        c => c.nm_zp === s.nm_zp && c.kol_op.toFixed(2) === String(s.kol_op)
      );
      if (i >= 0) this._cart.splice(i, 1);
    });
    this._refreshCart();
  }

  _clearCart() {
    if (!this._cart.length) return;
    ui.Dialog.confirm(trs('Clear cart?'), () => {
      this._cart = [];
      this._refreshCart();
    });
  }

  // Панель итогов под корзиной — превью налога ДО продажи (F1 Sell ещё не
  // нажат), тем же движком, что и реальный расчёт при продаже
  // (pos_preview_cart_tax в database/pos_cash.php) — ничего не пишет в БД.
  // Пересчитывается после каждого добавления/удаления позиции (вызов
  // _refreshCart() уже стоит во всех точках изменения корзины).
  _renderTotalsRow(label, value, bold) {
    const row = document.createElement('div');
    row.style.cssText = `display:flex;justify-content:space-between;font-size:${bold ? '15px' : '13px'};`
      + (bold ? 'font-weight:bold;color:var(--primary-color);border-top:1px solid var(--border-color);padding-top:4px;margin-top:2px;' : 'color:var(--text-secondary);');
    row.innerHTML = `<span>${esc(label)}</span><span>${value.toFixed(2)}</span>`;
    return row;
  }

  async _refreshCart() {
    this._total = this._cart.reduce((s, it) => s + it.kol_op * it.sm_op, 0);
    this._cartGrid.setRows(this._cart.map(it => ({
      ...it,
      kol_op: it.kol_op.toFixed(2),
      sm_op:  it.sm_op.toFixed(2),
      _line:  (it.kol_op * it.sm_op).toFixed(2),
    })));

    this._totalsPanel.innerHTML = '';

    if (!this._cart.length) {
      this._taxTotal = 0;
      this._grandTotal = 0;
      this._totalsPanel.appendChild(this._renderTotalsRow(trs('Total'), 0, true));
      return;
    }

    try {
      const r = await apiPost('pos_preview_tax', {
        items: this._cart.map(it => ({ kd_tg: it.kd_tg, kol_op: it.kol_op, sm_op: it.sm_op })),
        dt_dk: localToday(),
      });
      if (r.success) {
        this._taxTotal    = r.tax_total;
        this._grandTotal  = r.total;
        this._totalsPanel.appendChild(this._renderTotalsRow(trs('Subtotal'), r.subtotal));
        // Налоги построчно, каждый своей суммой — не одной слитной цифрой.
        (r.steps || []).forEach(s => {
          this._totalsPanel.appendChild(this._renderTotalsRow(`${s.name} (${s.rate}%)`, s.amount));
        });
        this._totalsPanel.appendChild(this._renderTotalsRow(trs('Total'), r.total, true));
      }
    } catch (e) {
      this._totalsPanel.appendChild(this._renderTotalsRow(trs('Total'), this._total, true));
    }
  }

  async _doSell() {
    // Пока предыдущая продажа не завершилась (сервер ещё отвечает), новую не начинаем: корзина
    // очищается только после ответа, и повторное подтверждение продавало её второй раз (F-12).
    if (this._selling) return;
    if (!this._cart.length) { ui.Dialog.alert(trs('POS'), trs('Cart is empty')); return; }
    if (!this._requireParams()) return;
    const lines = this._cart
      .map(it => `${it.im_name} × ${it.kol_op} = ${(it.kol_op * it.sm_op).toFixed(2)}`)
      .join('\n');

    ui.Dialog.confirm(
      trs('Sell {count} item(s)?\nSubtotal: {subtotal}\nTax: {tax}\nTotal: {total}\n\n{lines}')
        .replace('{count}', this._cart.length)
        .replace('{subtotal}', this._total.toFixed(2))
        .replace('{tax}', (this._taxTotal || 0).toFixed(2))
        .replace('{total}', (this._grandTotal || this._total).toFixed(2))
        .replace('{lines}', lines),
      async () => {
        if (this._selling) return;
        this._selling = true;
        try {
          const r = await apiPost('pos_sell', {
            items:   this._cart,
            user_id: appState.user?.user_id ?? 1,
            dt_dk:   localToday(),
            nm_ka:   this._account,
          });
          if (r.success) {
            const soldReceiptNo = this._receiptNo;
            const soldTotal     = this._grandTotal || this._total;

            this._receiptNo++;
            this._cartTitle.textContent = trs('Cart — Receipt #{num}').replace('{num}', this._receiptNo);
            this._cart = [];
            this._refreshCart();

            const dlg = new ui.Dialog(trs('Sale complete'));
            ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
            dlg.setWidth('340px');
            const body = document.createElement('div');
            body.style.cssText = 'padding:14px;font-size:13px;line-height:1.6';
            body.innerHTML = `Receipt #${soldReceiptNo}<br>Items sold: ${r.items_sold}<br>Total: ${soldTotal.toFixed(2)}`;
            dlg.setContent(body);
            const footer = dlg.getFooter();
            // Чек — PForm2, text mode (reports/pos_receipt/), налог считается
            // на бэкенде заново по receipt_id (pr_2) — как и все остальные
            // отчёты, открывается в новой вкладке (window.open(url, '_blank')).
            footer.appendChild(new ui.Button(trs('Print Receipt'), () => {
              openReport(`reports/pos_receipt/pos_receipt.php?receipt_id=${r.receipt_id}`);
            }).element);
            footer.appendChild(new ui.Button(trs('Close'), () => dlg.hide()).element);
            dlg.show();
          } else {
            ui.Dialog.alert(trs('Sale error'), r.error);
          }
        } catch (e) {
          ui.Dialog.alert(trs('Sale error'), e.message);
        } finally {
          this._selling = false;
        }
      }
    );
  }

  // F5 REPORT — реестр продаж за период (не только за день).
  // Реестр — PForm2 (reports/pos_sales_register/), как и все остальные
  // отчёты: этот диалог только собирает параметры (период + Short/Full),
  // сама генерация и вывод — на сервере, открывается в новой вкладке
  // (window.open(url, '_blank')), не рисуется вручную в JS.
  async _showDailyReport() {
    const dlg = new ui.Dialog(trs('Sales Register'));
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('320px');

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:12px;padding:14px';

    const today = localToday();
    const mkDate = (labelText, value) => {
      const wrap = document.createElement('div');
      wrap.style.cssText = 'display:flex;flex-direction:column;gap:1px';
      const l = new ui.Label(labelText);
      l.element.style.cssText = 'font-size:10px;color:var(--text-muted)';
      const dp = new ui.DatePicker();
      dp.setValue(value);
      wrap.appendChild(l.element);
      wrap.appendChild(dp.element);
      return { wrap, dp };
    };
    const fromF = mkDate(trs('From:'), today);
    const toF   = mkDate(trs('To:'),   today);
    body.appendChild(fromF.wrap);
    body.appendChild(toF.wrap);

    const modeRb = new ui.RadioButton();
    modeRb.setOptions([{ value: 'totals', label: trs('Totals only') }, { value: 'short', label: trs('Short') }, { value: 'full', label: trs('Full') }]);
    modeRb.setValue('short');
    body.appendChild(modeRb.element);

    dlg.setContent(body);
    const footer = dlg.getFooter();
    const btnGenerate = new ui.Button(trs('Print'), () => {
      const qs = new URLSearchParams({
        date_from: fromF.dp.getValue(),
        date_to:   toF.dp.getValue(),
        mode:      modeRb.getValue(),
      });
      openReport(`reports/pos_sales_register/pos_sales_register.php?${qs}`);
      dlg.hide();
    });
    btnGenerate.setType('primary');
    footer.appendChild(btnGenerate.element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
  }

  _onKey(e) {
    if (e.key === 'F1') { e.preventDefault(); this._doSell(); }
    if (e.key === 'F2') { e.preventDefault(); this._clearCart(); }
    if (e.key === 'F5') { e.preventDefault(); this._showDailyReport(); }
  }
}
