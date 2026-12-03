/**
 * SpecialOpsDialog — Tools → Special Operations.
 *
 * Точечная правка номера/даты документа в обход обычного цикла
 * документ→проведение→откат. По опыту эксплуатации основная масса ошибок
 * пользователя — не та дата при создании документа; штатный способ
 * исправить (откатить и создать заново) для опечатки неэффективен, а само
 * это поле не участвует в расчёте остатков/сумм напрямую. Проверки
 * хронологии/закрытого периода — на сервере
 * (database/special_ops.php:fix_document_header), здесь только UI.
 *
 * Тип операции (kd_op) показывается только для справки и НЕ редактируется —
 * см. обоснование в database/special_ops.php (диспетчеризация отката и
 * трактовка sm_op/sm_op1 завязаны на него).
 *
 * Список документов переиспользует get_rollback_docs (тот же action, что и
 * RollbackDialog) — единственный существующий поиск, показывающий документы
 * независимо от статуса обработки (st_dk).
 */

import * as ui from './UIKit/index.js';
import { apiCall } from './api.js';
import { addHelpButton } from './helpSystem.js';
import { trs } from './i18n.js';
import { localToday } from './docUtils.js';

export function showSpecialOpsDialog() {
    const dialog = new ui.Dialog(trs('[141] Special Operations'));
    ui.Dialog.autoDestroy(dialog);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    const w = Math.min(Math.floor(window.innerWidth  * 0.80), 1000);
    const h = Math.min(Math.floor(window.innerHeight * 0.80), 640);
    dialog.setWidth(w + 'px');
    dialog.setHeight(h + 'px');
    dialog.setFillSpace(true);

    let docs = [];
    let selectedDoc = null;

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    const note = document.createElement('div');
    note.style.cssText = 'padding:8px 12px;font-size:12px;color:var(--text-muted);background:var(--bg-warning-subtle);border-bottom:1px solid var(--border-warning-subtle)';
    note.textContent = trs(
        'Direct edit of document number/date, bypassing the normal ' +
        'process→rollback cycle. Intended for fixing header mistakes only — ' +
        'does not touch stock or amounts. Operation type cannot be changed here.'
    );
    wrap.appendChild(note);

    // ── Filter bar ───────────────────────────────────────────────────────
    const today   = localToday();
    const firstDM = today.slice(0, 8) + '01';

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

    // ── Documents grid ───────────────────────────────────────────────────
    const docsGrid = new ui.Grid();
    docsGrid.setProperty('highlightRow', true);
    docsGrid.setProperty('keyboard', true);
    docsGrid.setHeaders([
        { key: 'kd_dk',   label: trs('Number'),    width: '90px' },
        { key: 'dt_dk',   label: trs('Date'),      width: '95px' },
        { key: 'op_name', label: trs('Operation'), width: '130px' },
        { key: 'partner', label: trs('Partner'),   width: '160px' },
        { key: 'st_dk',   label: trs('Status'),    width: '80px',
          formatter: v => v === '0'
            ? '<span style="color:var(--text-muted);font-size:11px">processed</span>'
            : '<span style="color:var(--success-color);font-size:11px">open</span>' },
    ]);
    docsGrid.element.style.cssText = 'flex:1;min-height:0';
    docsGrid.on('rowClick', () => {
        const idx = docsGrid.currentRow;
        selectedDoc = idx >= 0 ? docs[idx] : null;
        fillForm(selectedDoc);
    });

    const gridWrap = document.createElement('div');
    gridWrap.style.cssText = 'flex:1;min-height:0;display:flex;flex-direction:column;overflow:hidden';
    gridWrap.appendChild(docsGrid.element);
    wrap.appendChild(gridWrap);

    // ── Edit form ────────────────────────────────────────────────────────
    const form = document.createElement('div');
    form.style.cssText =
        'display:flex;align-items:flex-end;gap:14px;padding:10px 12px;' +
        'background:var(--bg-panel);border-top:1px solid var(--border-color);flex-shrink:0';

    const mkField = (labelText, widthPx) => {
        const box = document.createElement('div');
        box.style.cssText = `display:flex;flex-direction:column;gap:2px;width:${widthPx}px`;
        const lbl = document.createElement('label');
        lbl.textContent = trs(labelText);
        lbl.style.cssText = 'font-size:11px;color:var(--text-muted)';
        box.appendChild(lbl);
        return box;
    };

    const boxNum = mkField(trs('Document #'), 110);
    const fNum = new ui.Input();
    boxNum.appendChild(fNum.element);

    const boxDate = mkField(trs('Date'), 130);
    const fDate = new ui.DatePicker();
    boxDate.appendChild(fDate.element);

    const boxOp = mkField(trs('Operation (read-only)'), 220);
    const fOp = new ui.Input();
    fOp.setReadonly(true);
    boxOp.appendChild(fOp.element);

    const saveBtn = new ui.Button(trs('Apply'), applyFix);
    saveBtn.setType('primary');

    form.append(boxNum, boxDate, boxOp, saveBtn.element);
    wrap.appendChild(form);

    dialog.setContent(wrap);

    const footer = dialog.getFooter();
    footer.innerHTML = '';
    const closeBtn = new ui.Button(trs('Close'), () => dialog.hide());
    closeBtn.setFKey('Esc');
    footer.appendChild(closeBtn.element);

    // ── Functions ────────────────────────────────────────────────────────

    function fillForm(doc) {
        if (!doc) {
            fNum.setValue(''); fDate.setValue(''); fOp.setValue('');
            return;
        }
        fNum.setValue(String(doc.kd_dk ?? ''));
        fDate.setValue(doc.dt_dk ?? '');
        fOp.setValue(`${doc.kd_op ?? ''} — ${doc.op_name ?? ''}`);
    }

    async function loadDocs() {
        try {
            const r = await apiCall('get_rollback_docs', { dt1: dt1.getValue(), dt2: dt2.getValue() });
            if (r.success) {
                docs = r.data;
                docsGrid.setRows(docs);
                selectedDoc = null;
                fillForm(null);
            } else {
                ui.Dialog.alert(trs('Error'), r.error);
            }
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    }

    async function applyFix() {
        if (!selectedDoc) { ui.Dialog.alert(trs('Special Operations'), trs('Select a document first')); return; }

        const newKdDk = fNum.getValue().trim();
        const newDtDk = fDate.getValue();

        if (!newKdDk || !newDtDk) {
            ui.Dialog.alert(trs('Special Operations'), trs('Number and date are required'));
            return;
        }

        ui.Dialog.confirm(
            trs('Apply changes to document №{num} {date}?').replace('{num}', selectedDoc.kd_dk).replace('{date}', selectedDoc.dt_dk),
            async () => {
                try {
                    const r = await apiCall('fix_document_header', {
                        nm_zp: selectedDoc.nm_zp,
                        kd_dk: newKdDk,
                        dt_dk: newDtDk,
                    });
                    if (r.success) {
                        await loadDocs();
                        ui.Dialog.alert(trs('Special Operations'), trs('Document updated'));
                    } else {
                        ui.Dialog.alert(trs('Error'), r.error);
                    }
                } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
            }
        );
    }

    dialog.setFKeys({
        'F5': () => loadDocs(),
        'Escape': () => dialog.hide(),
    });

    dialog.show();
    addHelpButton(dialog, 'SpecialOpsDialog');
    loadDocs();
}
