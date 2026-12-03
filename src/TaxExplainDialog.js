/**
 * TaxExplainDialog — отчёт "как посчитан налог" для конкретного документа.
 *
 * По требованию (не пишет в БД) вызывает explain_document_taxes → тот же
 * calculate_document_taxes(..., $explain=true), что и сам движок расчёта
 * (database/taxes.php) — гарантированно показывает ту же логику, что
 * реально применилась при проведении документа (или применится, если
 * документ ещё не проведён).
 *
 * Только для расходных документов — на приходе налог вводится вручную,
 * там объяснять нечего (см. docs/taxes_ru.md §1).
 */

import * as ui     from './UIKit/index.js';
import { apiPost, esc } from './docUtils.js';
import { trs }     from './i18n.js';

export class TaxExplainDialog {
  constructor(doc) {
    this.doc = doc;
  }

  async show() {
    const dlg = new ui.Dialog(trs('How tax was calculated') + ` — №${this.doc.document_code || this.doc.nm_zp}`);
    ui.Dialog.autoDestroy(dlg);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
    dlg.setWidth('640px');
    dlg.setHeight('460px');
    dlg.setFillSpace(true);

    const wrap = document.createElement('div');
    wrap.style.cssText = 'padding:12px;overflow-y:auto;height:100%;box-sizing:border-box';
    wrap.textContent = trs('Loading…');
    dlg.setContent(wrap);

    const footer = dlg.getFooter();
    footer.appendChild(new ui.Button(trs('Close'), () => dlg.hide()).element);
    dlg.show();

    try {
      const r = await apiPost('explain_document_taxes', { nm_zpd: this.doc.nm_zp });
      wrap.innerHTML = '';

      if (!r.success) {
        wrap.textContent = r.error || trs('Failed to calculate');
        return;
      }
      if (!r.steps || !r.steps.length) {
        wrap.textContent = trs('No taxes apply to this document (check Tax Group / Operation setup).');
        return;
      }

      r.steps.forEach((s, i) => {
        const row = document.createElement('div');
        row.style.cssText = 'border:1px solid var(--border-color);border-radius:var(--shape-box, 6px);padding:8px 10px;margin-bottom:8px;';

        const hdr = document.createElement('div');
        hdr.style.cssText = 'display:flex;justify-content:space-between;font-weight:bold;';
        const levelLabel = s.level === 'document' ? trs('per document') : trs('per line');
        hdr.innerHTML = `<span>Step ${i + 1}: ${esc(s.name)} (${esc(s.rate)}%, ${esc(levelLabel)})</span><span>${s.amount.toFixed(2)}</span>`;
        row.appendChild(hdr);

        const detail = document.createElement('div');
        detail.style.cssText = 'font-size:12px;color:var(--text-muted);margin-top:4px';
        detail.textContent = `${s.rate}% ${trs('of')} ${s.base.toFixed(2)} = ${s.amount.toFixed(2)}`;
        row.appendChild(detail);

        wrap.appendChild(row);
      });

      const totalRow = document.createElement('div');
      totalRow.style.cssText = 'font-weight:bold;font-size:15px;color:var(--primary-color);text-align:right;margin-top:8px;';
      totalRow.textContent = `${trs('Total tax')}: ${r.total_tax.toFixed(2)}`;
      wrap.appendChild(totalRow);
    } catch (e) {
      wrap.textContent = e.message;
    }
  }
}
