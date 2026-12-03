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
import { login as apiLogin, apiCall } from './api.js';
import { appState, uiElements } from './state.js';
import { trs, getLanguage } from './i18n.js';

export async function login(username, password, onSuccess) {
  try {
    // Текущий язык (выбран кнопками на главном экране до входа, см.
    // shell.js:showSettingsDialog) — сервер сохранит его в sprus,
    // чтобы выбор подхватился и на другом устройстве при следующем входе.
    const result = await apiLogin(username, password, getLanguage());
    if (!result.success) {
      alert(trs('Login failed') + ': ' + (result.error || trs('Unknown error')));
      return;
    }
    appState.user = result.data;
    _expiredShown = false;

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

    // События после входа проверяет onSuccess (app.js) — здесь второй вызов давал двойной запрос (A3-17)
  } catch (e) {
    alert('Login error: ' + e.message);
  }
}

// Сессия истекла (сервер ответил 401 на запрос вошедшего пользователя): сбрасываем состояние
// и возвращаем на экран входа. Флаг — чтобы пачка параллельных запросов с 401 показала одно окно.
let _expiredShown = false;
export function handleSessionExpired(onLogout) {
  if (!appState.user || _expiredShown) return;
  _expiredShown = true;
  logout(onLogout);
  ui.Dialog.alert(trs('Session expired'), trs('Your session has expired. Please sign in again.'));
}

export function logout(onLogout) {
  // Сначала гасим сессию на сервере (apiCall берёт токен из appState.user синхронно в момент
  // вызова, поэтому сброс ниже его не ломает); ошибка сети не мешает выйти локально.
  if (appState.user?.token) apiCall('logout').catch(() => {});
  // Полный сброс — следующий login начнёт чистую сессию
  appState.user      = null;
  appState.documents = [];
  // Открытые окна не должны пережить сессию: при истечении токена пользователь продолжал бы работать
  // в Dok-диалоге без прав (A3-10). destroy() сам убирает диалог из стека.
  [...ui.Dialog._stack].forEach(d => d.destroy());
  // Права предыдущего пользователя не должны остаться следующему (A3-11)
  import('./access.js').then(m => m.resetAccess()).catch(() => {});
  if (onLogout) onLogout();
}

// onSignIn — колбэк из app.js, вызывает login() с нужными параметрами.
// Сделано так, чтобы диалог не знал о том, что происходит после входа.
export function createAuthDialog(onSignIn) {
  const dialog = new ui.Dialog(trs('[601] Access Control'));
  dialog.setWidth('336px');

  const form = new ui.Form();
  form.addField('username', { label: trs('Username'), placeholder: trs('Enter username'), required: true });
  form.addField('password', { label: trs('Password'), type: 'password', placeholder: trs('Enter password'), required: true });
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
