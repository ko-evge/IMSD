/**
 * ColorDialog.js — расстановка приоритетов документов.
 *
 * В условиях большого потока документов нужно быстро видеть что важно.
 * Цвет хранится в ms_dok.color как hex-строка и отображается в гриде
 * All Documents цветным квадратом в последней колонке.
 *
 * Цветовые значения определены в state.js (colorImportance).
 * onRefresh передаётся снаружи чтобы ColorDialog не зависел от documents.js
 * (иначе возникает циклический импорт: documents → ColorDialog → documents).
 */

import * as ui from './UIKit/index.js';
import { apiCall } from './api.js';
import { colorImportance } from './state.js';
import { trs } from './i18n.js';

export function showColorDialog(rowElement, docData, onRefresh) {
  const dialog = new ui.Dialog(trs('[602] Document Importance'));
  ui.Dialog.autoDestroy(dialog);   // одноразовое окно: убираем из DOM при закрытии (A3-14)
  dialog.setSize('small');
  dialog.setWidth('350px');

  const colorsContainer = document.createElement('div');
  colorsContainer.style.cssText = 'display:flex;flex-direction:column;gap:10px';

  Object.keys(colorImportance).forEach(key => {
    const imp = colorImportance[key];
    const btn = new ui.Button(imp.label, async () => {
      if (!docData?.nm_zp) { ui.Dialog.alert(trs('Error'), trs('Document ID not found')); return; }
      try {
        const result = await apiCall('update_doc_color', { nm_zp: docData.nm_zp, color: imp.color });
        if (result.success) {
          dialog.hide();
          // Перезагружаем грид чтобы новый цвет отразился немедленно
          if (onRefresh) await onRefresh();
        } else {
          ui.Dialog.alert(trs('Error'), trs('Failed to save color: {error}').replace('{error}', result.error || ''));
        }
      } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
    });

    btn.element.style.cssText = 'padding:12px;display:flex;align-items:center;justify-content:flex-start;gap:10px;border:1px solid var(--border-color);border-radius:var(--btn-radius);background:var(--bg-panel);width:100%';

    // Цветной квадрат перед текстом кнопки
    const square = document.createElement('div');
    square.style.cssText = `width:30px;height:30px;background:${imp.color};border:1px solid var(--text-muted);border-radius:3px;flex-shrink:0`;
    btn.element.insertBefore(square, btn.element.firstChild);

    colorsContainer.appendChild(btn.element);
  });

  document.body.appendChild(dialog.getDOMElement());
  dialog.show();
  dialog.setContent(colorsContainer);

  const footer = dialog.getFooter();
  footer.innerHTML = '';
  const closeBtn = new ui.Button(trs('Close'), () => dialog.hide());
  closeBtn.setFKey('Esc');
  footer.appendChild(closeBtn.element);
}
