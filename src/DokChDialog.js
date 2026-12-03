/**
 * DokChDialog — форма заказа поставщику (kd_op = '4', Purchase Order).
 *
 * Заказ — это "надстройка над документами": сам по себе он не двигает
 * товар и деньги, но объединяет связанные документы под одним номером
 * заказа (nm_zak) и позволяет отслеживать исполнение.
 *
 * Например: заказали 100 штук (kd_op=4), потом пришли 50 (kd_op=1 Receiving)
 * и ещё 50 (kd_op=1) — все три документа видны на вкладке Linked Documents
 * если у них одинаковый nm_zak.
 *
 * Вкладка Items (ms_opr):
 *   Позиции заказа: товар (kd_im), каталожный № (kd_st), кол-во (kol_op),
 *   цена (sm_op), сумма (kol_op × sm_op), ед. (ed_iz), примечание.
 *   kol_op1 — пакетное кол-во (сколько штук в упаковке), не кол-во полученного.
 *
 * Вкладка Linked Documents:
 *   Все ms_dok где nm_zak совпадает с этим заказом и kd_op ≠ 4.
 *   Так видно: сколько приходов сделано, были ли расходы по этому заказу.
 *
 * Шапка документа: номер, дата, компания (kd_ps → sprps), work order (nm_zak),
 *   комментарий, shipping (sm3), handling (sm4) из ms_dok.
 *
 * ItemPickDialog — поиск товара из справочника sprim.
 * OrderLineDialog — ввод/редактирование позиции заказа.
 *
 * Кнопки / клавиши: New (Ins), Delete (Del), Edit (F4), Save (F2), Close (Esc).
 * Кнопки скрываются на вкладке Linked Documents (там только просмотр).
 */

import * as ui from './UIKit/index.js';
import { apiPost, hrow as headerRow, makeDocToolbar } from './docUtils.js';
import { openReport } from './api.js';
import { ReportPriDialog } from './ReportPriDialog.js';
import { trs } from './i18n.js';
import { appState } from './state.js';


// ─────────────────────────────────────────────
// Item search dialog (from sprim)
// ─────────────────────────────────────────────
class ItemPickDialog {
    constructor(onPick) {
        this._onPick = onPick;
        this._rows   = [];
    }

    show() {
        const dlg = new ui.Dialog(trs('[503] Select Item'));
        ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
        dlg.setWidth('680px');
        dlg.setHeight('480px');

        const body = document.createElement('div');
        body.style.cssText = 'display:flex;flex-direction:column;height:100%;padding:10px;gap:8px';

        const searchRow = document.createElement('div');
        searchRow.style.cssText = 'display:flex;gap:8px;align-items:center';
        const inp = new ui.Input();
        inp.element.placeholder = trs('Search by name or part#...');
        searchRow.appendChild(inp.element);

        const grid = new ui.Grid();
        grid.setHeaders([
            { key: 'kd_im', label: trs('ID'),     width: '50px' },
            { key: 'im_tb', label: trs('Name'),   width: '350px', sortable: true },
            { key: 'kd_st', label: trs('Part #'), width: '160px', sortable: true },
            { key: 'ed_iz', label: trs('Unit'),   width: '50px' },
        ]);
        grid.setRows([]);

        const gridWrap = document.createElement('div');
        gridWrap.style.cssText = 'flex:1;overflow:hidden;display:flex;flex-direction:column';
        gridWrap.appendChild(grid.element);

        body.appendChild(searchRow);
        body.appendChild(gridWrap);
        dlg.setContent(body);

        let timer = null;
        const doSearch = async () => {
            const q = inp.getValue().trim();
            if (q.length < 2) { grid.setRows([]); return; }
            try {
                const r = await apiPost('search_ref', { table: 'sprim', query: q });
                this._rows = r.data || [];
                grid.setRows(this._rows.map(x => ({
                    kd_im: x.kd_im, im_tb: x.im_tb || x.im_tb2 || '',
                    kd_st: x.kd_st || '', ed_iz: x.ed_iz || '',
                })));
            } catch {}
        };
        inp.element.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(doSearch, 300); });

        const pick = () => {
            const idx = grid.currentRow;
            if (idx < 0) return;
            const item = this._rows[idx];
            if (item) { dlg.close(); this._onPick(item); }
        };

        grid.on('rowDoubleClick', pick);

        const footer = dlg.getFooter();
        footer.innerHTML = '';
        footer.style.cssText = 'display:flex;gap:8px;justify-content:flex-end;padding:8px 14px';
        const btnOk = new ui.Button(trs('Select'), pick);
        btnOk.setType('primary');
        const btnCancel = new ui.Button(trs('Cancel'), () => dlg.close());
        footer.appendChild(btnOk.element);
        footer.appendChild(btnCancel.element);

        dlg.show();
        setTimeout(() => inp.element.focus(), 80);
    }
}

// ─────────────────────────────────────────────
// Order line editor dialog
// ─────────────────────────────────────────────
class OrderLineDialog {
    constructor(initial, onSave) {
        this._init   = initial || {};
        this._onSave = onSave;
        this._inputs = {};
    }

    show() {
        const dlg = new ui.Dialog(this._init.nm_zp ? `[504] ${trs('Edit Item')}` : `[504] ${trs('New Item')}`);
        dlg.setWidth('480px');

        const body = document.createElement('div');
        body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:14px';

        const mk = (label, key, type = 'text', val = '', readonly = false) => {
            const row = document.createElement('div');
            row.style.cssText = 'display:flex;align-items:center;gap:8px';
            const lbl = new ui.Label(label);
            lbl.element.style.cssText = 'width:100px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
            const inp = new ui.Input();
            const inpEl = inp.element;
            if (type === 'number') { inpEl.type = 'number'; inpEl.step = 'any'; }
            if (readonly) { inpEl.readOnly = true; inpEl.style.cssText = 'background:var(--bg-panel);color:var(--text-muted)'; }
            inp.setValue(String(val ?? ''));
            row.appendChild(lbl.element); row.appendChild(inp.element);
            this._inputs[key] = inp;
            return row;
        };

        // Item name row with pick button
        const nameRow = document.createElement('div');
        nameRow.style.cssText = 'display:flex;align-items:center;gap:8px';
        const nameLbl = new ui.Label(trs('Item'));
        nameLbl.element.style.cssText = 'width:100px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
        const nameInp = new ui.Input();
        nameInp.element.readOnly = true;
        nameInp.element.style.cssText = 'background:var(--bg-field-choice,#eaf7ee);color:var(--text-primary)';
        nameInp.setValue(this._init.nm_im || '');
        this._inputs._nm_im = nameInp;
        this._inputs._kd_im = { value: String(this._init.kd_im || '0') };

        const pickBtn = new ui.Button(trs('...'));
        pickBtn.on('click', () => {
            new ItemPickDialog((item) => {
                nameInp.setValue(item.im_tb || item.im_tb2 || '');
                this._inputs._kd_im.value = String(item.kd_im);
                this._inputs.kd_st.setValue(item.kd_st || '');
                this._inputs.ed_iz.setValue(item.ed_iz || '');
            }).show();
        });
        nameRow.appendChild(nameLbl.element);
        nameRow.appendChild(nameInp.element);
        nameRow.appendChild(pickBtn.element);

        const i = this._init;
        body.appendChild(nameRow);
        body.appendChild(mk(trs('Part #'),    'kd_st',   'text',   i.kd_st));
        body.appendChild(mk(trs('Qty'),       'kol_op',  'number', i.kol_op || ''));
        body.appendChild(mk(trs('Price'),     'sm_op',   'number', i.sm_op  || ''));
        body.appendChild(mk(trs('Unit'),      'ed_iz',   'text',   i.ed_iz));
        body.appendChild(mk(trs('Comment'),   'textp',   'text',   i.textp));

        dlg.setContent(body);

        const footer = dlg.getFooter();
        footer.innerHTML = '';
        footer.style.cssText = 'display:flex;gap:8px;justify-content:flex-end;padding:8px 14px';

        const btnOk = new ui.Button(trs('OK'), async () => {
            const kol = parseFloat(this._inputs.kol_op.getValue()) || 0;
            const smo = parseFloat(this._inputs.sm_op.getValue())  || 0;
            if (!kol) { ui.Dialog.alert(trs('Error'), trs('Enter quantity')); return; }
            dlg.close();
            await this._onSave({
                kd_im:  parseInt(this._inputs._kd_im.value) || 0,
                kd_st:  this._inputs.kd_st.getValue().trim(),
                kol_op: kol,
                sm_op:  smo,
                ed_iz:  this._inputs.ed_iz.getValue().trim(),
                textp:  this._inputs.textp.getValue().trim(),
            });
        });
        btnOk.setType('primary');
        const btnCancel = new ui.Button(trs('Cancel'), () => dlg.close());
        footer.appendChild(btnOk.element);
        footer.appendChild(btnCancel.element);

        dlg.show();
        setTimeout(() => pickBtn.element.focus(), 80);
    }
}

// ─────────────────────────────────────────────
// Main Purchase Order form (kd_op=4)
// ─────────────────────────────────────────────
export class DokChDialog {
    constructor(doc, onRefresh) {
        this._doc       = doc;
        this._onRefresh = onRefresh;
        this._dlg       = null;
        this._gridItems = null;
        this._gridDocs  = null;
        this._lines     = [];
        this._linked    = [];
        this._statusEl  = null;
        this._activeTab = 'items'; // 'items' | 'docs' | 'components'
        this._components = [];
    }

    show() {
        const dlg = new ui.Dialog(`[104] ${trs('Purchase Order')} — ${this._doc.document_code || ''}`);
        dlg.setWidth('960px');
        dlg.setHeight('640px');
        this._dlg = dlg;

        // ── wrapper ──────────────────────────────
        const wrap = document.createElement('div');
        wrap.className = 'dpri-wrap';

        // top toolbar: документные действия (не строки заказа)
        // PROCESSING: отправить заказ поставщику / изменить статус
        // REPORTS: напечатать заказ / коммерческое предложение
        // DESCRIPTION: описание / примечание к заказу
        // HISTORY: история изменений документа (кто, когда, что)
        const nyi = (name) => () => ui.Dialog.alert(name, trs('Not yet implemented'));
        wrap.appendChild(makeDocToolbar([
            { label: trs('Processing'),    onClick: () => this._onProcessing(), title: trs('Process order document') },
            { label: trs('Reports'),       onClick: () => new ReportPriDialog(this._doc).show(), title: trs('Print order / quotation') },
            { label: trs('Save Variant'),  onClick: () => this._onSaveVariant(),  title: trs('Save current lines as a variant for comparison') },
            { label: trs('Load Variant'),  onClick: () => this._onLoadVariant(),  title: trs('Load a previously saved variant') },
            { label: trs('Cost Report'),   onClick: () => this._onCostReport(),    title: trs('Component breakdown — needed / in stock / to order') },
            { label: trs('History'),       onClick: () => { const l = this._currentLine(); if (l) import('./HistoryDialog.js').then(m => new m.HistoryDialog(l).show()); else ui.Dialog.alert(trs('History'), trs('Select a line first')); }, title: trs('Item history') },
        ]));

        // ── header ───────────────────────────────
        const hdr = document.createElement('div');
        hdr.className = 'dpri-header';

        const col1 = document.createElement('div');
        col1.className = 'dpri-hcol';
        col1.appendChild(headerRow(trs('Document'),   this._doc.document_code || ''));
        col1.appendChild(headerRow(trs('Date'),       this._doc.document_date || ''));
        col1.appendChild(headerRow(trs('Work Order'), this._doc.work_order || this._doc.nm_zak || ''));

        const col2 = document.createElement('div');
        col2.className = 'dpri-hcol';
        col2.appendChild(headerRow(trs('Company'),  this._doc.partner_code || this._doc.kd_ps || ''));
        col2.appendChild(headerRow(trs('Comment'),  this._doc.text || ''));
        col2.appendChild(headerRow(trs('Shipping'), this._doc.sm3 ? parseFloat(this._doc.sm3).toFixed(2) : '—'));
        col2.appendChild(headerRow(trs('Handling'), this._doc.sm4 ? parseFloat(this._doc.sm4).toFixed(2) : '—'));

        hdr.appendChild(col1);
        hdr.appendChild(col2);
        wrap.appendChild(hdr);

        // ── tabs ──────────────────────────────────
        const gridItems = new ui.Grid();
        this._gridItems = gridItems;
        gridItems.setHeaders([
            { key: 'nm_im',    label: trs('Item'),      width: '280px', sortable: true },
            { key: 'kd_st',    label: trs('Part #'),    width: '140px', sortable: true },
            { key: 'kol_op',   label: trs('Qty'),       width: '70px',  sortable: true },
            { key: 'sm_op',    label: trs('Price'),     width: '80px',  sortable: true },
            { key: 'sm_total', label: trs('Amount'),    width: '90px',  sortable: true },
            { key: 'ed_iz',    label: trs('Unit'),      width: '50px'  },
            { key: 'textp',    label: trs('Comment'),   width: '150px' },
        ]);
        gridItems.setRows([]);
        gridItems.on('rowDoubleClick', () => this._onEdit());

        const gridDocs = new ui.Grid();
        this._gridDocs = gridDocs;
        gridDocs.setHeaders([
            { key: 'kd_dk',   label: trs('Doc #'),     width: '90px',  sortable: true },
            { key: 'dt_dk',   label: trs('Date'),       width: '100px', sortable: true },
            { key: 'op_name', label: trs('Operation'),  width: '130px', sortable: true },
            { key: 'nm_ps',   label: trs('Company'),    width: '250px', sortable: true },
            { key: 'st_dk',   label: trs('Status'),     width: '60px'  },
        ]);
        gridDocs.setRows([]);

        const gridComps = new ui.Grid();
        this._gridComps = gridComps;
        gridComps.setHeaders([
            { key: 'nm_im',  label: trs('Item'),       width: '250px', sortable: true },
            { key: 'kd_st',  label: trs('Code'),       width: '120px', sortable: true },
            { key: 'kl_zk',  label: trs('Required'),   width: '80px',  align: 'right', formatter: v => parseFloat(v || 0).toFixed(2) },
            { key: 'kl_sk',  label: trs('Warehouse'),  width: '80px',  align: 'right', formatter: v => parseFloat(v || 0).toFixed(2) },
            { key: 'kl_skz', label: trs('Ordered'),    width: '80px',  align: 'right', formatter: v => parseFloat(v || 0).toFixed(2) },
            { key: 'kl_rs',  label: trs('Reserved'),   width: '80px',  align: 'right', formatter: v => parseFloat(v || 0).toFixed(2) },
            { key: 'kl_rr',  label: trs('Reserv.#'),   width: '80px',  align: 'right', formatter: v => parseFloat(v || 0).toFixed(2) },
            { key: 'text',   label: trs('Comment'),    width: '130px' },
        ]);
        gridComps.setRows([]);

        this._tabs = new ui.Tabs();
        this._tabs.addTab('items', 'Items', gridItems.element, true);
        this._tabs.addTab('docs', 'Linked Documents', gridDocs.element);
        this._tabs.addTab('components', 'Components', gridComps.element);
        this._tabs.element.style.cssText = 'flex:1;display:flex;flex-direction:column;min-height:0';
        this._tabs.on('change', (e) => this._onTabChange(e.activeTab));
        wrap.appendChild(this._tabs.element);

        // ── status bar ───────────────────────────
        this._statusEl = new ui.Label(trs(''));
        this._statusEl.element.className = 'dpri-status';
        wrap.appendChild(this._statusEl.element);

        dlg.setContent(wrap);

        // ── footer buttons ───────────────────────
        const footer = dlg.getFooter();
        footer.innerHTML = '';
        footer.style.cssText = 'display:flex;gap:8px;padding:8px 14px;background:var(--bg-panel);border-top:1px solid var(--border-color)';

        const mkBtn = (label, cb, type = 'default') => {
            const b = new ui.Button(label, cb);
            if (type !== 'default') b.setType(type);
            footer.appendChild(b.element);
            return b;
        };

        this._btnNew    = mkBtn(trs('New (Ins)'),    () => this._onNew(), 'primary');
        this._btnDelete = mkBtn(trs('Delete (Del)'), () => this._onDelete());
        this._btnEdit   = mkBtn(trs('Edit (F4)'),    () => this._onEdit());
        this._btnSave   = mkBtn(trs('Save (F2)'),    () => this._onSave(), 'primary');
        this._btnClear  = mkBtn(trs('Clear'), () => this._onClear());
        this._btnClear.element.title = trs('Delete all lines in this document');

        this._btnCreateComps = mkBtn(trs('Create Components'), () => this._onCreateComponents());
        this._btnUpdateComps = mkBtn(trs('Update'), () => this._onUpdateComponents());
        this._btnNewComp     = mkBtn(trs('New'), () => this._onNewComponent());
        this._btnDeleteComp  = mkBtn(trs('Delete'), () => this._onDeleteComponent());
        // Портировано из FmDokOrd.pas::BtPOrderClick — из нехватки компонентов
        // (kl_zk-kl_sk-kl_skz>0) одним кликом создаётся НОВЫЙ заказ поставщику
        // (kd_op=4, pr_ch=41), см. create_purchase_order_from_shortage().
        this._btnCreatePO     = mkBtn(trs('Create Purchase Order'), () => this._onCreatePurchaseOrder());
        [this._btnCreateComps, this._btnUpdateComps, this._btnNewComp, this._btnDeleteComp, this._btnCreatePO]
            .forEach(b => { b.element.style.display = 'none'; });

        const spacer = document.createElement('div');
        spacer.style.flex = '1';
        footer.appendChild(spacer);

        mkBtn(trs('Close (Esc)'), () => { dlg.close(); this._onRefresh?.(); });   // список документов обновляем при закрытии, как в остальных Dok*

        // Регистрируем F-клавиши в глобальной системе
        dlg.setFKeys({
            'Insert': () => this._onNew(),
            'Delete': () => this._onDelete(),
            'F4': () => this._onEdit(),
            'F2': () => this._onSave(),
            'Escape': () => { dlg.close(); this._onRefresh?.(); },
        });

        dlg.show();
        this._onTabChange('items');
        this._loadData();
    }

    _onTabChange(id) {
        this._activeTab = id;

        [this._btnNew, this._btnDelete, this._btnEdit, this._btnSave, this._btnClear].forEach(b => {
            b.element.style.display = (id === 'items') ? '' : 'none';
        });
        [this._btnCreateComps, this._btnUpdateComps, this._btnNewComp, this._btnDeleteComp, this._btnCreatePO].forEach(b => {
            if (b) b.element.style.display = (id === 'components') ? '' : 'none';
        });

        if (id === 'docs' && this._linked.length === 0) this._loadLinked();
        if (id === 'components' && this._components.length === 0) this._loadComponents();
        this._updateStatus();
    }

    async _onSaveVariant() {
        const name = prompt('Variant name:', `Variant ${new Date().toLocaleTimeString()}`);
        if (!name) return;
        try {
            const r = await apiPost('save_order_variant', { nm_zpd: this._doc.nm_zp, ver_name: name });
            if (r.success) ui.Dialog.alert(trs('Variant'), trs('Saved: "{name}" (#{num})').replace('{name}', r.ver_name).replace('{num}', r.ver_num));
            else ui.Dialog.alert(trs('Error'), r.error);
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    }

    async _onLoadVariant() {
        try {
            const r = await apiPost('get_order_variants', { nm_zpd: this._doc.nm_zp });
            if (!r.success || !r.data.length) { ui.Dialog.alert(trs('Variants'), trs('No saved variants')); return; }

            const dlg = new ui.Dialog(trs('[455] Load Variant'));
            ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
            dlg.setWidth('500px');
            dlg.setHeight('350px');
            const grid = new ui.Grid();
            grid.setProperty('hideToolbar', true);
            grid.setProperty('highlightRow', true);
            grid.setHeaders([
                { key: 'ver_num',  label: trs('#'),     width: '40px' },
                { key: 'ver_name', label: trs('Name'),  width: '200px' },
                { key: 'ver_total',label: trs('Total'), width: '80px', align: 'right',
                  formatter: v => parseFloat(v).toFixed(2) },
                { key: 'ver_date', label: trs('Saved'), width: '130px' },
            ]);
            grid.setRows(r.data);

            const load = async () => {
                const idx = grid.currentRow;
                if (idx < 0) return;
                const v = r.data[idx];
                ui.Dialog.confirm(trs('Load "{name}"?\nCurrent lines will be replaced.').replace('{name}', v.ver_name), async () => {
                    const lr = await apiPost('load_order_variant', { nm_zp: v.nm_zp });
                    if (lr.success) {
                        dlg.hide();
                        await this._loadData();
                        ui.Dialog.alert(trs('Loaded'), trs('"{name}" — {count} lines').replace('{name}', lr.ver_name).replace('{count}', lr.lines));
                    } else ui.Dialog.alert(trs('Error'), lr.error);
                });
            };
            grid.on('rowDoubleClick', load);

            const wrap = document.createElement('div');
            wrap.style.cssText = 'display:flex;flex-direction:column;height:100%';
            wrap.appendChild(grid.element);
            grid.element.style.flex = '1';
            dlg.setContent(wrap);

            const footer = dlg.getFooter();
            footer.innerHTML = '';
            footer.appendChild(new ui.Button(trs('Load'), load).element);
            footer.appendChild(new ui.Button(trs('Delete'), async () => {
                const idx = grid.currentRow;
                if (idx < 0) return;
                await apiPost('delete_order_variant', { nm_zp: r.data[idx].nm_zp });
                r.data.splice(idx, 1);
                grid.setRows(r.data);
            }).element);
            footer.appendChild(new ui.Button(trs('Close'), () => dlg.hide()).element);
            dlg.show();
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    }

    _onCostReport() {
        openReport(`reports/order_bom_matrix/order_bom_matrix.php?nm_zpd=${this._doc.nm_zp}`);
    }

    _onProcessing() {
        const doc = this._doc;
        const docNum  = doc.document_code ?? doc.kd_dk ?? '';
        const docDate = doc.document_date ?? doc.dt_dk ?? '';

        ui.Dialog.confirm(
            `${trs('PROCESS ORDER')} №${docNum}  ${docDate}?`,
            async () => {
                try {
                    const r = await apiPost('process_ord_dok', {
                        nm_zpd:  doc.nm_zp,
                        user_id: appState.user?.user_id || 1,
                    });
                    if (r.success) {
                        ui.Dialog.alert(trs('Processing'), trs('Order №{num} processed.').replace('{num}', docNum));
                        if (typeof this._onRefresh === 'function') this._onRefresh();
                        this._dlg.close();
                    } else {
                        ui.Dialog.alert(trs('Error'), r.error || trs('Processing failed'));
                    }
                } catch (e) {
                    ui.Dialog.alert(trs('Error'), e.message);
                }
            }
        );
    }

    async _loadData() {
        try {
            const r = await apiPost('get_order_lines', { nm_zp: this._doc.nm_zp });
            if (!r.success) throw new Error(r.error);
            this._lines = r.data;
            this._gridItems.setRows(this._lines);
            this._updateStatus();
        } catch (e) {
            ui.Dialog.alert(trs('Error'), e.message);
        }
    }

    async _loadLinked() {
        const nmZak = this._doc.work_order || this._doc.nm_zak;
        if (!nmZak) { this._gridDocs.setRows([]); return; }
        try {
            const r = await apiPost('get_linked_docs', {
                nm_zak: nmZak,
                exclude_nm_zp: this._doc.nm_zp,
            });
            if (!r.success) throw new Error(r.error);
            this._linked = r.data;
            this._gridDocs.setRows(this._linked);
            this._updateStatus();
        } catch (e) {
            ui.Dialog.alert(trs('Error'), e.message);
        }
    }

    _currentLine() {
        const idx = this._gridItems.currentRow;
        return idx >= 0 ? this._lines[idx] : null;
    }

    _updateStatus() {
        if (this._activeTab === 'items') {
            const total = this._lines.reduce((s, r) => s + (parseFloat(r.sm_total) || 0), 0);
            this._statusEl.element.textContent =
                `Items: ${this._lines.length}   |   Total: ${total.toFixed(2)}`;
        } else if (this._activeTab === 'components') {
            this._statusEl.element.textContent =
                `Components: ${this._components.length}`;
        } else {
            this._statusEl.element.textContent =
                `Linked documents: ${this._linked.length}`;
        }
    }

    _onNew() {
        if (this._activeTab !== 'items') return;
        new OrderLineDialog({}, async (vals) => {
            try {
                const r = await apiPost('add_order_line', {
                    nm_zpd: this._doc.nm_zp,
                    kd_dk:  this._doc.document_code,
                    dt_dk:  this._doc.document_date,
                    ...vals,
                });
                if (!r.success) throw new Error(r.error);
                await this._loadData();
            } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
        }).show();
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
        if (this._activeTab !== 'items') return;
        const line = this._currentLine();
        if (!line) { ui.Dialog.alert(trs('Edit'), trs('Select a line first')); return; }
        new OrderLineDialog(line, async (vals) => {
            try {
                const r = await apiPost('update_order_line', { nm_zp: line.nm_zp, ...vals });
                if (!r.success) throw new Error(r.error);
                await this._loadData();
            } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
        }).show();
    }

    async _onSave() {
        // Строки пишутся на сервер сразу при добавлении/правке; Save перечитывает их с сервера,
        // чтобы сообщение «сохранено» опиралось на реальное состояние, а не было пустым (F-20)
        await this._loadData();
        ui.Dialog.alert(trs('Saved'), trs('Order lines saved'));
    }

    // ── Components tab ───────────────────────────

    async _loadComponents() {
        const nmZak = this._doc.work_order || this._doc.nm_zak;
        if (!nmZak) { this._gridComps.setRows([]); return; }
        try {
            const r = await apiPost('get_components', { nm_zak: nmZak });
            if (!r.success) throw new Error(r.error);
            this._components = r.data;
            this._gridComps.setRows(this._components);
            this._updateStatus();
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    }

    _onCreateComponents() {
        ui.Dialog.confirm(trs('Create components?\nExisting components will be replaced.'), async () => {
            try {
                const r = await apiPost('create_components', {
                    nm_zak: this._doc.work_order || this._doc.nm_zak,
                    nm_zpz: this._doc.nm_zp,
                    kd_ps:  this._doc.kd_ps || 0,
                });
                if (!r.success) throw new Error(r.error);
                await this._loadComponents();
                ui.Dialog.alert(trs('Components'), `Created ${r.count} components`);
            } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
        });
    }

    async _onUpdateComponents() {
        try {
            const r = await apiPost('update_components', {
                nm_zak: this._doc.work_order || this._doc.nm_zak,
            });
            if (!r.success) throw new Error(r.error);
            await this._loadComponents();
        } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    }

    _onNewComponent() {
        new ItemPickDialog(async (item) => {
            const qty = prompt('Required quantity:', '1');
            if (!qty) return;
            try {
                const r = await apiPost('add_component', {
                    nm_zak: this._doc.work_order || this._doc.nm_zak,
                    nm_zpz: this._doc.nm_zp,
                    kd_ps:  this._doc.kd_ps || 0,
                    kd_im:  item.kd_im,
                    kd_st:  item.kd_st || '',
                    kl_zk:  parseFloat(qty) || 1,
                });
                if (!r.success) throw new Error(r.error);
                await this._loadComponents();
            } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
        }).show();
    }

    async _onDeleteComponent() {
        const idx = this._gridComps.currentRow;
        if (idx < 0) { ui.Dialog.alert(trs('Delete'), trs('Select a component first')); return; }
        const comp = this._components[idx];
        ui.Dialog.confirm(
            trs('Delete line: {name}?').replace('{name}', comp.nm_im || '#' + comp.nm_zp),
            async () => {
                try {
                    const r = await apiPost('delete_component', { nm_zp: comp.nm_zp });
                    if (!r.success) throw new Error(r.error);
                    await this._loadComponents();
                } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
            }
        );
    }

    // Create Purchase Order — портировано из FmDokOrd.pas::BtPOrderClick.
    // Спрашивает поставщика (Combo — поиск по sprps), затем одним вызовом
    // создаёт новый заказ поставщику из недостающих компонентов текущего.
    async _onCreatePurchaseOrder() {
        const nmZak = this._doc.work_order || this._doc.nm_zak;
        if (!nmZak) { ui.Dialog.alert(trs('Create Purchase Order'), trs('Work order is not set')); return; }
        if (!this._components.length) { ui.Dialog.alert(trs('Create Purchase Order'), trs('No components — use Create Components first')); return; }

        const dlg = new ui.Dialog(trs('[458] Create Purchase Order — Select Supplier'));
        ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
        dlg.setWidth('420px');
        const body = document.createElement('div');
        body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:14px';
        const lbl = new ui.Label(trs('Supplier'));
        lbl.element.style.cssText = 'font-size:13px;color:var(--text-secondary)';
        const combo = new ui.Combo('Type to search supplier...');
        combo.setMinChars(1);
        let selectedKdPs = 0;
        body.append(lbl.element, combo.element);
        dlg.setContent(body);

        apiPost('get_reference_data', { table: 'sprps', limit: 2000 }).then(r => {
            const rows = r?.data?.data || r?.data || [];
            combo.setOptions(rows.map(x => ({ value: x.kd_ps, label: x.im_ps || `#${x.kd_ps}` })));
            combo.on('change', ({ value }) => { selectedKdPs = value || 0; });
        }).catch(() => {});

        const footer = dlg.getFooter();
        footer.innerHTML = '';
        const okBtn = new ui.Button(trs('Create'), async () => {
            if (!selectedKdPs) { ui.Dialog.alert(trs('Error'), trs('Select a supplier')); return; }
            dlg.hide();
            try {
                const r = await apiPost('create_purchase_order_from_shortage', {
                    nm_zak: nmZak, kd_ps: selectedKdPs, user_id: appState.user?.user_id || 1,
                });
                if (!r.success) throw new Error(r.error);
                await this._loadComponents(); // kl_skz обновится через update_components ниже
                await apiPost('update_components', { nm_zak: nmZak });
                await this._loadComponents();
                ui.Dialog.alert(trs('Create Purchase Order'), trs('Created order #{num} with {count} line(s).').replace('{num}', r.kd_dk).replace('{count}', r.lines));
            } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
        });
        okBtn.setType('primary');
        const cancelBtn = new ui.Button(trs('Cancel'), () => dlg.hide());
        footer.append(okBtn.element, cancelBtn.element);
        dlg.show();
    }
}
