/**
 * SerialNumberDialog — ввод серийных номеров для строки прихода.
 *
 * Аналог FmBrandIn.pas (Delphi). Упрощённая модель для Receiving (kd_op=1):
 * при приходе S/N вводятся вручную (сканер или клавиатура).
 *
 * Таблицы:
 *   SPRSER — мастер-реестр S/N: nm_zpo=строка ms_opr, st_dk='0' занят
 *   MS_SER — привязка S/N к документу (nm_zpr=nm_zp документа)
 *
 * UI:
 *   - Верхняя строка: название товара + счётчик (введено / ожидается)
 *   - Поле ввода: ввод/сканирование S/N → Enter добавляет
 *   - Грид: список введённых S/N с кнопкой Delete
 *   - Footer: Close
 */

import * as ui from './UIKit/index.js';
import { apiPost } from './docUtils.js';
import { trs } from './i18n.js';

export class SerialNumberDialog {
  /**
   * @param {object} line  — строка ms_opr: { nm_zp, nm_zpr, kd_im, nm_im, kol_op }
   *   nm_zp  — nm_zp строки ms_opr (используется как nm_zpo в SPRSER/MS_SER)
   *   nm_zpr — nm_zp документа ms_dok
   *   kd_im  — код товара
   *   nm_im  — название товара
   *   kol_op — ожидаемое количество S/N
   */
  constructor(line) {
    this.line    = line;
    this.serials = []; // загруженные из БД
    this._build();
  }

  _build() {
    const { nm_im, kol_op } = this.line;

    this.dialog = new ui.Dialog(trs('[302] Serial Numbers'));
    this.dialog.setWidth('520px');
    this.dialog.setHeight('480px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── Заголовок товара ─────────────────────────────────────────────────────
    const itemBar = document.createElement('div');
    itemBar.style.cssText = 'padding:8px 12px;background:var(--bg-info-subtle);border-bottom:1px solid var(--border-info-subtle);flex-shrink:0';

    const itemName = new ui.Label(nm_im || '—');
    itemName.element.style.cssText = 'font-weight:600;font-size:13px;color:var(--text-primary)';

    this._counter = new ui.Label(trs(''));
    this._counter.element.style.cssText = 'font-size:12px;color:var(--text-muted);margin-top:2px';
    this._updateCounter();

    itemBar.appendChild(itemName.element);
    itemBar.appendChild(this._counter.element);
    wrap.appendChild(itemBar);

    // ── Поле ввода ───────────────────────────────────────────────────────────
    const inputBar = document.createElement('div');
    inputBar.style.cssText = 'display:flex;gap:8px;padding:10px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0;align-items:center';

    const label = new ui.Label(trs('Serial №:'));
    label.element.style.cssText = 'font-size:13px;color:var(--text-secondary);flex-shrink:0;white-space:nowrap';

    this._input = new ui.Input();
    this._input.element.style.flex = '1';
    this._input.element.placeholder = trs('Scan or type serial number…');
    this._input.element.addEventListener('keydown', e => {
      if (e.key === 'Enter') { e.preventDefault(); this._add(); }
    });

    const addBtn = new ui.Button(trs('Add'), () => this._add());
    addBtn.setType('primary');

    inputBar.appendChild(label.element);
    inputBar.appendChild(this._input.element);
    inputBar.appendChild(addBtn.element);
    wrap.appendChild(inputBar);

    // ── Грид ─────────────────────────────────────────────────────────────────
    this.grid = new ui.Grid();
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);
    this.grid.setProperty('multiSelect', false);
    this.grid.setHeaders([
      { key: 'nn',     label: trs('#'),         width: '36px' },
      { key: 'nm_ser', label: trs('Serial №'),  width: '260px' },
      { key: 'nm_srp', label: trs('Part №'),    width: '160px' },
      { key: 'del',    label: trs(''),          width: '36px',
        formatter: () => '<span style="color:var(--error-color);cursor:pointer;font-size:16px;line-height:1" title="Delete">✕</span>' },
    ]);

    // Клик на колонку удаления
    this.grid.on('cellClick', e => {
      // cellClick отдаёт { column: номер колонки, row: индекс в filteredRows }; _delete ждёт индекс в исходных
      // rows (A3-04). Колонка «✕» — четвёртая (3).
      if (e.column === 3) this._delete(this.grid.getProperty('rows', []).indexOf(this.grid.filteredRows[e.row]));
    });

    // Del на клавиатуре
    this.grid.element.addEventListener('keydown', e => {
      if (e.key === 'Delete') { e.preventDefault(); this._delete(this.grid.currentRow); }
    });

    const gridWrap = document.createElement('div');
    gridWrap.style.cssText = 'flex:1;min-height:0;display:flex;flex-direction:column';
    gridWrap.appendChild(this.grid.element);
    wrap.appendChild(gridWrap);

    this.dialog.setContent(wrap);

    // ── Footer ───────────────────────────────────────────────────────────────
    const footer = this.dialog.getFooter();
    footer.innerHTML = '';
    const closeBtn = new ui.Button(trs('Close'), () => this.dialog.hide());
    closeBtn.setFKey('Esc');
    footer.appendChild(closeBtn.element);
  }

  _updateCounter() {
    const expected = parseFloat(this.line.kol_op || 0);
    const entered  = this.serials.length;
    const ok = entered >= expected && expected > 0;
    this._counter.element.textContent = trs('Entered: {entered} / Expected: {expected}').replace('{entered}', entered).replace('{expected}', expected);
    this._counter.element.style.color = ok ? 'var(--success-color)' : (entered > 0 ? 'var(--warning-color)' : 'var(--text-muted)');
  }

  _renderGrid() {
    this.grid.setRows(this.serials.map((s, i) => ({
      nn:     i + 1,
      nm_ser: s.nm_ser,
      nm_srp: s.nm_srp || '',
      del:    '',
      _raw:   s,
    })));
    this._updateCounter();
  }

  async show() {
    this.dialog.show();
    await this._load();
    setTimeout(() => this._input.element.focus(), 100);
  }

  async _load() {
    try {
      const r = await apiPost('get_serial_numbers', { nm_zpo: this.line.nm_zp });
      if (!r.success) throw new Error(r.error);
      this.serials = r.data || [];
      this._renderGrid();
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  async _add() {
    const nm_ser = this._input.getValue().trim();
    if (!nm_ser) return;

    // Проверить дубликат локально
    if (this.serials.find(s => s.nm_ser === nm_ser)) {
      ui.Dialog.alert(trs('Duplicate'), `Serial number already in list: ${nm_ser}`);
      this._input.element.select();
      return;
    }

    try {
      const r = await apiPost('add_serial_number', {
        nm_zpo: this.line.nm_zp,
        nm_zpr: this.line.nm_zpr,
        kd_im:  this.line.kd_im,
        nm_ser,
      });
      if (!r.success) throw new Error(r.error);
      this.serials.push({ nm_ser, nm_srp: '' });
      this._renderGrid();
      this._input.setValue('');
      this._input.element.focus();
    } catch (e) {
      ui.Dialog.alert(trs('Error'), e.message);
    }
  }

  async _delete(idx) {
    if (idx < 0 || idx >= this.serials.length) return;
    const s = this.serials[idx];

    ui.Dialog.confirm(trs('Delete serial number: {num}?').replace('{num}', s.nm_ser), async () => {
      try {
        const r = await apiPost('delete_serial_number', {
          nm_ser: s.nm_ser,
          nm_zpo: this.line.nm_zp,
        });
        if (!r.success) throw new Error(r.error);
        this.serials.splice(idx, 1);
        this._renderGrid();
        this._input.element.focus();
      } catch (e) {
        ui.Dialog.alert(trs('Error'), e.message);
      }
    });
  }
}
