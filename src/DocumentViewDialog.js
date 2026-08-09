/**
 * DocumentViewDialog — универсальный просмотр документа (read-only).
 *
 * Используется как fallback для типов операций без специализированной формы,
 * или для быстрого просмотра без редактирования.
 * Специализированные формы (DokPriDialog, DokRasDialog и т.д.) открываются
 * через dispatch в documents.js — они дают полное редактирование.
 *
 * Шапка строится динамически из OP_META по kd_op: разные типы показывают
 * разные поля (поставщик актуален для прихода, счёт — для кассы и т.д.).
 *
 * Таблица позиций читается через get_doc_lines (ms_opr) с join на sprim.
 * Статус-бар: кол-во строк, итоговая сумма.
 */

import * as ui from './UIKit/index.js';
import { fmtNum as fmt } from './docUtils.js';
import { trs } from './i18n.js';
import { apiCall } from './api.js';

// ── op-type metadata ────────────────────────────────────────────────────────

const OP_META = {
  '1': { title: 'Receiving',       showPartner: true,  partnerLabel: 'Supplier',   showWarehouseTo: false },
  '2': { title: 'Expenditure',     showPartner: true,  partnerLabel: 'Recipient',  showWarehouseTo: true  },
  '5': { title: 'Selling',         showPartner: true,  partnerLabel: 'Customer',   showWarehouseTo: false },
  '7': { title: 'Workshop / STO',  showPartner: false, partnerLabel: '',           showWarehouseTo: false },
  '9': { title: 'Discount',        showPartner: false, partnerLabel: '',           showWarehouseTo: false },
  '3': { title: 'Cash / Service',  showPartner: true,  partnerLabel: 'Company',    showWarehouseTo: false },
  '4': { title: 'Purchase Order',  showPartner: true,  partnerLabel: 'Supplier',   showWarehouseTo: false },
};

// ── helpers ─────────────────────────────────────────────────────────────────



function infoRow(label, value) {
  const row = document.createElement('div');
  row.className = 'dv-info-row';
  const lbl = document.createElement('span');
  lbl.className = 'dv-info-label';
  lbl.textContent = trs(label) + ':';
  const val = document.createElement('span');
  val.className = 'dv-info-value';
  val.textContent = value || '—';
  row.appendChild(lbl);
  row.appendChild(val);
  return row;
}

// ── main class ───────────────────────────────────────────────────────────────

export class DocumentViewDialog {
  constructor(doc, onClose) {
    this.doc   = doc;    // row from get_alldoc (has nm_zp, kd_op, pr_prd, etc.)
    this.onClose = onClose;
    this.lines = [];
    this._build();
  }

  _build() {
    const doc  = this.doc;
    const kdOp = String(doc.kd_op || '');
    const meta = OP_META[kdOp] || { title: 'Document', showPartner: false, showWarehouseTo: false };

    // Override title for service (kd_op=3, pr_prd>0)
    let title = meta.title;
    if (kdOp === '3' && +doc.pr_prd) title = 'Service';
    if (kdOp === '3' && !+doc.pr_prd) title = 'Cash';

    this.dialog = new ui.Dialog(`[120] ${trs(title)}  №${doc.document_code}  ${doc.document_date}`);

    const w = Math.min(Math.floor(window.innerWidth * 0.85), 1100);
    const h = Math.min(Math.floor(window.innerHeight * 0.85), 720);
    this.dialog.setWidth(w + 'px');
    this.dialog.setHeight(h + 'px');

    // ── wrapper ──
    const wrap = document.createElement('div');
    wrap.className = 'dv-wrap';

    // ── header info block ──
    const info = document.createElement('div');
    info.className = 'dv-info';

    // Left column
    const left = document.createElement('div');
    left.className = 'dv-info-col';
    left.appendChild(infoRow('Number',    doc.document_code));
    left.appendChild(infoRow('Date',      doc.document_date));
    left.appendChild(infoRow('Operation', doc.description));
    if (doc.order_num) left.appendChild(infoRow('Order', doc.order_num));

    // Right column
    const right = document.createElement('div');
    right.className = 'dv-info-col';
    if (doc.warehouse) right.appendChild(infoRow('Warehouse', doc.warehouse));
    if (meta.showWarehouseTo && doc.warehouse_out)
      right.appendChild(infoRow('Warehouse (To)', doc.warehouse_out));
    if (meta.showPartner && doc.partner_code)
      right.appendChild(infoRow(meta.partnerLabel, doc.partner_code));
    if (doc.bank_code)
      right.appendChild(infoRow('Company / Bank', doc.bank_code));
    if (doc.text)
      right.appendChild(infoRow('Comment', doc.text));

    info.appendChild(left);
    info.appendChild(right);
    wrap.appendChild(info);

    // ── lines grid ──
    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('highlightRow', true);
    this.grid.setProperty('keyboard', true);

    const cols = [
      { key: 'nn',     label: trs('#'),        width: '40px' },
      { key: 'nm_im',  label: trs('Item'),     width: '300px' },
      { key: 'kol_op', label: trs('Qty'),      width: '80px',  align: 'right',
        formatter: v => fmt(v, 4) },
      { key: 'ed_iz',  label: trs('Unit'),     width: '50px' },
      { key: 'sm_op',  label: trs('Price'),    width: '100px', align: 'right',
        formatter: v => fmt(v, 2) },
      { key: 'sm_op1', label: trs('Amount'),   width: '100px', align: 'right',
        formatter: v => fmt(v, 2) },
      { key: 'textp',  label: trs('Note'),     width: '150px' },
    ];
    this.grid.setHeaders(cols);

    const gridWrap = document.createElement('div');
    gridWrap.className = 'dv-grid-wrap';
    gridWrap.appendChild(this.grid.element);
    wrap.appendChild(gridWrap);

    // status line
    this.statusEl = document.createElement('div');
    this.statusEl.className = 'dv-status';
    this.statusEl.textContent = trs('Loading…');
    wrap.appendChild(this.statusEl);

    this.dialog.setContent(wrap);

    // ── footer buttons ──
    const footer = this.dialog.getFooter();
    footer.innerHTML = '';

    const closeBtn = new ui.Button(trs('Close'), () => {
      this.dialog.hide();
      if (this.onClose) this.onClose();
    });
    closeBtn.element;
    closeBtn.setFKey('Esc');
    footer.appendChild(closeBtn.element);
  }

  async show() {
    this.dialog.show();
    await this._loadLines();
  }

  async _loadLines() {
    try {
      const json = await apiCall('get_doc_lines', { nm_zp: this.doc.nm_zp });
      if (!json.success) throw new Error(json.error || 'Load failed');

      this.lines = json.data || [];
      const rows = this.lines.map((l, i) => ({
        nn:     i + 1,
        nm_im:  l.nm_im || '—',
        kol_op: l.kol_op,
        ed_iz:  l.ed_iz || '',
        sm_op:  l.sm_op,
        sm_op1: l.sm_op1,
        textp:  l.textp || '',
      }));
      this.grid.setRows(rows);

      // Totals
      const totalQty = this.lines.reduce((s, l) => s + parseFloat(l.kol_op || 0), 0);
      const totalAmt = this.lines.reduce((s, l) => s + parseFloat(l.sm_op1 || 0), 0);
      this.statusEl.textContent =
        trs('Lines: {lines}   Qty total: {qty}   Amount total: {amt}')
          .replace('{lines}', this.lines.length).replace('{qty}', fmt(totalQty, 4)).replace('{amt}', fmt(totalAmt, 2));
    } catch (e) {
      this.statusEl.textContent = trs('Error: {msg}').replace('{msg}', e.message);
    }
  }
}
