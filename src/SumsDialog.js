/**
 * SumsDialog — дополнительные суммы к документу (аналог FmSumP.pas).
 *
 * Один диалог "Charges" показывает все доп. суммы документа (ms_sum) независимо
 * от типа (pr_sum). Колонка Type отображает категорию каждой строки.
 *
 * pr_sum: 0=Services (транспорт, упаковка), 1=Taxes (GST, PST), 2=Total
 * kd_sm  — ссылка на справочник sprsm (вид суммы)
 * sm_op / sm_opdl — сумма в основной и доп. валюте
 * kl_op / st_op   — кол-во × ставка (для услуг)
 *
 * [521] SumsDialog
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum } from './docUtils.js';
import { trs } from './i18n.js';

const TYPE_LABELS = { 0: 'Services', 1: 'Taxes', 2: 'Total' };
const TYPE_OPTIONS = [
  { value: 0, label: trs('Services') },
  { value: 1, label: trs('Taxes')    },
  { value: 2, label: trs('Total')    },
];

export class SumsDialog {
  /**
   * @param {object}   doc    — шапка документа {nm_zp, document_code}
   * @param {function} onDone — callback после изменений
   */
  constructor(doc, onDone) {
    // Backward-compat: old callers passed (doc, mode, onDone)
    if (typeof onDone === 'function' && arguments.length === 3) {
      onDone = arguments[2];
    } else if (typeof doc === 'object' && typeof onDone === 'string') {
      onDone = arguments[2];
    }
    this._doc    = doc;
    this._onDone = onDone;
    this._rows   = [];
    this._sprsm  = [];
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(`[521] ${trs('Charges')}  №${this._doc.document_code}`);
    this._dialog.setWidth('820px');
    this._dialog.setHeight('440px');
    this._dialog.setProperty('autoFocus', false);

    this._grid = new ui.Grid();
    this._grid.setProperty('hideToolbar', true);
    this._grid.setProperty('multiSelect', false);
    this._grid.setProperty('highlightRow', true);
    this._grid.setProperty('keyboard', true);
    this._grid.setHeaders([
      { key: 'im_sm',  label: trs('Description'), width: '220px' },
      { key: '_type',  label: trs('Type'),         width: '80px'  },
      { key: 'sm_op',  label: trs('Amount'),       width: '100px', align: 'right', editable: true, formatter: v => fmtNum(v, 2) },
      { key: 'text',   label: trs('Note'),         width: '220px', editable: true },
    ]);

    this._grid.on('celledit', (e) => this._onCellEdit(e));

    this._status = new ui.Label(trs('Loading…'));
    this._status.element.className = 'docs-statusbar';

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';
    wrap.appendChild(this._grid.element);
    this._grid.element.style.flex = '1';
    wrap.appendChild(this._status.element);
    this._dialog.setContent(wrap);

    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    const mkBtn = (lbl, cb) => { const b = new ui.Button(lbl, cb); footer.appendChild(b.element); return b; };

    mkBtn(trs('New'),    () => this._onNew());
    mkBtn(trs('Delete'), () => this._onDelete());
    mkBtn(trs('Close'),  () => this._dialog.hide());

    document.addEventListener('keydown', this._onKey = (e) => {
      if (!this._dialog.element?.isConnected || this._dialog.element.style.display === 'none') return;
      // Только когда это верхний диалог (поверх может быть confirm) и фокус не в поле ввода/правке ячейки —
      // там Delete/Insert правят текст, а не строки (A3-13)
      if (ui.Dialog._stack[ui.Dialog._stack.length - 1] !== this._dialog) return;
      if (e.target?.closest?.('input, textarea, select, [contenteditable="true"], td.editing')) return;
      if (e.key === 'Insert') { e.preventDefault(); this._onNew(); }
      if (e.key === 'Delete') { e.preventDefault(); this._onDelete(); }
    }, true);
  }

  async _load() {
    try {
      const [sumsRes, sprsmRes] = await Promise.all([
        apiPost('get_sums', { nm_zpd: this._doc.nm_zp }),   // no pr_sum → all
        this._sprsm.length
          ? Promise.resolve({ success: true, data: this._sprsm })
          : apiPost('get_sprsm', {}),
      ]);

      if (!sumsRes.success) throw new Error(sumsRes.error);
      if (sprsmRes.success) this._sprsm = sprsmRes.data || [];

      // Добавляем _type для отображения в гриде
      this._rows = (sumsRes.data || []).map(r => ({
        ...r,
        _type: TYPE_LABELS[r.pr_sum] ?? String(r.pr_sum),
      }));
      this._grid.setRows(this._rows);

      const total = this._rows.reduce((s, r) => s + parseFloat(r.sm_op || 0), 0);
      this._status.element.textContent =
        `Records: ${this._rows.length}   Total: ${total.toFixed(2)}`;
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  async _onNew() {
    if (!this._sprsm.length) { ui.Dialog.alert(trs('New'), trs('Types not loaded')); return; }

    const dlg = new ui.Dialog(trs('[521] New Charge'));
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('460px');
    dlg.setHeight('330px');

    const body = document.createElement('div');
    body.style.cssText = 'padding:14px 16px;display:grid;grid-template-columns:110px 1fr;gap:8px 12px;align-items:center;overflow:hidden;box-sizing:border-box';

    const mk = (text) => {
      const l = new ui.Label(text);
      l.element.style.cssText = 'font-weight:600;text-align:right;white-space:nowrap';
      return l;
    };

    // делаем Select заполняющим ячейку грида
    const fixSel = (sel) => {
      sel.element.style.cssText = 'display:block;width:100%;min-width:0;box-sizing:border-box';
      if (sel.selectElement) {
        sel.selectElement.style.width = '100%';
        sel.selectElement.style.boxSizing = 'border-box';
      }
    };

    const typeSel = new ui.Select();
    typeSel.setOptions(TYPE_OPTIONS.map(o => ({ value: o.value, label: o.label })));
    fixSel(typeSel);

    const descSel = new ui.Select();

    const filterDesc = (prSum) => {
      const num = parseInt(prSum);
      const opts = this._sprsm
        .filter(r => isNaN(num) || r.pr_sm === null || r.pr_sm === '' || +r.pr_sm === num)
        .map(r => ({ value: r.kd_sm, label: r.im_sm }));
      descSel.setOptions(opts);  // пересоздаёт selectElement
      fixSel(descSel);           // восстанавливаем ширину
    };

    typeSel.on('change', (e) => filterDesc(e.value));

    const amtInput = new ui.Input();
    amtInput.setValue('0');
    amtInput.element.style.width = '100%';

    const noteInput = new ui.Input();
    noteInput.element.style.width = '100%';

    body.appendChild(mk(trs('Type:')).element);        body.appendChild(typeSel.element);
    body.appendChild(mk(trs('Description:')).element); body.appendChild(descSel.element);
    body.appendChild(mk(trs('Amount:')).element);      body.appendChild(amtInput.element);
    body.appendChild(mk(trs('Note:')).element);        body.appendChild(noteInput.element);

    dlg.setContent(body);

    filterDesc(null);  // начальный список — все (тип не выбран)

    const footer = dlg.getFooter();
    footer.innerHTML = '';

    const okBtn = new ui.Button(trs('OK'), async () => {
      const typeVal = typeSel.getValue();
      if (typeVal === '' || typeVal === null) {
        ui.Dialog.alert(trs('Validation'), trs('Select a Type'));
        return;
      }
      const kd_sm = parseInt(descSel.getValue());
      if (!kd_sm) {
        ui.Dialog.alert(trs('Validation'), trs('Select a Description'));
        return;
      }
      const sm_op = parseFloat(amtInput.getValue());
      if (!sm_op) {
        ui.Dialog.alert(trs('Validation'), trs('Enter an Amount'));
        return;
      }
      const pr_sum = parseInt(typeVal);
      dlg.hide();
      try {
        const r = await apiPost('add_sum', {
          nm_zpd: this._doc.nm_zp,
          pr_sum,
          kd_sm,
          sm_op:   sm_op,
          sm_opdl: 0,
          kl_op:   0,
          st_op:   0,
          text:    noteInput.getValue() || '',
        });
        if (r.success) {
          await this._load();
          if (typeof this._onDone === 'function') this._onDone();
        } else {
          ui.Dialog.alert(trs('Error'), r.error);
        }
      } catch (e) {
        ui.Dialog.alert(trs('Error'), e.message);
      }
    });
    footer.appendChild(okBtn.element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);

    dlg.show();
    if (dlg.contentElement) dlg.contentElement.style.overflow = 'hidden';
  }

  async _onDelete() {
    const idx = this._grid.currentRow;
    if (idx < 0 || !this._rows[idx]) {
      ui.Dialog.alert(trs('Delete'), trs('Select a row first'));
      return;
    }
    const row = this._rows[idx];
    ui.Dialog.confirm(
      trs('Delete "{name}"  {amount}?').replace('{name}', row.im_sm).replace('{amount}', row.sm_op),
      async () => {
        try {
          const r = await apiPost('delete_sum', { nm_zp: row.nm_zp });
          if (r.success) {
            await this._load();
            if (typeof this._onDone === 'function') this._onDone();
          } else {
            ui.Dialog.alert(trs('Error'), r.error);
          }
        } catch (e) {
          ui.Dialog.alert(trs('Error'), e.message);
        }
      }
    );
  }

  async _onCellEdit(e) {
    const row = e.row;   // объект строки, а не индекс: после сортировки/фильтра индекс не совпадает с this._rows (A3-02)
    if (!row?.nm_zp) return;

    row[e.column] = e.value;

    try {
      await apiPost('update_sum', {
        nm_zp:   row.nm_zp,
        kd_sm:   row.kd_sm,
        sm_op:   row.sm_op   || 0,
        sm_opdl: row.sm_opdl || 0,
        kl_op:   row.kl_op   || 0,
        st_op:   row.st_op   || 0,
        kd_n1:   row.kd_n1   || 0,
        kd_n2:   row.kd_n2   || 0,
        text:    row.text    || '',
      });
      const total = this._rows.reduce((s, r) => s + parseFloat(r.sm_op || 0), 0);
      this._status.element.textContent =
        `Records: ${this._rows.length}   Total: ${total.toFixed(2)}`;
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  async show() {
    this._dialog.show();
    await this._load();
    return this;
  }

  destroy() {
    document.removeEventListener('keydown', this._onKey, true);
  }
}
