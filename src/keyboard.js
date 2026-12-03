/**
 * keyboard.js — глобальные горячие клавиши приложения.
 *
 * Поддерживает классический "DOS-стиль" управления:
 *  F2–F9    — кнопки главного меню (только когда нет открытых диалогов)
 *  ←/→      — навигация между кнопками меню
 *  Enter    — клик на кнопку (вместо мыши)
 *  Enter/Tab — переход между полями внутри формы/диалога
 *
 * Устанавливается один раз в init(), слушает на document.
 */

import { Dialog } from './UIKit/index.js';

export function setupKeyboard() {
  document.addEventListener('keydown', e => {
    const focused = document.activeElement;

    // F2–F9 на кнопки меню — но только если нет открытого диалога.
    // Если диалог открыт, его собственные кнопки (F2 Save, Esc Close и т.д.)
    // обрабатываются внутри самого диалога — не перехватываем.
    // F1 пропускаем — она занята под систему справки (helpSystem.js, capture:true).
    // "Главная" (была F1) убрана из меню целиком (2026-08-02) — физически
    // недостижима для клика, пока открыт диалог (backdrop перекрывает),
    // а поднимать z-index верхнего меню выше стека диалогов сочли слишком
    // рискованной правкой ради одной кнопки.
    if (/^F[1-9]$/.test(e.key) && e.key !== 'F1') {
      // Источник правды — стек диалогов UIKit. Раньше смотрели на ПЕРВЫЙ .ui-dialog-wrapper в DOM:
      // скрытые диалоги не удаляются, первым всегда был скрытый (например, окно входа) и «открытого
      // диалога» не находилось — F2 открывал «Документы» поверх диалога без своих F-клавиш (U-02).
      const dialogOpen   = Dialog.hasOpen();
      const menuScreen   = document.getElementById('menuScreen');
      const menuVisible  = menuScreen && menuScreen.style.display !== 'none';
      if (!dialogOpen && menuVisible) {
        // Поиск по data-fkey, не по позиции в списке (shell.js) — позиция
        // сдвигается, если acs() скрыл какую-то кнопку для роли без прав,
        // а F-клавиши на клавиатуре физической не двигаются вместе с ней.
        const btn = document.querySelector(`.menu-button-bar button[data-fkey="${e.key}"]`);
        // скрытая правами кнопка (shell.js:refreshMenuAccess) недоступна и по F-клавише
        if (btn && btn.style.display !== 'none') { btn.click(); e.preventDefault(); return; }
      }
    }

    // Стрелки внутри панели меню — горизонтальная навигация между кнопками
    const menuBtns = document.querySelectorAll('.menu-button-bar button');
    if (focused?.closest('.menu-button-bar') && menuBtns.length) {
      if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
        const idx  = Array.from(menuBtns).indexOf(focused);
        const next = e.key === 'ArrowRight'
          ? (idx + 1) % menuBtns.length
          : (idx - 1 + menuBtns.length) % menuBtns.length;
        menuBtns[next].focus();
        e.preventDefault();
        return;
      }
      if (e.key === 'Enter') { focused.click(); e.preventDefault(); return; }
    }

    // Enter на любой кнопке = клик (браузер по умолчанию так не делает для всех кнопок)
    if (focused?.tagName === 'BUTTON' && e.key === 'Enter') {
      focused.click(); e.preventDefault(); return;
    }

    // Enter/Tab внутри формы — переход к следующему полю.
    // Shift+Enter/Tab — к предыдущему.
    // Включает кнопки футера диалога, чтобы Tab дошёл до Save/Cancel.
    const isField = focused && ['INPUT','TEXTAREA','SELECT'].includes(focused.tagName);
    if (isField && (e.key === 'Enter' || e.key === 'Tab')) {
      const container = focused.closest('.ui-dialog-wrapper')
                     || focused.closest('form')
                     || focused.closest('.ui-form');
      if (!container) return;

      let all = Array.from(container.querySelectorAll('input:not([type="hidden"]),textarea,select,button'));
      // Кнопки футера могут быть вне .ui-form, добавляем отдельно
      const footerBtns = Array.from(container.querySelector('.ui-dialog-footer')?.querySelectorAll('button') || []);
      footerBtns.forEach(b => { if (!all.includes(b)) all.push(b); });

      const visible = all.filter(el => {
        const s = window.getComputedStyle(el);
        return s.display !== 'none' && s.visibility !== 'hidden' && !el.disabled;
      });

      const cur  = visible.indexOf(focused);
      if (cur === -1) return;
      const next = e.shiftKey
        ? (cur - 1 + visible.length) % visible.length
        : (cur + 1) % visible.length;

      visible[next].focus();
      visible[next].select?.(); // выделить текст в input для удобства перезаписи
      e.preventDefault();
    }
  });
}
