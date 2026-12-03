/**
 * RollbackDialog.js — аналог FmOtkDok.pas.
 *
 * Форма отката (возврата в необработанные) документов и строк.
 *
 * UI:
 *  - Фильтр по дате (от/до)
 *  - Левый грид: документы (включая обработанные st_dk='0')
 *  - Правый грид: строки выбранного документа
 *  - Обработанные строки подсвечены серым
 *
 * Кнопки:
 *  - Rollback Document — откатить все строки документа
 *  - Rollback Line     — откатить одну выбранную строку
 *  - Close
 *
 * Ограничения (OTKAT* из Delphi):
 *  - Период не должен быть закрыт (sprarm.dt_zk)
 *  - Для kd_op=1: количество в ms_skl должно быть ≥ kol_op
 *  - Для kd_op=2/5: аналогично по принимающему складу
 *  - st_dk='1' — строка уже открыта, откат не нужен
 */

import * as ui from './UIKit/index.js';
import { apiCall } from './api.js';
import { appState } from './state.js';
import { addHelpButton } from './helpSystem.js';
import { trs } from './i18n.js';
import { localToday } from './docUtils.js';

export function showRollbackDialog() {
    const dialog = new ui.Dialog(trs('[140] Rollback Document'));
    ui.Dialog.autoDestroy(dialog);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    const w = Math.min(Math.floor(window.innerWidth  * 0.90), 1200);
    const h = Math.min(Math.floor(window.innerHeight * 0.85), 700);
    dialog.setWidth(w + 'px');
    dialog.setHeight(h + 'px');

    // ── State ─────────────────────────────────────────────────────────────────
    let docs  = [];
    let lines = [];
    let selectedDoc  = null;
    let selectedLine = null;

    // ── Layout ───────────────────────────────────────────────────────────────
    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── Filter bar ────────────────────────────────────────────────────────────
    const today   = localToday();
    const firstDM = today.slice(0,8) + '01';

    const filterBar = document.createElement('div');
    filterBar.style.cssText =
        'display:flex;align-items:center;gap:10px;padding:8px 12px;' +
        'background:var(--bg-info-subtle);border-bottom:1px solid var(--border-info-subtle);flex-shrink:0';

    const mkLabel = t => { const l = new ui.Label(t); l.element.style.cssText = 'font-size:12px;color:var(--text-secondary)'; return l.element; };

    const dt1 = new ui.DatePicker(); dt1.setValue(firstDM);
    const dt2 = new ui.DatePicker(); dt2.setValue(today);

    const filterBtn = new ui.Button(trs('Filter'), loadDocs);
    filterBtn.setFKey('F5');

    filterBar.append(mkLabel('From:'), dt1.element, mkLabel('To:'), dt2.element, filterBtn.element);
    wrap.appendChild(filterBar);

    // ── Grids area ────────────────────────────────────────────────────────────
    const gridsArea = document.createElement('div');
    gridsArea.style.cssText = 'display:flex;flex:1;min-height:0;gap:0';

    // Left: documents grid
    const leftPane = document.createElement('div');
    leftPane.style.cssText = 'flex:1;display:flex;flex-direction:column;border-right:2px solid var(--border-info-subtle)';

    const leftTitle = document.createElement('div');
    leftTitle.textContent = trs('Documents');
    leftTitle.style.cssText =
        'padding:5px 10px;font-size:12px;font-weight:600;color:var(--primary-color);' +
        'background:var(--bg-info-subtle);border-bottom:1px solid var(--border-info-subtle);flex-shrink:0';

    const docsGrid = new ui.Grid();
    docsGrid.setProperty('highlightRow', true);
    docsGrid.setProperty('keyboard', true);
    docsGrid.setHeaders([
        { key: 'kd_dk',     label: trs('Number'),    width: '70px'  },
        { key: 'dt_dk',     label: trs('Date'),      width: '95px'  },
        { key: 'op_name',   label: trs('Operation'), width: '110px' },
        { key: 'partner',   label: trs('Partner'),   width: '130px' },
        { key: 'warehouse', label: trs('Warehouse'), width: '100px' },
        { key: 'st_dk',     label: trs('Status'),    width: '60px',
          formatter: v => v === '0'
            ? '<span style="color:var(--text-muted);font-size:11px">processed</span>'
            : '<span style="color:var(--success-color);font-size:11px">open</span>' },
    ]);

    docsGrid.on('rowClick', () => {
        const idx = docsGrid.currentRow;
        selectedDoc  = idx >= 0 ? docs[idx] : null;
        selectedLine = null;
        if (selectedDoc) loadLines(selectedDoc.nm_zp);
    });

    leftPane.appendChild(leftTitle);
    leftPane.appendChild(docsGrid.element);
    docsGrid.element.style.cssText = 'flex:1;min-height:0';

    // Right: lines grid
    const rightPane = document.createElement('div');
    rightPane.style.cssText = 'flex:1;display:flex;flex-direction:column';

    const rightTitle = document.createElement('div');
    rightTitle.textContent = trs('Lines');
    rightTitle.style.cssText =
        'padding:5px 10px;font-size:12px;font-weight:600;color:var(--primary-color);' +
        'background:var(--bg-info-subtle);border-bottom:1px solid var(--border-info-subtle);flex-shrink:0';

    const linesGrid = new ui.Grid();
    linesGrid.setProperty('highlightRow', true);
    linesGrid.setProperty('keyboard', true);
    linesGrid.setHeaders([
        { key: 'item_name', label: trs('Item'),     width: '180px' },
        { key: 'kol_op',    label: trs('Qty'),      width: '65px'  },
        { key: 'sm_op',     label: trs('Buy price'),width: '80px'  },
        { key: 'sm_op1',    label: trs('Sale price'),width: '80px' },
        { key: 'st_dk',     label: trs('Status'),   width: '65px',
          formatter: v => v === '0'
            ? '<span style="color:var(--text-muted);font-size:11px">processed</span>'
            : '<span style="color:var(--success-color);font-size:11px">open</span>' },
    ]);

    linesGrid.on('rowClick', () => {
        const idx = linesGrid.currentRow;
        selectedLine = idx >= 0 ? lines[idx] : null;
    });

    rightPane.appendChild(rightTitle);
    rightPane.appendChild(linesGrid.element);
    linesGrid.element.style.cssText = 'flex:1;min-height:0';

    gridsArea.appendChild(leftPane);
    gridsArea.appendChild(rightPane);
    wrap.appendChild(gridsArea);

    dialog.setContent(wrap);
    dialog.setFillSpace(true);

    // ── Footer ────────────────────────────────────────────────────────────────
    const footer = dialog.getFooter();
    footer.innerHTML = '';
    footer.style.cssText = 'display:flex;gap:8px;padding:8px 12px;border-top:1px solid var(--border-color);justify-content:space-between';

    const left = document.createElement('div');
    left.style.cssText = 'display:flex;gap:8px';

    const rollDocBtn  = new ui.Button(trs('Rollback Document'), rollbackDocument);
    const rollLineBtn = new ui.Button(trs('Rollback Line'),     rollbackLine);
    const massBtn     = new ui.Button(trs('Mass Rollback'),     massRollback);
    massBtn.setType('danger');
    const closeBtn    = new ui.Button(trs('Close'), () => dialog.hide());
    closeBtn.setFKey('Esc');

    left.append(rollDocBtn.element, rollLineBtn.element, massBtn.element);
    footer.appendChild(left);
    footer.appendChild(closeBtn.element);

    // ── Functions ─────────────────────────────────────────────────────────────

    async function loadDocs() {
        try {
            const r = await apiCall('get_rollback_docs', { dt1: dt1.getValue(), dt2: dt2.getValue() });
            if (r.success) {
                docs = r.data;
                docsGrid.setRows(docs);
                lines = [];
                linesGrid.setRows([]);
                selectedDoc  = null;
                selectedLine = null;
            } else {
                ui.Dialog.alert(trs('Error'), r.error);
            }
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    }

    async function loadLines(nm_zpd) {
        try {
            const r = await apiCall('get_rollback_lines', { nm_zpd });
            if (r.success) {
                lines = r.data;
                linesGrid.setRows(lines);
                selectedLine = null;
            }
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    }

    async function rollbackDocument() {
        if (!selectedDoc) { ui.Dialog.alert(trs('Rollback'), trs('Select a document first')); return; }
        if (selectedDoc.st_dk === '1') {
            ui.Dialog.alert(trs('Rollback'), trs('Document is already open (not processed)'));
            return;
        }
        ui.Dialog.confirm(
            trs('Rollback document №{num}  {date}?\n\nAll processed lines will be reversed.')
                .replace('{num}', selectedDoc.kd_dk).replace('{date}', selectedDoc.dt_dk),
            async () => {
                try {
                    const r = await apiCall('rollback_doc', {
                        nm_zpd:  selectedDoc.nm_zp,
                        user_id: appState.user?.user_id ?? 1,
                    });
                    if (r.success) {
                        await loadDocs();
                        ui.Dialog.alert(trs('Rollback'), trs('Document rolled back successfully'));
                    } else {
                        ui.Dialog.alert(trs('Rollback error'), r.error);
                    }
                } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
            }
        );
    }

    async function massRollback() {
        const from = dt1.getValue();
        const to   = dt2.getValue();
        if (!from || !to) { ui.Dialog.alert(trs('Mass Rollback'), trs('Set date range first')); return; }

        const processed = docs.filter(d => d.st_dk === '0');
        if (!processed.length) { ui.Dialog.alert(trs('Mass Rollback'), trs('No processed documents in this period')); return; }

        ui.Dialog.confirm(
            trs('FULL RESTORE: Rollback ALL {count} processed documents\nfrom {from} to {to}?\n\nDocuments will be rolled back in reverse chronological order.\nPeriod checks will be skipped.')
                .replace('{count}', processed.length).replace('{from}', from).replace('{to}', to),
            async () => {
                try {
                    const r = await apiCall('mass_rollback', { dt_from: from, dt_to: to });
                    if (r.success) {
                        await loadDocs();
                        let msg = r.message;
                        if (r.errors?.length) msg += `\n\nErrors:\n${r.errors.join('\n')}`;
                        ui.Dialog.alert(trs('Mass Rollback'), msg);
                    } else {
                        ui.Dialog.alert(trs('Mass Rollback error'), r.error);
                    }
                } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
            }
        );
    }

    async function rollbackLine() {
        if (!selectedLine) { ui.Dialog.alert(trs('Rollback'), trs('Select a line first')); return; }
        if (selectedLine.st_dk === '1') {
            ui.Dialog.alert(trs('Rollback'), trs('Line is already open (not processed)'));
            return;
        }
        ui.Dialog.confirm(
            trs('Rollback line: {name}  qty={qty}?')
                .replace('{name}', selectedLine.item_name).replace('{qty}', selectedLine.kol_op),
            async () => {
                try {
                    const r = await apiCall('rollback_line', {
                        nm_zp:   selectedLine.nm_zp,
                        user_id: appState.user?.user_id ?? 1,
                    });
                    if (r.success) {
                        await loadLines(selectedDoc.nm_zp);
                        // Обновить статус документа в левом гриде
                        await loadDocs();
                    } else {
                        ui.Dialog.alert(trs('Rollback error'), r.error);
                    }
                } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
            }
        );
    }

    // Регистрируем F-клавиши в глобальной системе
    dialog.setFKeys({
        'F5': () => loadDocs(),
        'Escape': () => dialog.hide(),
    });

    dialog.show();
    addHelpButton(dialog, 'RollbackDialog');
    loadDocs();
}
