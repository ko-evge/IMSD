/**
 * PersonalDialog — исполнители документа (аналог FmISP.pas).
 *
 * Показывает список исполнителей из ms_rab, привязанных к документу (nm_zpd).
 * Колонки: Person (sprkl.im_kl), Department (sprpd.im_pd), Quantity (kl_op), Comment (text).
 *
 * [531] PersonalDialog
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum } from './docUtils.js';
import { trs } from './i18n.js';

export class PersonalDialog {
  constructor(doc, onDone) {
    this._doc    = doc;
    this._onDone = onDone;
    this._rows   = [];
    this._sprkl  = [];
    this._sprpd  = [];
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(`[531] ${trs('Personal')}  №${this._doc.document_code}`);
    this._dialog.setWidth('820px');
    this._dialog.setHeight('440px');
    this._dialog.setProperty('autoFocus', false);

    this._grid = new ui.Grid();
    this._grid.setProperty('hideToolbar', true);
    this._grid.setProperty('multiSelect', false);
    this._grid.setProperty('highlightRow', true);
    this._grid.setProperty('keyboard', true);
    this._grid.setHeaders([
      { key: 'im_kl', label: trs('Person'),     width: '220px' },
      { key: 'im_pd', label: trs('Department'), width: '180px' },
      { key: 'kl_op', label: trs('Quantity'),   width: '90px',  align: 'right', editable: true, formatter: v => fmtNum(v, 2) },
      { key: 'text',  label: trs('Comment'),    width: '220px', editable: true },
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
      const [rabRes, klRes, pdRes] = await Promise.all([
        apiPost('get_rab', { nm_zpd: this._doc.nm_zp }),
        this._sprkl.length ? Promise.resolve({ success: true, data: this._sprkl }) : apiPost('get_sprkl', {}),
        this._sprpd.length ? Promise.resolve({ success: true, data: this._sprpd }) : apiPost('get_sprpd', {}),
      ]);

      if (!rabRes.success) throw new Error(rabRes.error);
      if (klRes.success) this._sprkl = klRes.data || [];
      if (pdRes.success) this._sprpd = pdRes.data || [];

      this._rows = rabRes.data || [];
      this._grid.setRows(this._rows);

      this._status.element.textContent = trs('Records: {count}').replace('{count}', this._rows.length);
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  async _onNew() {
    const dlg = new ui.Dialog(trs('[531] New Executor'));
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

    const fixSel = (sel) => {
      sel.element.style.cssText = 'display:block;width:100%;min-width:0;box-sizing:border-box';
      if (sel.selectElement) {
        sel.selectElement.style.width = '100%';
        sel.selectElement.style.boxSizing = 'border-box';
      }
    };

    const personSel = new ui.Select();
    personSel.setOptions(this._sprkl.map(r => ({ value: r.kd_kl, label: r.im_kl })));
    fixSel(personSel);

    const deptSel = new ui.Select();
    deptSel.setOptions([{ value: 0, label: trs('—') }, ...this._sprpd.map(r => ({ value: r.kd_pd, label: r.im_pd }))]);
    fixSel(deptSel);

    const qtyInput = new ui.Input();
    qtyInput.setValue('0');
    qtyInput.element.style.width = '100%';

    const noteInput = new ui.Input();
    noteInput.element.style.width = '100%';

    body.appendChild(mk(trs('Person:')).element);     body.appendChild(personSel.element);
    body.appendChild(mk(trs('Department:')).element); body.appendChild(deptSel.element);
    body.appendChild(mk(trs('Quantity:')).element);   body.appendChild(qtyInput.element);
    body.appendChild(mk(trs('Comment:')).element);    body.appendChild(noteInput.element);

    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';

    const okBtn = new ui.Button(trs('OK'), async () => {
      const kd_kl = parseInt(personSel.getValue());
      if (!kd_kl) { ui.Dialog.alert(trs('Validation'), trs('Select a Person')); return; }
      dlg.hide();
      try {
        const r = await apiPost('add_rab', {
          nm_zpd: this._doc.nm_zp,
          kd_kl,
          kd_pd:  parseInt(deptSel.getValue()) || 0,
          kl_op:  parseFloat(qtyInput.getValue()) || 0,
          text:   noteInput.getValue() || '',
          kd_dk:  this._doc.document_code || '',
          kd_op:  this._doc.kd_op || '',
          dt_dk:  this._doc.document_date || '',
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
      trs('Delete "{name}"?').replace('{name}', row.im_kl),
      async () => {
        try {
          const r = await apiPost('delete_rab', { nm_zp: row.nm_zp });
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
      await apiPost('update_rab', {
        nm_zp:  row.nm_zp,
        kd_kl:  row.kd_kl || 0,
        kd_pd:  row.kd_pd || 0,
        kl_op:  row.kl_op || 0,
        text:   row.text  || '',
      });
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
