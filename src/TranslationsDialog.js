/**
 * TranslationsDialog — Tools → Translations.
 *
 * Сознательно НЕ через generic ReferenceDialogDynamic (тот всегда даёт
 * New/Edit/Delete в режиме справочника) — базовые ключи (im_tr, английский
 * текст) заводятся только поставщиком (scripts/collect_i18n_strings.php по
 * заявке на новый язык), пользователям/админам клиента доступна только
 * правка уже существующих переводов (im_tr2/im_tr3). Ни добавить, ни
 * удалить строку через этот диалог нельзя.
 *
 * [542] TranslationsDialog
 */

import * as ui from './UIKit/index.js';
import { apiPost } from './docUtils.js';
import { trs } from './i18n.js';

export function showTranslationsDialog() {
    const dialog = new ui.Dialog(trs('[542] Translations'));
    ui.Dialog.autoDestroy(dialog);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    const w = Math.min(Math.floor(window.innerWidth  * 0.75), 950);
    const h = Math.min(Math.floor(window.innerHeight * 0.80), 640);
    dialog.setWidth(w + 'px');
    dialog.setHeight(h + 'px');
    dialog.setFillSpace(true);

    let rows = [];
    let selected = null;

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    const note = document.createElement('div');
    note.style.cssText = 'padding:8px 12px;font-size:12px;color:var(--text-muted);background:var(--bg-info-subtle);border-bottom:1px solid var(--border-info-subtle)';
    note.textContent = trs(
        'Correct translations for existing base keys only. New keys are ' +
        'added by the vendor when a language is requested — this screen ' +
        'cannot add or remove keys.'
    );
    wrap.appendChild(note);

    // ── Search bar ───────────────────────────────────────────────────────
    const searchBar = document.createElement('div');
    searchBar.style.cssText = 'display:flex;gap:8px;padding:8px 12px;border-bottom:1px solid var(--border-color);align-items:center';
    const searchInp = new ui.Input();
    searchInp.element.placeholder = trs('Search base key…');
    searchInp.element.style.flex = '1';
    searchBar.appendChild(searchInp.element);
    wrap.appendChild(searchBar);

    // ── Grid ─────────────────────────────────────────────────────────────
    const grid = new ui.Grid();
    grid.setProperty('highlightRow', true);
    grid.setProperty('keyboard', true);
    // Свой search-бар выше бьёт по серверу (ищет по ВСЕМ строкам, не только
    // по загруженной странице) — встроенный тулбар Grid дублировал бы его
    // client-side поиском в рамках текущих 200 строк, только путал бы.
    grid.setProperty('hideToolbar', true);
    grid.setHeaders([
        { key: 'im_tr',  label: trs('Base Key (English)'), width: '340px' },
        { key: 'im_tr2', label: trs('Russian') },
        { key: 'im_tr3', label: trs('French') },
    ]);
    grid.element.style.cssText = 'flex:1;min-height:0';
    grid.on('rowClick', () => {
        const idx = grid.currentRow;
        selected = idx >= 0 ? rows[idx] : null;
        fillForm(selected);
    });

    const gridWrap = document.createElement('div');
    gridWrap.style.cssText = 'flex:1;min-height:0;display:flex;flex-direction:column;overflow:hidden';
    gridWrap.appendChild(grid.element);
    wrap.appendChild(gridWrap);

    // ── Edit form — переводы только, базовый ключ read-only ────────────────
    const form = document.createElement('div');
    form.style.cssText = 'display:flex;align-items:flex-end;gap:14px;padding:10px 12px;background:var(--bg-panel);border-top:1px solid var(--border-color);flex-shrink:0';

    const mkField = (labelText, widthPx) => {
        const box = document.createElement('div');
        box.style.cssText = `display:flex;flex-direction:column;gap:2px;width:${widthPx}px`;
        const lbl = document.createElement('label');
        lbl.textContent = trs(labelText);
        lbl.style.cssText = 'font-size:11px;color:var(--text-muted)';
        box.appendChild(lbl);
        return box;
    };

    const boxKey = mkField(trs('Base Key (read-only)'), 280);
    const fKey = new ui.Input();
    fKey.setReadonly(true);
    boxKey.appendChild(fKey.element);

    const boxTr2 = mkField(trs('Russian'), 220);
    const fTr2 = new ui.Input();
    boxTr2.appendChild(fTr2.element);

    const boxTr3 = mkField(trs('French'), 220);
    const fTr3 = new ui.Input();
    boxTr3.appendChild(fTr3.element);

    const saveBtn = new ui.Button(trs('Save'), saveTranslation);
    saveBtn.setType('primary');

    form.append(boxKey, boxTr2, boxTr3, saveBtn.element);
    wrap.appendChild(form);

    dialog.setContent(wrap);

    const footer = dialog.getFooter();
    footer.innerHTML = '';
    const closeBtn = new ui.Button(trs('Close'), () => dialog.hide());
    closeBtn.setFKey('Esc');
    footer.appendChild(closeBtn.element);

    // ── Functions ────────────────────────────────────────────────────────

    function fillForm(row) {
        if (!row) { fKey.setValue(''); fTr2.setValue(''); fTr3.setValue(''); return; }
        fKey.setValue(row.im_tr ?? '');
        fTr2.setValue(row.im_tr2 ?? '');
        fTr3.setValue(row.im_tr3 ?? '');
    }

    async function loadRows(search = '') {
        try {
            const r = await apiPost('get_reference_data_dynamic', {
                ref_code: 'sprtr', table: 'sprtr', search, limit: 200, offset: 0,
            });
            rows = r?.data?.data || r?.data || [];
            grid.setRows(rows);
            selected = null;
            fillForm(null);
        } catch (e) {
            ui.Dialog.alert(trs('Error'), e.message);
        }
    }

    let searchTimer = null;
    searchInp.element.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => loadRows(searchInp.getValue().trim()), 250);
    });

    async function saveTranslation() {
        if (!selected) { ui.Dialog.alert(trs('Translations'), trs('Select a row first')); return; }
        try {
            // im_tr отправляем неизменным (хоть он и read-only в форме) —
            // generic update_reference_record_dynamic требует в payload все
            // required-поля справочника, иначе отказывает с "Required field
            // is empty", даже если реально меняются только переводы.
            const r = await apiPost('update_reference_record_dynamic', {
                ref_code: 'sprtr',
                table: 'sprtr',
                key_field: 'nm_zp',
                key_value: selected.nm_zp,
                data: { im_tr: fKey.getValue(), im_tr2: fTr2.getValue(), im_tr3: fTr3.getValue() },
            });
            if (r.success) {
                await loadRows(searchInp.getValue().trim());
            } else {
                ui.Dialog.alert(trs('Error'), r.error);
            }
        } catch (e) {
            ui.Dialog.alert(trs('Error'), e.message);
        }
    }

    dialog.show();
    loadRows();
}
