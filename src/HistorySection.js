/**
 * HistorySection — History [F7]. Раньше это была пустая заглушка (см.
 * shell.js::showSection — просто печатал "Section: history"); в старом
 * Delphi-комплексе такого пункта меню не было вовсе (проверено — ни разу
 * не встречается "History"/"История" ни в одном .pas файле), так что это
 * не перенос, а новая фича под два реальных сценария поддержки клиентов:
 *
 *   1. "Мы вам всё оплатили? Сколько ещё должны?" — вкладка By Company:
 *      выбрал контрагента → сразу виден текущий баланс (sprps.sm_os, то же
 *      живое поле что и в Debt Report) + список документов с суммами.
 *   2. "Кто нам поставлял этот компонент?" — вкладка By Item: выбрал товар
 *      → список операций (кто/когда/почём), переиспользует тот же backend
 *      (get_item_operations), что и HistoryDialog.js (история товара из
 *      строки документа) — здесь тот же поиск, но как отдельный вход, не
 *      привязанный к конкретному открытому документу.
 *
 * Оба поиска — Combo с сильным полем ввода сверху, без формы параметров/
 * периода: цель — секунды, а не отчёт на подпись.
 *
 * [560] HistorySection
 */

import * as ui from './UIKit/index.js';
import { apiPost, fmtNum, esc } from './docUtils.js';
import { trs } from './i18n.js';

export class HistorySection {
    constructor() {
        this._build();
    }

    _build() {
        const dlg = new ui.Dialog(trs('[560] History'));
        dlg.setWidth('900px');
        dlg.setHeight('600px');
        this._dlg = dlg;

        const tabs = new ui.Tabs();
        tabs.element.style.cssText = 'flex:1;display:flex;flex-direction:column;min-height:0';

        tabs.addTab('company', trs('By Company'), this._buildCompanyTab(), true);
        tabs.addTab('item',    trs('By Item'),    this._buildItemTab());

        const wrap = document.createElement('div');
        wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';
        wrap.appendChild(tabs.element);

        dlg.setContent(wrap);
        dlg.setFillSpace(true);

        const footer = dlg.getFooter();
        footer.innerHTML = '';
        footer.style.cssText = 'display:flex;justify-content:flex-end;padding:8px 14px';
        footer.appendChild(new ui.Button(trs('Close'), () => dlg.close()).element);
    }

    show() {
        this._dlg.show();
        return this;
    }

    // ── By Company ──────────────────────────────────────
    _buildCompanyTab() {
        const wrap = document.createElement('div');
        wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

        const bar = document.createElement('div');
        bar.style.cssText = 'padding:10px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0';
        const combo = new ui.Combo(trs('Search company... (space = show all)'));
        combo.setMinChars(1);
        combo.element.style.width = '100%';
        bar.appendChild(combo.element);
        wrap.appendChild(bar);

        apiPost('get_reference_data', { table: 'sprps', limit: 3000 }).then(r => {
            const rows = r?.data?.data || r?.data || [];
            combo.setOptions(rows.map(x => ({ value: x.kd_ps, label: x.im_ps || `#${x.kd_ps}` })));
        }).catch(() => {});

        const balanceBar = document.createElement('div');
        balanceBar.style.cssText = 'padding:12px;border-bottom:1px solid var(--border-color);flex-shrink:0;font-size:14px;';
        balanceBar.textContent = trs('Select a company to see balance and document history');
        wrap.appendChild(balanceBar);

        const grid = new ui.Grid();
        grid.setProperty('hideToolbar', true);
        grid.setProperty('multiSelect', false);
        grid.setProperty('highlightRow', true);
        grid.setHeaders([
            { key: 'dt_dk',   label: trs('Date'),      width: '90px', sortable: true },
            { key: 'kd_dk',   label: trs('Doc #'),     width: '90px' },
            { key: 'op_name', label: trs('Operation'), width: '160px' },
            { key: 'amount',  label: trs('Amount'),    width: '110px', align: 'right', formatter: v => fmtNum(v, 2) },
        ]);
        const gw = document.createElement('div');
        gw.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
        gw.appendChild(grid.element);
        wrap.appendChild(gw);

        combo.on('change', async ({ value }) => {
            if (!value) return;
            balanceBar.textContent = trs('Loading…');
            const r = await apiPost('get_company_history', { kd_ps: value });
            if (!r.success) { balanceBar.textContent = trs('Error'); return; }
            const sm = parseFloat(r.company.sm_os) || 0;
            const label = sm > 0
                ? trs('They owe us: {sum}').replace('{sum}', fmtNum(sm, 2))
                : (sm < 0
                    ? trs('We owe them: {sum}').replace('{sum}', fmtNum(Math.abs(sm), 2))
                    : trs('Balance: 0.00 (even)'));
            balanceBar.innerHTML = `<b>${esc(r.company.im_ps)}</b> &nbsp; <span style="color:${sm > 0 ? 'var(--error-color)' : (sm < 0 ? 'var(--primary-color)' : 'var(--text-secondary)')};font-weight:bold">${esc(label)}</span>`;
            grid.setRows(r.documents || []);
        });

        return wrap;
    }

    // ── By Item ──────────────────────────────────────────
    _buildItemTab() {
        const wrap = document.createElement('div');
        wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

        const bar = document.createElement('div');
        bar.style.cssText = 'padding:10px 12px;border-bottom:1px solid var(--border-color);flex-shrink:0';
        const combo = new ui.Combo(trs('Search item... (space = show all)'));
        combo.setMinChars(1);
        combo.element.style.width = '100%';
        bar.appendChild(combo.element);
        wrap.appendChild(bar);

        apiPost('get_reference_data', { table: 'sprim', limit: 5000 }).then(r => {
            const rows = r?.data?.data || r?.data || [];
            combo.setOptions(rows.map(x => ({ value: x.kd_im, label: x.im_tb || `#${x.kd_im}` })));
        }).catch(() => {});

        const infoBar = document.createElement('div');
        infoBar.style.cssText = 'padding:12px;border-bottom:1px solid var(--border-color);flex-shrink:0;font-size:14px;';
        infoBar.textContent = trs('Select an item to see who supplied/bought it');
        wrap.appendChild(infoBar);

        const grid = new ui.Grid();
        grid.setProperty('hideToolbar', true);
        grid.setProperty('multiSelect', false);
        grid.setProperty('highlightRow', true);
        grid.setHeaders([
            { key: 'dt_dk',   label: trs('Date'),      width: '90px', sortable: true },
            { key: 'kd_dk',   label: trs('Doc #'),     width: '80px' },
            { key: 'op_name', label: trs('Operation'), width: '120px' },
            { key: 'pr_op',   label: trs('+/−'),       width: '40px', align: 'center' },
            { key: 'kol_op',  label: trs('Qty'),       width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
            { key: 'sm_op1',  label: trs('Price'),     width: '80px', align: 'right', formatter: v => fmtNum(v, 2) },
            { key: 'ps_name', label: trs('Company'),   width: '180px' },
            { key: 'sk_name', label: trs('Warehouse'), width: '120px' },
        ]);
        const gw = document.createElement('div');
        gw.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
        gw.appendChild(grid.element);
        wrap.appendChild(gw);

        combo.on('change', async ({ value, label }) => {
            if (!value) return;
            infoBar.textContent = trs('Loading…');
            const r = await apiPost('get_item_operations', { kd_im: value });
            const rows = r.success ? (r.data || []) : [];
            infoBar.innerHTML = `<b>${esc(label)}</b> &nbsp; ${rows.length} ${esc(trs('operations'))}`;
            grid.setRows(rows);
        });

        return wrap;
    }
}
