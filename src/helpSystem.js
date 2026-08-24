/**
 * helpSystem — контекстная справка в диалогах.
 *
 * showHelp(key) показывает текст справки по ключу (тексты — в help.js, словарь HELP);
 * повторный вызов с тем же ключом закрывает окно (toggle). addHelpButton(dialog, key)
 * вешает кнопку «?» в шапку диалога, открывающую нужную статью.
 */
import { HELP } from './help.js';
import * as ui from './UIKit/index.js';
import { trs } from './i18n.js';

let _helpDialog = null;

export function showHelp(key) {
    const text = HELP[key];
    if (!text) return;

    // Toggle: повторный клик закрывает справку
    if (_helpDialog) {
        _helpDialog.hide();
        return;
    }

    const dlg = new ui.Dialog(key.replace('Dialog', '') + ' — ' + trs('Help'));
    dlg.setSize('small');
    dlg.setWidth('560px');

    const body = document.createElement('div');
    body.style.cssText = 'white-space:pre-wrap;line-height:1.7;font-size:14px;color:var(--text-primary);padding:4px';
    body.textContent = text;
    dlg.setContent(body);

    const closeBtn = new ui.Button(trs('Close'), () => dlg.hide());
    closeBtn.setFKey('Esc');
    dlg.getFooter().appendChild(closeBtn.element);

    document.body.appendChild(dlg.getDOMElement());
    _helpDialog = dlg;
    dlg.on('close', () => { _helpDialog = null; });
    dlg.show();
}

// Клик на заголовок диалога показывает справку.
export function addHelpButton(dialog, key) {
    const title = dialog.titleElement
               || dialog.header?.querySelector('.ui-dialog-title')
               || dialog.element?.querySelector('.ui-dialog-title');
    if (!title) return;
    title.style.cursor = 'help';
    title.title = trs('Click for help');
    title.addEventListener('click', () => showHelp(key));
}
