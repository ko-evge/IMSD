/**
 * auth.js — аутентификация пользователя.
 *
 * Логин проверяется через server.php?action=login.
 * После успешного логина сервер возвращает user_id и username,
 * которые нужны для фильтрации документов (get_alldoc принимает user_id).
 *
 * onSuccess/onLogout передаются как колбэки из app.js, чтобы auth.js
 * не импортировал shell.js и не создавал циклическую зависимость.
 */

import * as ui from './UIKit/index.js';
import { login as apiLogin } from './api.js';
import { appState, uiElements } from './state.js';
import { trs, getLanguage } from './i18n.js';

export async function login(username, password, onSuccess) {
  try {
    // Текущий язык (выбран кнопками на главном экране до входа, см.
    // shell.js:createLanguageSwitcher) — сервер сохранит его в sprus,
    // чтобы выбор подхватился и на другом устройстве при следующем входе.
    const result = await apiLogin(username, password, getLanguage());
    if (!result.success) {
      alert('Login failed: ' + (result.error || 'Unknown error'));
      return;
    }
    appState.user = result.data;

    // Обновить имя пользователя в шапке меню (элемент создаётся в shell.js)
    const userDisplay = document.getElementById('currentUser');
    if (userDisplay) userDisplay.textContent = trs('User: {name}').replace('{name}', result.data.username);

    uiElements.authDialog.hide();

    // Загрузить конфигурацию доступа ДО показа меню
    try {
      const { loadAccess } = await import('./access.js');
      await loadAccess(result.data.user_id);
    } catch (e) { console.warn('Access load:', e.message); }

    if (onSuccess) onSuccess();

    // Проверить события после логина
    import('./eventMonitor.js').then(m => m.checkEvents()).catch(() => {});
  } catch (e) {
    alert('Login error: ' + e.message);
  }
}

export function logout(onLogout) {
  // Полный сброс — следующий login начнёт чистую сессию
  appState.user      = null;
  appState.documents = [];
  if (onLogout) onLogout();
}

// onSignIn — колбэк из app.js, вызывает login() с нужными параметрами.
// Сделано так, чтобы диалог не знал о том, что происходит после входа.
export function createAuthDialog(onSignIn) {
  const dialog = new ui.Dialog(trs('[601] Access Control'));
  dialog.setWidth('336px');

  const form = new ui.Form();
  form.addField('username', { label: trs('Username'), placeholder: 'Enter username', required: true });
  form.addField('password', { label: trs('Password'), type: 'password', placeholder: 'Enter password', required: true });
  dialog.setContent(form.element);

  const footer = dialog.getFooter();
  footer.innerHTML = '';

  const doSignIn = async () => {
    const data = form.getData();
    if (data.username && data.password) await onSignIn(data.username, data.password);
  };

  const signInBtn = new ui.Button(trs('Sign In'), doSignIn);
  signInBtn.element.classList.add('primary');

  footer.appendChild(signInBtn.element);
  footer.appendChild(new ui.Button(trs('Cancel'), () => dialog.hide()).element);

  // Enter — как во всех остальных диалогах приложения (см. Dialog._initKeyListener).
  dialog.setFKeys({ Enter: doSignIn });

  return dialog;
}
