/**
 * DokKasDialog — форма денежных операций (kd_op = '3', pr_prd = 0).
 *
 * Cash/Bank — фиксирует движение денег: поступления, выплаты, переводы.
 * Документ привязан к банковскому счёту (nm_ka → sprka).
 *
 * Строки документа (ms_opr) описывают отдельные транзакции:
 *   sm_op  = DEBIT  — деньги уходят (платёж поставщику, зарплата и т.д.)
 *   sm_op1 = CREDIT — деньги приходят (оплата от клиента, возврат и т.д.)
 *   Одна строка может содержать и debit и credit (редко — для сложных проводок).
 *
 * Для перевода между своими счетами: nm_ka (FROM) + nm_kap (TO).
 * Привязки: kd_kl (физлицо → sprkl) и kd_ps (компания → sprps) — оба Combo
 *   с поиском, не голый числовой код, kd_dkk/dt_dkk (номер и дата связанного документа),
 *   nm_zak (заказ), kd_opk (Operation → spropk — первое поле строки, категория
 *   операции для отчётов/будущей бухгалтерии; опционально — продажа/покупка/
 *   оплата услуг и т.п.; см. [[unimplemented_doc_types_2026_07_11]] в памяти —
 *   сознательно НЕ отдельный тип документа, поле на кассовой строке).
 *   Description (textp) — служебная свободная пометка, по ней отчёт не
 *   строится, поэтому в форме/таблице стоит последней.
 *
 * KasLineDialog — попап ввода одной строки: Operation (Combo → spropk) первым,
 *   суммы debit/credit, счета FROM/TO (dropdown из sprka), компания
 *   (Combo → sprps), коды контрагентов, linked doc, Description последней.
 *
 * Статус-бар: итого Out (sm_op), итого In (sm_op1), Net = In − Out.
 *
 * kd_op = '3', pr_prd > 0 — в старой версии отдельный "сервисный" документ
 * (FmDokServ, ms_sum-строки + счёт-фактура на 2 стороны + налог). РЕШЕНИЕ
 * (2026-07-11): не делаем отдельно — всё укладываем в обычную кассу, причина
 * операции (в т.ч. "оплата услуг") — через kd_opk выше, не через pr_prd.
 * Кнопки / клавиши: New (Ins), Delete (Del), Edit (F4), Close (Esc).
 */

import * as ui from './UIKit/index.js';
import { apiPost, hrow as headerRow, makeDocToolbar } from './docUtils.js';
import { processDocument } from './processing.js';
import { ReportPriDialog } from './ReportPriDialog.js';
import { DocPickerDialog } from './DocPickerDialog.js';
import { trs } from './i18n.js';


// ─────────────────────────────────────────────
// Sub-dialog: enter a new / edit a cash line
// ─────────────────────────────────────────────
class KasLineDialog {
    constructor(initial, accounts, onSave) {
        this._accounts = accounts;
        this._onSave   = onSave;
        this._init     = initial || {};
        this._dlg      = null;
        this._inputs   = {};
    }

    show() {
        const dlg = new ui.Dialog(this._init.nm_zp ? `[502] ${trs('Edit Line')}` : `[502] ${trs('New Line')}`);
        dlg.setWidth('520px');
        this._dlg = dlg;

        const body = document.createElement('div');
        body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:14px';

        const mk = (label, key, type = 'text', val = '') => {
            const row = document.createElement('div');
            row.style.cssText = 'display:flex;align-items:center;gap:8px';
            const lbl = new ui.Label(label);
            lbl.element.style.cssText = 'width:110px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
            const inp = new ui.Input();
            const inpEl = inp.element;
            if (type === 'number') { inpEl.type = 'number'; inpEl.step = 'any'; }
            else if (type === 'date') { inpEl.type = 'date'; }
            inp.setValue(val !== null ? String(val ?? '') : '');
            row.appendChild(lbl.element); row.appendChild(inp.element);
            this._inputs[key] = inp;
            return row;
        };

        // Account selector FROM
        const mkSelect = (label, key, val = '') => {
            const row = document.createElement('div');
            row.style.cssText = 'display:flex;align-items:center;gap:8px';
            const lbl = new ui.Label(label);
            lbl.element.style.cssText = 'width:110px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
            const sel = new ui.Select();
            sel.element.style.flex = '1';
            const options = [{ value: '', label: trs('— none —') }];
            this._accounts.forEach(a => options.push({ value: String(a.nm_ka), label: a.im_ka }));
            sel.setOptions(options);
            sel.setValue(String(val ?? ''));
            row.appendChild(lbl.element); row.appendChild(sel.element);
            this._inputs[key] = sel;
            return row;
        };

        // Combo — поиск по справочнику вместо голого числового кода (компания —
        // основная завязка "деньги ↔ поставщик/покупатель", вводить его как
        // произвольное число неюзабельно). Причина операции (kd_opk → spropk)
        // тоже Combo — опциональна, старая система тоже не делала обязательной.
        const mkCombo = (label, key, placeholder, refTable, refCode, refName, val) => {
            const row = document.createElement('div');
            row.style.cssText = 'display:flex;align-items:center;gap:8px';
            const lbl = new ui.Label(label);
            lbl.element.style.cssText = 'width:110px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
            const combo = new ui.Combo(placeholder);
            combo.setMinChars(1);
            combo.element.style.flex = '1';
            this._inputs[key] = { getValue: () => this[`_${key}Selected`] || 0, element: combo.input };
            this[`_${key}Selected`] = val || 0;
            row.appendChild(lbl.element); row.appendChild(combo.element);
            apiPost('get_reference_data', { table: refTable, limit: 2000 }).then(r => {
                const rows = r?.data?.data || r?.data || [];
                combo.setOptions(rows.map(x => ({
                    value: x[refCode],
                    label: x[refName] || `#${x[refCode]}`,
                })));
                if (val) combo.setValue(val);
                combo.on('change', ({ value }) => { this[`_${key}Selected`] = value || 0; });
            }).catch(() => {});
            return row;
        };

        // Linked document — раньше номер/дата вводились текстом вручную:
        // kd_dk не уникален сам по себе (составной ключ kd_dk+dt_dk), опечатка
        // в любом из двух полей давала несуществующую/не ту связку без всякой
        // проверки. Простой Combo тоже не годится — документов могут быть
        // сотни, один текстовый инпут не даёт точно найти нужный. Поле —
        // readonly-дисплей + кнопка, открывающая DocPickerDialog с полной
        // панелью фильтров (номер/контрагент/даты/операция).
        const mkDocPicker = (label, key, val, valDate) => {
            const row = document.createElement('div');
            row.style.cssText = 'display:flex;align-items:center;gap:8px';
            const lbl = new ui.Label(label);
            lbl.element.style.cssText = 'width:110px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
            const disp = new ui.Input();
            disp.element.readOnly = true;
            disp.element.style.flex = '1';
            disp.element.style.backgroundColor = 'var(--bg-panel)';
            const pickBtn = new ui.Button(trs('Search…'), () => {
                new DocPickerDialog((row) => {
                    this[`_${key}Selected`] = row.kd_dk;
                    this[`_${key}SelectedDate`] = row.dt_dk;
                    disp.setValue(`${row.kd_dk} (${String(row.dt_dk).substring(0, 10)})`);
                }).show();
            });
            const clearBtn = new ui.Button(trs('×'), () => {
                this[`_${key}Selected`] = '';
                this[`_${key}SelectedDate`] = null;
                disp.setValue('');
            });
            clearBtn.element.title = trs('Clear');
            this._inputs[key] = {
                getValue: () => this[`_${key}Selected`] || '',
                getDate:  () => this[`_${key}SelectedDate`] || null,
                element: disp.element,
            };
            this[`_${key}Selected`] = val || '';
            this[`_${key}SelectedDate`] = valDate || null;
            if (val) disp.setValue(`${val} (${valDate ? String(valDate).substring(0, 10) : ''})`);
            row.append(lbl.element, disp.element, pickBtn.element, clearBtn.element);
            return row;
        };

        const i = this._init;
        body.appendChild(mkCombo('Operation', 'kd_opk', 'Search operation... (space = show all)', 'spropk', 'kd_opk', 'im_op', i.kd_opk));
        body.appendChild(mk(trs('Amount (out)'), 'sm_op', 'number', i.sm_op || ''));
        body.appendChild(mk(trs('Amount (in)'), 'sm_op1', 'number', i.sm_op1 || ''));
        body.appendChild(mkSelect('Account FROM', 'nm_ka', i.nm_ka));
        body.appendChild(mkSelect('Account TO', 'nm_kap', i.nm_kap));
        body.appendChild(mkCombo('Person', 'kd_kl', 'Search person...', 'sprkl', 'kd_kl', 'im_kl', i.kd_kl));
        body.appendChild(mkCombo('Company', 'kd_ps', 'Search supplier/customer...', 'sprps', 'kd_ps', 'im_ps', i.kd_ps));
        body.appendChild(mkDocPicker('Linked doc', 'kd_dkk', i.kd_dkk, i.dt_dkk));
        body.appendChild(mk(trs('Work order'), 'nm_zak', 'text', i.nm_zak));
        body.appendChild(mk(trs('Description'), 'textp', 'text', i.textp));

        dlg.setContent(body);

        const footer = dlg.getFooter();
        footer.innerHTML = '';

        const btnOk = new ui.Button(trs('OK'), async () => {
            const vals = {
                textp:  this._inputs.textp.getValue().trim(),
                sm_op:  parseFloat(this._inputs.sm_op.getValue())  || 0,
                sm_op1: parseFloat(this._inputs.sm_op1.getValue()) || 0,
                nm_ka:  parseInt(this._inputs.nm_ka.getValue())    || 0,
                nm_kap: parseInt(this._inputs.nm_kap.getValue())   || 0,
                kd_kl:  parseInt(this._inputs.kd_kl.getValue())    || 0,
                kd_ps:  parseInt(this._inputs.kd_ps.getValue())    || 0,
                kd_opk: parseInt(this._inputs.kd_opk.getValue())   || 0,
                kd_dkk: this._inputs.kd_dkk.getValue(),
                dt_dkk: this._inputs.kd_dkk.getDate(),
                nm_zak: this._inputs.nm_zak.getValue().trim(),
            };
            if (!vals.textp && !vals.sm_op && !vals.sm_op1) {
                ui.Dialog.alert(trs('Error'), trs('Enter description and/or amount'));
                return;
            }
            dlg.close();
            await this._onSave(vals);
        });
        btnOk.setType('primary');

        const btnCancel = new ui.Button(trs('Cancel'), () => dlg.close());

        footer.appendChild(btnOk.element);
        footer.appendChild(btnCancel.element);
        footer.style.cssText = 'display:flex;gap:8px;justify-content:flex-end;padding:8px 14px';

        dlg.show();
        setTimeout(() => this._inputs.kd_opk.element.focus(), 80);
    }
}

// ─────────────────────────────────────────────
// Main form: kd_op=3, pr_prd=0
// ─────────────────────────────────────────────
export class DokKasDialog {
    constructor(doc, onRefresh) {
        this._doc       = doc;
        this._onRefresh = onRefresh;
        this._dlg       = null;
        this._grid      = null;
        this._lines     = [];
        this._accounts  = [];
        this._statusEl  = null;
    }

    show() {
        const dlg = new ui.Dialog(`[105] ${trs('Cash / Bank')} — ${this._doc.document_code || ''}`);
        dlg.setWidth('900px');
        dlg.setHeight('620px');
        this._dlg = dlg;

        // ── layout ──────────────────────────────
        const wrap = document.createElement('div');
        wrap.className = 'dpri-wrap';

        // top toolbar: документные действия (не строки)
        // OPTIONS: настройки вида (валюта, отображение счётов)
        // PROCESSING: провести / отменить проведение кассовой операции
        // REPORTS: распечатать кассовый ордер / выписку
        // DOCUMENT: связанная бухгалтерская запись
        const nyi = (name) => () => ui.Dialog.alert(name, trs('Not yet implemented'));
        wrap.appendChild(makeDocToolbar([
            { label: trs('Processing'), onClick: () => processDocument(this._doc, () => { this._onRefresh?.(); dlg.close(); }), title: trs('Post cash document (OBRKASD)') },
            { label: trs('Reports'),    onClick: () => new ReportPriDialog(this._doc).show(), title: trs('Print cash order / statement') },
        ]));

        // ── header ──────────────────────────────
        const hdr = document.createElement('div');
        hdr.className = 'dpri-header';

        const col1 = document.createElement('div');
        col1.className = 'dpri-hcol';
        col1.appendChild(headerRow(trs('Document'), this._doc.document_code || ''));
        col1.appendChild(headerRow(trs('Date'),     this._doc.document_date || ''));

        const col2 = document.createElement('div');
        col2.className = 'dpri-hcol';
        const bankRow = headerRow(trs('Bank'), '—');
        this._bankNameEl = bankRow.querySelector('.dpri-hvalue');
        col2.appendChild(bankRow);
        col2.appendChild(headerRow(trs('Comment'), this._doc.text || ''));

        hdr.appendChild(col1);
        hdr.appendChild(col2);
        wrap.appendChild(hdr);

        // ── grid ────────────────────────────────
        const gridWrap = document.createElement('div');
        gridWrap.className = 'dpri-grid-wrap';

        const grid = new ui.Grid();
        this._grid = grid;
        grid.setProperty('hideToolbar', true);
        grid.setHeaders([
            { key: 'nm_opk',   label: trs('Operation'),    width: '110px', sortable: true },
            { key: 'sm_op',    label: trs('Amount (out)'), width: '90px',  sortable: true },
            { key: 'sm_op1',   label: trs('Amount (in)'),  width: '90px',  sortable: true },
            { key: 'nm_ka_name', label: trs('Account FROM'), width: '150px' },
            { key: 'nm_kap_name', label: trs('Account TO'), width: '150px' },
            { key: 'nm_kl',    label: trs('Person'),       width: '120px' },
            { key: 'nm_ps',    label: trs('Company'),      width: '120px' },
            { key: 'kd_dkk',   label: trs('Doc #'),        width: '80px'  },
            { key: 'nm_zak',   label: trs('Work Order'),   width: '90px'  },
            { key: 'textp',    label: trs('Description'),  width: '160px', sortable: true },
        ]);
        grid.setRows([]);

        grid.on('rowDoubleClick', () => this._onEdit());

        gridWrap.appendChild(grid.element);
        wrap.appendChild(gridWrap);

        // ── status bar ──────────────────────────
        this._statusEl = new ui.Label(trs(''));
        this._statusEl.element.className = 'dpri-status';
        wrap.appendChild(this._statusEl.element);

        dlg.setContent(wrap);

        // ── buttons ─────────────────────────────
        const footer = dlg.getFooter();
        footer.innerHTML = '';
        footer.style.cssText = 'display:flex;gap:8px;padding:8px 14px;background:var(--bg-panel);border-top:1px solid var(--border-color)';

        const mkBtn = (label, cb, type = 'default') => {
            const b = new ui.Button(label, cb);
            if (type !== 'default') b.setType(type);
            footer.appendChild(b.element);
            return b;
        };

        mkBtn(trs('New (Ins)'), () => this._onNew(), 'primary');
        mkBtn(trs('Delete (Del)'), () => this._onDelete());
        mkBtn(trs('Edit (F4)'), () => this._onEdit());
        mkBtn(trs('Clear'), () => this._onClear()).element.title = trs('Delete all lines in this document');
        mkBtn(trs('Close (Esc)'), () => { dlg.close(); this._onRefresh?.(); });   // список документов обновляем при закрытии, как в остальных Dok*

        // Регистрируем F-клавиши в глобальной системе
        dlg.setFKeys({
            'Insert': () => this._onNew(),
            'Delete': () => this._onDelete(),
            'F4': () => this._onEdit(),
            'Escape': () => { dlg.close(); this._onRefresh?.(); },
        });

        dlg.show();

        // load data
        this._loadData();
    }

    async _loadData() {
        try {
            const [linesRes, accRes] = await Promise.all([
                apiPost('get_kas_lines', { nm_zp: this._doc.nm_zp }),
                apiPost('get_accounts', {}),
            ]);
            if (accRes.success) this._accounts = accRes.data;

            // resolve bank name for header
            const docAcct = this._accounts.find(a => a.nm_ka == this._doc.nm_ka);
            if (this._bankNameEl && docAcct) this._bankNameEl.textContent = docAcct.im_ka;

            if (!linesRes.success) throw new Error(linesRes.error);
            this._lines = linesRes.data;
            this._grid.setRows(this._lines);
            this._updateStatus();
        } catch (e) {
            ui.Dialog.alert(trs('Error'), e.message);
        }
    }

    _currentLine() {
        const idx = this._grid.currentRow;
        return idx >= 0 ? this._lines[idx] : null;
    }

    _updateStatus() {
        const totalDebit  = this._lines.reduce((s, r) => s + (parseFloat(r.sm_op)  || 0), 0);
        const totalCredit = this._lines.reduce((s, r) => s + (parseFloat(r.sm_op1) || 0), 0);
        const net = totalCredit - totalDebit;
        this._statusEl.element.textContent =
            trs('Lines: {lines}   |   Total Out: {out}   |   Total In: {in}   |   Net: {net}')
                .replace('{lines}', this._lines.length).replace('{out}', totalDebit.toFixed(2))
                .replace('{in}', totalCredit.toFixed(2)).replace('{net}', net.toFixed(2));
    }

    _onNew() {
        const dlgLine = new KasLineDialog(
            { nm_ka: this._doc.nm_ka },
            this._accounts,
            async (vals) => {
                try {
                    const r = await apiPost('add_kas_line', {
                        nm_zpd: this._doc.nm_zp,
                        kd_dk:  this._doc.document_code,
                        dt_dk:  this._doc.document_date,
                        ...vals,
                    });
                    if (!r.success) throw new Error(r.error);
                    await this._loadData();
                } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
            }
        );
        dlgLine.show();
    }

    async _onDelete() {
        const line = this._currentLine();
        if (!line) { ui.Dialog.alert(trs('Delete'), trs('Select a line first')); return; }
        // Подтверждение, как в DokPri/DokRas: Del на денежной строке — слишком легко промахнуться
        ui.Dialog.confirm(
            trs('Delete line: {name}?').replace('{name}', line.nm_im || '#' + line.nm_zp),
            async () => {
                try {
                    const r = await apiPost('delete_opr_line', { nm_zp: line.nm_zp });
                    if (!r.success) throw new Error(r.error);
                    await this._loadData();
                } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
            }
        );
    }

    _onClear() {
        if (!this._lines.length) { ui.Dialog.alert(trs('Clear'), trs('Document has no lines')); return; }
        ui.Dialog.confirm(
            trs('Delete all {count} line(s) in this document? This cannot be undone.').replace('{count}', this._lines.length),
            async () => {
                try {
                    const r = await apiPost('clear_doc_lines', { nm_zpd: this._doc.nm_zp });
                    if (!r.success) throw new Error(r.error);
                    await this._loadData();
                } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
            }
        );
    }

    _onEdit() {
        const line = this._currentLine();
        if (!line) { ui.Dialog.alert(trs('Edit'), trs('Select a line first')); return; }
        const dlgLine = new KasLineDialog(
            line,
            this._accounts,
            async (vals) => {
                try {
                    const r = await apiPost('update_kas_line', { nm_zp: line.nm_zp, ...vals });
                    if (!r.success) throw new Error(r.error);
                    await this._loadData();
                } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
            }
        );
        dlgLine.show();
    }

}
