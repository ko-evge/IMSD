/**
 * NewDocumentDialog — диалог создания нового документа.
 *
 * Повторяет бизнес-логику Delphi FmINSDok.pas.
 *
 * Поток создания:
 *   1. Пользователь выбирает операцию из sprops (get_operations).
 *      Операция определяет kd_op (тип), pr_prd, pr_zpp, pr_prz и другие флаги.
 *   2. В зависимости от операции показываются нужные поля (From, To, Account и т.д.).
 *      Один и тот же тип kd_op может иметь разные поля для разных операций.
 *   3. После заполнения — INSERT в ms_dok (action insert_dok).
 *
 * Логика полей (_fieldConfig):
 *   tp_opr = '1' (Receiving):  Supplier → Warehouse + Account, Payment, Contract
 *   tp_opr = '2' (Expenditure):
 *     pr_zpp=0: Warehouse → Customer + Ship To, Seller, Contract
 *     pr_zpp=1: Warehouse → Warehouse (внутреннее перемещение)
 *   tp_opr = '3' (Cash/Bank):
 *     pr_prd=0: только Account + Payment (чисто денежная операция)
 *     pr_prd=1: Supplier → Ship To + Account, Payment (сервис с контрагентом)
 *   tp_opr = '4' (Order): From → Destination + Ship To, Seller
 *   tp_opr = '7' (Workshop): Warehouse (откуда берут компоненты)
 *   tp_opr = '9' (Discount): Warehouse
 *
 * nm_dok в операции — следующий номер документа (автозаполнение).
 * Если nm_dok=0, пользователь вводит номер вручную.
 */

import * as ui from './UIKit/index.js';
import { apiCall } from './api.js';
import { appState } from './state.js';
import { trs } from './i18n.js';

// Справочники для From/To/Ship To/Seller/Account/Payment/Contract — общие
// для _loadRefOptions() (заполнение Combo) и _onRefPick() (какой this.vals.*
// обновлять по выбору).
const REF_KEY = {
  sprps:  { keyField: 'kd_ps', displayField: 'im_ps' },
  sprsk:  { keyField: 'nm_sk', displayField: 'im_sk' },
  sprka:  { keyField: 'nm_ka', displayField: 'im_ka' },
  spropl: { keyField: 'kd_opl', displayField: 'im_opl' },
  sprdg:  { keyField: 'kd_dg',  displayField: 'im_dg'  },
};

export class NewDocumentDialog {
  constructor(onSaved) {
    this.onSaved = onSaved;
    this.dialog  = null;
    this.op = { pr_ch: 0, tp_opr: '', pr_prd: 0, pr_prz: 0, pr_zpp: 0, nm_dok: 0, kd_go: 0 };
    this.vals = { nm_sk: 0, ou_sk: 0, kd_ps: 0, ou_ps: 0, kd_re: 0, nm_ka: 0, kd_opl: 0, kd_dg: 0, kd_kl: 0 };
    this.els = {};
  }

  _fieldConfig() {
    const { tp_opr, pr_prd, pr_zpp } = this.op;
    switch (tp_opr) {
      case '1': return {
        from: 'sprps', to: 'sprsk',
        shipto: false, seller: false, account: 'sprka', payment: 'spropl', contract: 'sprdg',
        fromLabel: 'Supplier', toLabel: 'Warehouse',
      };
      case '2': return pr_zpp ? {
        from: 'sprsk', to: 'sprsk',
        shipto: false, seller: false, account: false, payment: false, contract: false,
        fromLabel: 'From Warehouse', toLabel: 'To Warehouse',
      } : {
        from: 'sprsk', to: 'sprps',
        shipto: 'sprps', seller: 'sprps', account: false, payment: false, contract: 'sprdg',
        fromLabel: 'Warehouse', toLabel: 'Customer',
      };
      case '3': return pr_prd ? {
        from: 'sprps', to: 'sprps',
        shipto: false, seller: false, account: 'sprka', payment: 'spropl', contract: false,
        fromLabel: 'Supplier', toLabel: 'Ship To',
      } : {
        from: false, to: false,
        shipto: false, seller: false, account: 'sprka', payment: 'spropl', contract: false,
        fromLabel: '', toLabel: '',
      };
      case '4': return {
        from: 'sprps', to: 'sprps',
        shipto: 'sprps', seller: 'sprps', account: false, payment: false, contract: false,
        fromLabel: 'From', toLabel: 'Destination',
      };
      case '7': return {
        from: 'sprsk', to: false,
        shipto: false, seller: false, account: false, payment: false, contract: false,
        fromLabel: 'Warehouse', toLabel: '',
      };
      case '9': return {
        from: 'sprsk', to: false,
        shipto: false, seller: false, account: false, payment: false, contract: false,
        fromLabel: 'Warehouse', toLabel: '',
      };
      default: return { from: false, to: false, shipto: false, seller: false, account: false, payment: false, contract: false, fromLabel: '', toLabel: '' };
    }
  }

  // Combo вместо readOnly-инпута с кнопкой "↗" — единый паттерн выбора
  // значения по всему приложению (см. Orders/Projects). refId (имя таблицы)
  // задаётся позже через _updateFields(), поэтому опции грузятся не тут.
  _makeRefRow(key, label) {
    const row = document.createElement('div');
    row.className = 'nd-row'; row.dataset.field = key;
    const lbl = new ui.Label(label); lbl.element.className = 'nd-label';
    const combo = new ui.Combo('');
    combo.setMinChars(1);
    combo.element.style.flex = '1';
    combo.on('change', ({ option }) => { this._onRefPick(key, option); this._updateSaveState(); });
    row.append(lbl.element, combo.element);
    this.els[key] = { row, lbl, inp: combo };
    return row;
  }

  _makeTextRow(key, label) {
    const row = document.createElement('div');
    row.className = 'nd-row'; row.dataset.field = key;
    const lbl = new ui.Label(label); lbl.element.className = 'nd-label';
    let inp;
    if (key === 'dt_dk') {
      inp = new ui.DatePicker();
      inp.setValue(new Date().toISOString().slice(0, 10));
    } else {
      inp = new ui.Input();
    }
    inp.element.className += ' nd-input';
    row.append(lbl.element, inp.element);
    this.els[key] = { row, inp };
    return row;
  }

  // Combo-поле шапки документа: Project (для приходных) / Order (для расходных).
  // Оба поля пишутся в одну и ту же колонку ms_dok.nm_zak — Order и Project
  // не пересекаются (разные типы документов), общий формат — видимый номер-строка.
  _makeComboRow(key, label) {
    const row = document.createElement('div');
    row.className = 'nd-row'; row.dataset.field = key;
    const lbl = new ui.Label(label); lbl.element.className = 'nd-label';
    const combo = new ui.Combo('');
    combo.setMinChars(1);
    combo.element.style.flex = '1';
    row.append(lbl.element, combo.element);
    this.els[key] = { row, lbl, inp: combo };
    return row;
  }

  _buildBody() {
    const body = document.createElement('div');
    body.className = 'nd-form';

    // Select, не Combo — операций обычно немного (справочник sprchk),
    // нативный <select> достаточен и не требует поиска по подстроке.
    const opRow = document.createElement('div'); opRow.className = 'nd-row';
    const opLbl = new ui.Label(trs('Operation')); opLbl.element.className = 'nd-label';
    const opSelect = new ui.Combo(trs('— select operation —'));
    opSelect.setStrict(true).setMinChars(0);
    opSelect.element.style.flex = '1';
    opSelect.on('change', ({ option }) => { if (option) this._applyOperation(option.op); this._updateSaveState(); });
    opRow.append(opLbl.element, opSelect.element);
    this.els.op = { row: opRow, inp: opSelect };

    const numRow = this._makeTextRow('kd_dk', 'Number');
    const dateRow = this._makeTextRow('dt_dk', 'Date');
    // 'input' — на каждую клавишу (Number вводится вручную); 'change' у
    // DatePicker уже эмитится и на ручной ввод, и на выбор в календаре.
    this.els.kd_dk.inp.element.addEventListener('input', () => this._updateSaveState());
    this.els.dt_dk.inp.on('change', () => this._updateSaveState());
    body.append(opRow, numRow, dateRow);

    const dynRows = [
      this._makeRefRow('from',     'From'),
      this._makeRefRow('to',       'To'),
      this._makeRefRow('shipto',   'Ship To'),
      this._makeRefRow('seller',   'Seller'),
      this._makeRefRow('account',  'Account'),
      this._makeRefRow('payment',  'Payment'),
      this._makeRefRow('contract', 'Contract'),
    ];
    dynRows.forEach(r => body.appendChild(r));
    // nm_zak — общая колонка ms_dok: Project (для приходных) либо Order (для
    // расходных), никогда оба сразу — типы документов не пересекаются.
    body.append(this._makeComboRow('nm_zak', ''), this._makeTextRow('text', 'Comment'));

    // До выбора операции Number/Date недостижимы (операция не определена),
    // поэтому скрыты вместе с остальными зависящими от неё полями.
    ['kd_dk','dt_dk','from','to','shipto','seller','account','payment','contract','nm_zak','text'].forEach(k => {
      if (this.els[k]) this.els[k].row.style.display = 'none';
    });

    return body;
  }

  _updateFields() {
    // Операция выбрана — Number/Date теперь достижимы.
    if (this.els.kd_dk) this.els.kd_dk.row.style.display = '';
    if (this.els.dt_dk) this.els.dt_dk.row.style.display = '';

    const cfg = this._fieldConfig();
    const map = {
      from:     { ref: cfg.from,     label: cfg.fromLabel },
      to:       { ref: cfg.to,       label: cfg.toLabel   },
      shipto:   { ref: cfg.shipto,   label: trs('Ship To')     },
      seller:   { ref: cfg.seller,   label: trs('Seller')      },
      account:  { ref: cfg.account,  label: trs('Account')     },
      payment:  { ref: cfg.payment,  label: trs('Payment')     },
      contract: { ref: cfg.contract, label: trs('Contract')    },
    };
    Object.entries(map).forEach(([key, { ref, label }]) => {
      const el = this.els[key]; if (!el) return;
      el.row.style.display = ref ? '' : 'none';
      if (el.lbl) el.lbl.element.textContent = label;
      el._refId = ref;
      el.inp.setValue('');
      el.inp.setOptions([]);
      if (ref) {
        el.inp.setPlaceholder(`Type to search ${label.toLowerCase()}...`);
        this._loadRefOptions(key, ref);
      }
    });
    if (this.els.text) this.els.text.row.style.display = '';
    this._updateZakField();
  }

  // nm_zak: Project (открытые проекты) для приходных документов (tp_opr='1'),
  // Order (открытые заказы) для расходных (tp_opr='2'). Остальные типы — скрыто.
  async _updateZakField() {
    const el = this.els.nm_zak;
    if (!el) return;
    const { tp_opr } = this.op;

    let kind = null;
    if (tp_opr === '1') kind = 'project';
    else if (tp_opr === '2') kind = 'order';

    if (!kind) {
      el.row.style.display = 'none';
      el.inp.setValue('');
      el.inp.setOptions([]);
      return;
    }

    el.row.style.display = '';
    el.lbl.element.textContent = kind === 'project' ? 'Project' : 'Order';
    el.inp.setPlaceholder(kind === 'project' ? 'Type to search open project...' : 'Type to search open order...');
    el.inp.setValue('');

    try {
      const action = kind === 'project' ? 'get_projects' : 'get_orders';
      const numKey  = kind === 'project' ? 'nm_prj' : 'nm_zak';
      const { data } = await apiCall(action, {}); // show_closed не передан — только открытые
      const rows = data || [];
      el.inp.setOptions(rows.map(r => ({
        value: r[numKey],
        label: `#${r[numKey]}` + (r.customer ? ` — ${r.customer}` : '') + (r.text ? ` (${r.text})` : ''),
      })));
    } catch (e) {
      console.error(`Failed to load open ${kind}s:`, e);
    }
  }

  // Полный сброс "остальных" полей при выборе/смене операции — значения от
  // предыдущей операции (другой набор From/To и т.д.) не должны просачиваться
  // в новую. Number не трогаем — его выставляет сам _applyOperation (авто-номер
  // или очистка) сразу после вызова этого метода.
  _resetValues() {
    Object.keys(this.vals).forEach(k => { this.vals[k] = 0; });
    ['from','to','shipto','seller','account','payment','contract'].forEach(k => {
      if (this.els[k]) this.els[k].inp.setValue('');
    });
    if (this.els.dt_dk) this.els.dt_dk.inp.setValue(new Date().toISOString().slice(0, 10));
    if (this.els.text)  this.els.text.inp.setValue('');
    if (this.els.nm_zak) this.els.nm_zak.inp.setValue('');
  }

  async _loadOperations() {
    try {
      const { data } = await apiCall('get_operations', {});
      const rows = data || [];
      this.els.op.inp.setOptions(rows.map(op => ({ value: op.pr_ch, label: op.im_ch, op })));
    } catch (e) {
      console.error('Failed to load operations:', e);
    }
  }

  _applyOperation(op) {
    this.op = { pr_ch: +op.pr_ch, tp_opr: op.tp_opr, pr_prd: +op.pr_prd, pr_prz: +op.pr_prz, pr_zpp: +op.pr_zpp, nm_dok: +op.nm_dok, kd_go: +op.kd_go || 0 };
    if (this.op.nm_dok > 0) {
      this.els.kd_dk.inp.setValue(String(this.op.nm_dok));
      this.els.kd_dk.inp.element.readOnly = true;
    } else {
      this.els.kd_dk.inp.setValue('');
      this.els.kd_dk.inp.element.readOnly = false;
    }
    this._resetValues();
    this._updateFields();
  }

  // Заполняет Combo поля (from/to/shipto/seller/account/payment/contract)
  // записями справочника ref — сама подстановка выбранного значения в
  // this.vals делает _onRefPick().
  async _loadRefOptions(key, ref) {
    const meta = REF_KEY[ref];
    if (!meta) return;
    try {
      const r = await apiCall('get_reference_data', { table: ref, limit: 1000 });
      const rows = r.data?.data || [];
      const el = this.els[key];
      if (!el || el._refId !== ref) return; // операция сменилась, пока грузили — не применяем устаревший ответ
      el.inp.setOptions(rows.map(rec => ({
        value: +rec[meta.keyField] || 0,
        label: rec[meta.displayField] || String(rec[meta.keyField] || ''),
      })));
    } catch (e) {
      console.error(`Failed to load ${ref}:`, e);
    }
  }

  _onRefPick(fieldKey, option) {
    const el = this.els[fieldKey];
    const refId = el?._refId;
    if (!option || !refId) return;
    const keyVal = +option.value || 0;
    switch (fieldKey) {
      case 'from':
        if (refId === 'sprsk') this.vals.nm_sk = keyVal; else this.vals.kd_ps = keyVal; break;
      case 'to':
        if (refId === 'sprsk') {
          if (this.op.tp_opr === '2' && +this.op.pr_zpp) this.vals.ou_sk = keyVal;
          else this.vals.nm_sk = keyVal;
        } else if (this.op.tp_opr === '4' || (this.op.tp_opr === '3' && this.op.pr_prd))
          this.vals.ou_ps = keyVal;
        else this.vals.kd_ps = keyVal;
        break;
      case 'shipto':  this.vals.ou_ps  = keyVal; break;
      case 'seller':  this.vals.kd_re  = keyVal; break;
      case 'account': this.vals.nm_ka  = keyVal; break;
      case 'payment': this.vals.kd_opl = keyVal; break;
      case 'contract':this.vals.kd_dg  = keyVal; break;
    }
  }

  // Зеркалит валидацию server.php:insert_dok (та же последовательность
  // проверок по tp_opr), чтобы пользователь видел причину блокировки Save
  // сразу в диалоге, а не только после клика по кнопке через alert().
  _validate() {
    if (!this.op.pr_ch)            return trs('Select operation');
    if (!this.els.kd_dk.inp.getValue().trim()) return trs('Enter document number');
    if (!this.els.dt_dk.inp.getValue())        return trs('Enter date');

    const v = this.vals;
    switch (this.op.tp_opr) {
      case '1':
        if (!v.nm_sk) return trs('Enter warehouse (TO)');
        if (!v.kd_ps) return trs('Enter supplier (FROM)');
        break;
      case '2':
        if (!v.nm_sk) return trs('Enter source warehouse (FROM)');
        if (!v.kd_ps && !v.ou_sk) return trs('Enter customer (TO) or destination warehouse');
        if (v.nm_sk && v.ou_sk && v.nm_sk === v.ou_sk) return trs('Source and destination warehouses must differ');
        break;
      case '3':
        if (!v.nm_ka && !v.kd_kl) return trs('Enter bank account or person');
        if (v.nm_ka && v.kd_kl) return trs('Enter bank account OR person, not both');
        break;
      case '4':
        if (!v.ou_ps) return trs('Enter destination company (TO)');
        if (!v.kd_ps) return trs('Enter from company (FROM)');
        break;
      case '7':
      case '9':
        if (!v.nm_sk) return trs('Enter warehouse');
        break;
    }
    return null;
  }

  // Save недоступна, пока обязательные поля не заполнены — та же проверка,
  // что и перед отправкой, только без alert. Причина показывается прямо в
  // диалоге (this.hintEl), чтобы не заставлять искать её кликом по Save.
  _updateSaveState() {
    const err = this._validate();
    if (this.saveBtn) this.saveBtn.element.disabled = !!err;
    if (this.hintEl) this.hintEl.textContent = err || '';
  }

  async _save() {
    const err = this._validate();
    if (err) { alert(err); return; }
    const payload = {
      pr_ch:  this.op.pr_ch,  tp_opr: this.op.tp_opr, pr_prd: this.op.pr_prd,
      pr_prz: this.op.pr_prz, pr_zpp: this.op.pr_zpp,  kd_go:  this.op.kd_go,
      kd_dk:  this.els.kd_dk.inp.getValue().trim(),
      dt_dk:  this.els.dt_dk.inp.getValue(),
      nm_zak: this.els.nm_zak?.inp.getValue().trim() || '',
      text:   this.els.text?.inp.getValue().trim()   || '',
      pr_us:  appState.user?.user_id || 0,
      ...this.vals,
    };
    try {
      const res = await apiCall('insert_dok', payload);
      if (!res.success) { alert(trs('Error: {msg}').replace('{msg}', res.error || '')); return; }
      this.dialog.hide();
      if (this.onSaved) await this.onSaved();
    } catch (e) { alert(trs('Error: {msg}').replace('{msg}', e.message)); }
  }

  show() {
    this.dialog = new ui.Dialog(trs('[130] New Document'));
    this.dialog.setContent(this._buildBody());
    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    footer.style.justifyContent = 'space-between';
    this.hintEl = document.createElement('div');
    this.hintEl.className = 'nd-hint';
    const btns = document.createElement('div');
    btns.style.display = 'flex';
    btns.style.gap = '8px';
    this.saveBtn = new ui.Button(trs('Save'), () => this._save()); this.saveBtn.setType('primary'); this.saveBtn.setFKey('F2');
    const cancelBtn = new ui.Button(trs('Cancel'), () => this.dialog.hide()); cancelBtn.element; cancelBtn.setFKey('Esc');
    btns.append(this.saveBtn.element, cancelBtn.element);
    footer.append(this.hintEl, btns);
    this._updateSaveState();
    this.dialog.show();
    this._loadOperations();
  }
}
