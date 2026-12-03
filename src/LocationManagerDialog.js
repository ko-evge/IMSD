/**
 * LocationManagerDialog — Tools → Location.
 *
 * Управление сеткой ячеек склада, не привязанное к документу/строке — в
 * отличие от LocationDialog.js (вызывается со строки прихода, ведёт
 * количество для физической упаковки товара при приёмке). Здесь количество
 * не ведём — это дело остатков склада (ms_skl), задача этого инструмента —
 * только сама карта: какие ячейки есть и что в какой лежит.
 *
 * По опыту эксплуатации сетка ячеек стабильна и меняется редко, но
 * добавлять новые/удалять старые и поправить что где лежит — нужно.
 *
 * [541] LocationManagerDialog
 */

import * as ui from './UIKit/index.js';
import { apiPost } from './docUtils.js';
import { trs } from './i18n.js';

export function showLocationManagerDialog() {
    const dialog = new ui.Dialog(trs('[541] Location'));
    ui.Dialog.autoDestroy(dialog);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    const w = Math.min(Math.floor(window.innerWidth  * 0.70), 900);
    const h = Math.min(Math.floor(window.innerHeight * 0.75), 640);
    dialog.setWidth(w + 'px');
    dialog.setHeight(h + 'px');
    dialog.setFillSpace(true);

    let cells = [];
    let selectedCell = null;
    let currentWarehouse = 0;

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── Warehouse filter ────────────────────────────────────────────────
    const filterBar = document.createElement('div');
    filterBar.style.cssText =
        'display:flex;align-items:center;gap:10px;padding:8px 12px;' +
        'background:var(--bg-info-subtle);border-bottom:1px solid var(--border-info-subtle);flex-shrink:0';

    const lbl = document.createElement('label');
    lbl.textContent = trs('Warehouse:');
    lbl.style.cssText = 'font-size:12px;color:var(--text-secondary)';

    const whSelect = new ui.Select();
    whSelect.element.style.width = '220px';

    filterBar.append(lbl, whSelect.element);
    wrap.appendChild(filterBar);

    // ── Cells grid ───────────────────────────────────────────────────────
    const grid = new ui.Grid();
    grid.setProperty('highlightRow', true);
    grid.setProperty('keyboard', true);
    grid.setHeaders([
        { key: 'kd_lc', label: trs('Cell'),    width: '120px' },
        { key: 'nm_im', label: trs('Item'),    width: '260px' },
        { key: 'kd_st', label: trs('Part #'),  width: '140px' },
    ]);
    grid.setRowStyle((row) => (!row.kd_im || row.kd_im === 0) ? { color: 'var(--text-muted)' } : {});
    grid.element.style.cssText = 'flex:1;min-height:0';
    grid.on('rowClick', () => {
        const idx = grid.currentRow;
        selectedCell = idx >= 0 ? cells[idx] : null;
    });

    const gridWrap = document.createElement('div');
    gridWrap.style.cssText = 'flex:1;min-height:0;display:flex;flex-direction:column;overflow:hidden';
    gridWrap.appendChild(grid.element);
    wrap.appendChild(gridWrap);

    dialog.setContent(wrap);

    // ── Footer ───────────────────────────────────────────────────────────
    const footer = dialog.getFooter();
    footer.innerHTML = '';
    footer.style.cssText = 'display:flex;gap:8px;padding:8px 12px;border-top:1px solid var(--border-color)';

    const newCellBtn    = new ui.Button(trs('New Cell'),    newCell);
    const assignBtn     = new ui.Button(trs('Assign Item'), assignItem);
    const clearBtn      = new ui.Button(trs('Clear'),       clearCell);
    const deleteCellBtn = new ui.Button(trs('Delete Cell'), deleteCell);
    const closeBtn      = new ui.Button(trs('Close'), () => dialog.hide());
    closeBtn.setFKey('Esc');

    footer.append(newCellBtn.element, assignBtn.element, clearBtn.element, deleteCellBtn.element, closeBtn.element);

    // ── Functions ────────────────────────────────────────────────────────

    async function loadWarehouses() {
        const r = await apiPost('search_ref', { table: 'sprsk', query: '' });
        const rows = r?.data || [];
        whSelect.setOptions(rows.map(x => ({ value: String(x.nm_sk), label: x.im_sk || `#${x.nm_sk}` })));
        if (rows.length) {
            currentWarehouse = rows[0].nm_sk;
            whSelect.setValue(String(currentWarehouse));
        }
    }

    async function loadCells() {
        try {
            const r = await apiPost('get_locations', { nm_sk: currentWarehouse });
            cells = r.success ? (r.data || []) : [];
            grid.setRows(cells);
            selectedCell = null;
        } catch (e) {
            ui.Dialog.alert(trs('Error'), e.message);
        }
    }

    whSelect.on('change', ({ value }) => {
        currentWarehouse = parseInt(value) || 0;
        loadCells();
    });

    function newCell() {
        if (!currentWarehouse) { ui.Dialog.alert(trs('Location'), trs('Select a warehouse first')); return; }

        const dlg = new ui.Dialog(trs('New Cell'));
        ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
        dlg.setWidth('320px');
        const body = document.createElement('div');
        body.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:8px';
        const inpLbl = new ui.Label(trs('Cell code (e.g. A-01-02):'));
        const inp = new ui.Input('text', '');
        body.appendChild(inpLbl.element);
        body.appendChild(inp.element);
        dlg.setContent(body);

        const footer = dlg.getFooter();
        footer.innerHTML = '';
        footer.appendChild(new ui.Button(trs('Create'), async () => {
            const kd_lc = inp.getValue().trim();
            if (!kd_lc) return;
            const r = await apiPost('create_location_cell', { kd_lc, nm_sk: currentWarehouse });
            if (r.success) { dlg.hide(); await loadCells(); }
            else ui.Dialog.alert(trs('Error'), r.error);
        }).element);
        footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
        dlg.show();
    }

    function assignItem() {
        if (!selectedCell) { ui.Dialog.alert(trs('Location'), trs('Select a cell first')); return; }
        import('./ReferenceDialogDynamic.js').then(({ ReferenceDialogDynamic }) => {
            const dlg = new ReferenceDialogDynamic('sprim', trs('Select Item'), 'sprim', async (rec) => {
                const r = await apiPost('set_location_item', {
                    nm_zp: selectedCell.nm_zp,
                    kd_im: rec.kd_im,
                    kd_st: rec.kd_st || '',
                });
                if (r.success) await loadCells();
                else ui.Dialog.alert(trs('Error'), r.error);
            });
            dlg.show().then(() => {
                // Dialog.hide() не возвращает фокус сам — без этого после выбора
                // товара (или закрытия без выбора) снова нужна мышь.
                dlg.dialog.on('close', () => assignBtn.element.focus());
            });
        });
    }

    async function clearCell() {
        if (!selectedCell) { ui.Dialog.alert(trs('Location'), trs('Select a cell first')); return; }
        if (!selectedCell.kd_im || selectedCell.kd_im === 0) { ui.Dialog.alert(trs('Location'), trs('Cell is already empty')); return; }
        ui.Dialog.confirm(trs('Clear cell {cell}?').replace('{cell}', selectedCell.kd_lc), async () => {
            const r = await apiPost('clear_location', { nm_zp: selectedCell.nm_zp });
            if (r.success) await loadCells();
            else ui.Dialog.alert(trs('Error'), r.error);
        });
    }

    async function deleteCell() {
        if (!selectedCell) { ui.Dialog.alert(trs('Location'), trs('Select a cell first')); return; }
        ui.Dialog.confirm(trs('Delete cell {cell}?').replace('{cell}', selectedCell.kd_lc), async () => {
            const r = await apiPost('delete_location_cell', { nm_zp: selectedCell.nm_zp });
            if (r.success) await loadCells();
            else ui.Dialog.alert(trs('Error'), r.error);
        });
    }

    dialog.show();
    loadWarehouses().then(loadCells);
}
