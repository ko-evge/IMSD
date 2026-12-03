/**
 * directory.js — меню справочников (F9).
 *
 * Справочники (sprps, sprsk, sprim и т.д.) — это таблицы-словари,
 * которые используются при создании документов: поставщики, склады,
 * товары, единицы измерения, договоры и т.д.
 *
 * В системе 51+ справочник. Они загружаются из sys_field_ref и
 * показываются через нативный <select> (UIKit Select) — он надёжно
 * справляется с большими списками и поддерживает поиск встроенным браузером.
 *
 * После выбора открывается ReferenceDialogDynamic в режиме управления
 * (onSelect = null) — можно просматривать, добавлять, редактировать записи.
 * Режим выбора (onSelect = callback) используется внутри форм документов.
 */

import * as ui from './UIKit/index.js';
import { apiCall } from './api.js';
import { ReferenceDialogDynamic } from './ReferenceDialogDynamic.js';
import { ReferenceMenu } from './ReferenceMenu.js';
import { showMenuScreen } from './shell.js';
import { trs } from './i18n.js';

// referenceMenu кэширует список справочников после первого login.
// Повторные открытия F9 не делают запрос к серверу.
export let referenceMenu = null;

export async function initReferenceMenu() {
  referenceMenu = new ReferenceMenu(null);
  await referenceMenu.load();
}

export async function showDirectoryMenu() {
  showMenuScreen();

  // Повторное F9 до blur/выбора предыдущего попапа — убираем старый, а не копим.
  document.querySelectorAll('[data-directory-picker]').forEach(el => el.remove());

  let references = referenceMenu?.references || [];
  if (references.length === 0) {
    // Fallback: если кэш пуст (например, после перезагрузки страницы без login),
    // грузим справочники напрямую
    try {
      const response = await apiCall('get_references', {});
      references = response.data || [];
    } catch {
      alert('Failed to load references');
      return;
    }
  }

  const select = new ui.Select('');
  select.setOptions(references.map(r => ({ value: r.code, label: r.name || r.code })));

  select.on('change', async (e) => {
    if (!e.value) return;
    const ref = references.find(r => r.code === e.value);
    if (!ref) return;
    select.element.remove();
    try {
      // null в позиции onSelect = режим управления (New/Edit/Delete), не выбора
      const dialog = new ReferenceDialogDynamic(ref.code, ref.name || ref.code, ref.code.toLowerCase(), null);
      await dialog.show();
    } catch (err) {
      alert(trs('Error: {msg}').replace('{msg}', err.message));
    }
  });

  // Закрыть select если пользователь кликнул мимо (нативный blur)
  select.selectElement.addEventListener('blur', () => {
    setTimeout(() => { if (document.contains(select.element)) select.element.remove(); }, 50);
  });

  // Позиционируем под кнопкой Directory в меню
  const directoryBtn = document.querySelector('.menu-button[data-fkey="F9"]');   // по клавише, не по тексту — подпись переводится (A3-18)
  let top = 150, left = 50;
  if (directoryBtn) {
    const rect = directoryBtn.getBoundingClientRect();
    top = rect.bottom + 10;
    left = rect.left;
  }

  // opacity:0 + pointer-events:none — элемент должен быть в DOM для showPicker(),
  // но не должен быть виден (браузер показывает нативный dropdown поверх страницы)
  select.element.style.cssText = `position:fixed;top:${top}px;left:${left}px;opacity:0;pointer-events:none;z-index:10000`;
  select.element.setAttribute('data-directory-picker', '1');
  document.body.appendChild(select.element);
  setTimeout(() => select.showPicker(), 0);
}
