/**
 * CalculateDialog — пересчёт цен прихода (аналог FmOpSum.pas).
 *
 * Товар приходуется по двум ценам:
 *   sm_op  = Cost (закупочная/складская цена)
 *   sm_op1 = Price (цена прихода)
 *   sm_opdl / sm_op1dl — то же в валюте (dollars)
 *
 * 9 операций:
 *   1. Cost = Price         — синхронизация (пустую заполняет из непустой)
 *   2. Convert from $       — sm_op = sm_opdl × rate
 *   3. Convert to $         — sm_opdl = sm_op / rate
 *   4. Add expenses → Cost  — RASZATD(0): распределяет Services в Cost И Price
 *   5. Add expenses → Price — RASZATD(1): распределяет Services только в Cost
 *   6. Margin/Discount      — Cost = Price + Price × (discount% / 100)
 *   7. Round $ prices       — округление sm_opdl
 *   8. Round prices         — округление sm_op
 *   9. Clear prices         — обнуление всех 4 цен
 *
 * [530] CalculateDialog
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum } from './docUtils.js';
import { trs } from './i18n.js';

export class CalculateDialog {
  constructor(doc, onDone) {
    this._doc    = doc;
    this._onDone = onDone;
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(`[530] ${trs('Calculate')} — №${this._doc.document_code}`);
    this._dialog.setWidth('520px');
    this._dialog.setProperty('autoFocus', false);

    const body = document.createElement('div');
    body.style.cssText = 'display:flex;flex-direction:column;gap:6px;padding:12px';

    // ── Кнопки операций ──
    const mkBtn = (label, cb) => {
      const b = new ui.Button(label, () => this._confirm(label, cb));
      b.element.style.cssText = 'text-align:left;width:100%';
      body.appendChild(b.element);
    };

    mkBtn(trs('Cost = Price (sync prices)'),              () => this._exec('calc_sync'));
    mkBtn(trs('Convert prices from $'),                   () => this._exec('calc_from_dollar', { rate: this._getRate() }));
    mkBtn(trs('Convert prices to $'),                     () => this._exec('calc_to_dollar',   { rate: this._getRate() }));

    body.appendChild(this._separator());

    mkBtn(trs('Add expenses in Cost and Price'),          () => this._exec('calc_add_expenses', { tip: 0 }));
    mkBtn(trs('Add expenses in Cost only'),               () => this._exec('calc_add_expenses', { tip: 1 }));

    body.appendChild(this._separator());

    mkBtn(trs('Calculate Margin/Discount of arrival'),    () => this._exec('calc_margin', { percent: this._getDiscount() }));

    body.appendChild(this._separator());

    mkBtn(trs('Round $ prices'),                          () => this._exec('calc_round', { field: 'dl', decimals: this._getRound() }));
    mkBtn(trs('Round prices'),                            () => this._exec('calc_round', { field: 'op', decimals: this._getRound() }));

    body.appendChild(this._separator());

    mkBtn(trs('Clear all prices'),                        () => this._exec('calc_clear'));

    body.appendChild(this._separator());

    // ── Параметры ──
    const params = document.createElement('div');
    params.style.cssText = 'display:flex;gap:16px;align-items:center;padding:8px 0';

    const mkInp = (label, key, width, value) => {
      const wrap = document.createElement('div');
      wrap.style.cssText = 'display:flex;align-items:center;gap:4px';
      const lbl = document.createElement('span');
      lbl.style.cssText = 'font-size:12px;color:var(--text-secondary)';
      lbl.textContent = label;
      const inp = new ui.Input();
      inp.element.type = 'number';
      inp.element.step = 'any';
      inp.element.style.width = width;
      if (value) inp.setValue(String(value));
      wrap.appendChild(lbl);
      wrap.appendChild(inp.element);
      this[`_inp_${key}`] = inp;
      params.appendChild(wrap);
    };

    mkInp(trs('Rate:'), 'rate', '120px', '');
    mkInp(trs('Discount %:'), 'discount', '100px', '');
    mkInp(trs('Round:'), 'round', '80px', '2');

    body.appendChild(params);

    this._statusLabel = document.createElement('div');
    this._statusLabel.style.cssText = 'font-size:12px;color:var(--text-muted);padding:4px 0';
    body.appendChild(this._statusLabel);

    this._dialog.setContent(body);

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Close'), () => this._dialog.hide()).element);
  }

  _separator() {
    const hr = document.createElement('hr');
    hr.style.cssText = 'border:none;border-top:1px solid var(--border-color);margin:2px 0';
    return hr;
  }

  _getRate()     { return parseFloat(this._inp_rate.getValue()) || 0; }
  _getDiscount() { return parseFloat(this._inp_discount.getValue()) || 0; }
  _getRound()    { return parseInt(this._inp_round.getValue()) || 2; }

  _confirm(label, cb) {
    ui.Dialog.confirm(trs('Execute: {action}?').replace('{action}', label), cb);
  }

  async _exec(action, extra = {}) {
    this._statusLabel.textContent = trs('Executing…');
    try {
      const r = await apiPost(action, { nm_zp: this._doc.nm_zp, ...extra });
      if (!r.success) throw new Error(r.error || trs('Operation failed'));
      this._statusLabel.textContent = r.message || 'Operation completed';
      if (typeof this._onDone === 'function') this._onDone();
    } catch (e) {
      this._statusLabel.textContent = '';
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  show() {
    this._dialog.show();
    return this;
  }
}
