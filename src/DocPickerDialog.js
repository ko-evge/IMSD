/**
 * DocPickerDialog — модальный поиск документа с полной панелью фильтров
 * (номер, контрагент, диапазон дат, тип операции). Общий модуль (вынесен из
 * DokKasDialog.js 2026-07-13, где родился для поля "Linked doc") — простой
 * Combo не подходит, документов могут быть сотни, один текстовый инпут не
 * даёт точно найти нужный.
 *
 * Второе применение — Reports (F5), категория Document Reports: эти отчёты
 * требуют конкретный документ (nm_zpd), открыть их из общего списка без
 * контекста нельзя — сначала находим документ здесь.
 *
 * [503] DocPickerDialog
 */

import * as ui from './UIKit/index.js';
import { apiPost } from './docUtils.js';
import { trs } from './i18n.js';

export class DocPickerDialog {
    constructor(onSelect) {
        this._onSelect = onSelect;
        this._rows = [];
    }

    show() {
        const dlg = new ui.Dialog(trs('[503] Select Document'));
        const w = Math.min(Math.floor(window.innerWidth * 0.7), 900);
        const h = Math.min(Math.floor(window.innerHeight * 0.75), 640);
        dlg.setWidth(w + 'px');
        dlg.setHeight(h + 'px');
        dlg.setFillSpace(true);
        this._dlg = dlg;

        const wrap = document.createElement('div');
        wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

        // ── filter panel ────────────────────────
        const bar = document.createElement('div');
        bar.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;padding:10px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0;align-items:center';

        const mkField = (labelText, widthPx) => {
            const box = document.createElement('div');
            box.style.cssText = `display:flex;flex-direction:column;gap:2px;width:${widthPx}px`;
            const lbl = document.createElement('label');
            lbl.textContent = trs(labelText);
            lbl.style.cssText = 'font-size:11px;color:var(--text-muted)';
            box.appendChild(lbl);
            return box;
        };

        const boxDoc = mkField(trs('Document #'), 130);
        this._fDoc = new ui.Input();
        boxDoc.appendChild(this._fDoc.element);

        const boxCompany = mkField(trs('Company'), 200);
        this._fCompany = new ui.Combo(trs('Search company... (space = show all)'));
        this._fCompany.setMinChars(1);
        this._fCompanySelected = '';
        boxCompany.appendChild(this._fCompany.element);
        apiPost('get_reference_data', { table: 'sprps', limit: 2000 }).then(r => {
            const rows = r?.data?.data || r?.data || [];
            this._fCompany.setOptions(rows.map(x => ({ value: x.kd_ps, label: x.im_ps || `#${x.kd_ps}` })));
        }).catch(() => {});
        this._fCompany.on('change', ({ label }) => { this._fCompanySelected = label || ''; });

        const boxFrom = mkField(trs('Date from'), 130);
        this._fFrom = new ui.Input();
        this._fFrom.element.type = 'date';
        boxFrom.appendChild(this._fFrom.element);

        const boxTo = mkField(trs('Date to'), 130);
        this._fTo = new ui.Input();
        this._fTo.element.type = 'date';
        boxTo.appendChild(this._fTo.element);

        const boxOp = mkField(trs('Operation'), 160);
        this._fOp = new ui.Select();
        this._fOp.setOptions([{ value: '', label: trs('— any —') }]);
        boxOp.appendChild(this._fOp.element);
        apiPost('get_reference_data', { table: 'sprchk', limit: 200 }).then(r => {
            const rows = r?.data?.data || r?.data || [];
            const options = [{ value: '', label: trs('— any —') }];
            rows.forEach(x => options.push({ value: String(x.pr_ch), label: x.im_ch || `#${x.pr_ch}` }));
            this._fOp.setOptions(options);
        }).catch(() => {});

        [this._fDoc, this._fCompany, this._fFrom, this._fTo].forEach(inp => {
            inp.element.addEventListener('keydown', (e) => { if (e.key === 'Enter') this._search(); });
        });

        bar.append(boxDoc, boxCompany, boxFrom, boxTo, boxOp);

        const btnBox = document.createElement('div');
        btnBox.style.cssText = 'display:flex;align-items:flex-end;gap:6px';
        const searchBtn = new ui.Button(trs('Search'), () => this._search());
        searchBtn.setType('primary');
        const clearBtn = new ui.Button(trs('Clear'), () => this._clear());
        btnBox.append(searchBtn.element, clearBtn.element);
        bar.appendChild(btnBox);

        wrap.appendChild(bar);

        // ── results grid ─────────────────────────
        this.grid = new ui.Grid();
        this.grid.setProperty('multiSelect', false);
        this.grid.setProperty('highlightRow', true);
        this.grid.setProperty('hideToolbar', true);
        this.grid.setHeaders([
            { key: 'kd_dk',  label: trs('Document #'), width: '110px', sortable: true },
            { key: 'dt_dk',  label: trs('Date'),        width: '100px', sortable: true },
            { key: 'op_name', label: trs('Operation'),  width: '140px' },
            { key: 'nm_ps',  label: trs('Company'),     width: '220px' },
        ]);
        this.grid.on('rowDoubleClick', () => this._select());

        const gw = document.createElement('div');
        gw.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
        gw.appendChild(this.grid.element);
        wrap.appendChild(gw);

        this._status = new ui.Label(trs('Enter search criteria and press Search'));
        this._status.element.className = 'dpri-status';
        wrap.appendChild(this._status.element);

        dlg.setContent(wrap);

        const footer = dlg.getFooter();
        footer.innerHTML = '';
        const selBtn = new ui.Button(trs('Select'), () => this._select());
        selBtn.setType('primary');
        const cancelBtn = new ui.Button(trs('Cancel'), () => dlg.close());
        footer.style.cssText = 'display:flex;gap:8px;justify-content:flex-end;padding:8px 14px';
        footer.append(selBtn.element, cancelBtn.element);

        dlg.show();
        setTimeout(() => this._fDoc.element.focus(), 80);
    }

    _clear() {
        this._fDoc.setValue('');
        this._fCompany.input.value = '';
        this._fCompanySelected = '';
        this._fFrom.setValue('');
        this._fTo.setValue('');
        this._fOp.setValue('');
    }

    async _search() {
        this._status.setText(trs('Searching…'));
        try {
            const r = await apiPost('search_documents', {
                kd_dk:   this._fDoc.getValue().trim(),
                company: (this._fCompanySelected || this._fCompany.input.value).trim(),
                dt_from: this._fFrom.getValue(),
                dt_to:   this._fTo.getValue(),
                pr_ch:   this._fOp.getValue(),
            });
            this._rows = r?.data?.data || r?.data || [];
            this.grid.setRows(this._rows);
            this._status.setText(trs('Found: {n}').replace('{n}', this._rows.length));
        } catch (e) {
            this._status.setText(trs('Search error'));
        }
    }

    _select() {
        const row = this._rows[this.grid.currentRow];
        if (!row) { ui.Dialog.alert(trs('Select Document'), trs('Select a document first')); return; }
        this._dlg.close();
        this._onSelect(row);
    }
}
