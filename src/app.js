/**
 * app.js — точка входа IMS2. Только инициализация и соединение модулей.
 *
 * Вся бизнес-логика вынесена в специализированные модули:
 *
 *   state.js            appState, uiElements — единый источник истины
 *   auth.js             login/logout, диалог авторизации
 *   shell.js            главный и рабочий экраны, меню
 *   documents.js        список документов, загрузка, диспетчер форм
 *   directory.js        меню справочников (F9), кэш ReferenceMenu
 *   orders.js           окно заказов (F3)
 *   keyboard.js         глобальные горячие клавиши F1–F9, Enter/Tab в формах
 *   ColorDialog.js      расстановка приоритетов документов по цвету
 *   NewDocumentDialog.js создание нового документа (шапка ms_dok)
 *   DokPriDialog.js     форма прихода (kd_op=1)
 *   DokRasDialog.js     форма расхода/продажи/скидки (kd_op=2,5,9)
 *   DokStoDialog.js     форма производства/workshop (kd_op=7)
 *   DokKasDialog.js     форма денежных операций (kd_op=3)
 *   DokChDialog.js      форма заказа поставщику (kd_op=4)
 *   DocumentViewDialog.js просмотр без редактирования (fallback)
 */

/**
 * IMS2 — bootstrap / wiring only
 * Business logic lives in dedicated modules:
 *   state.js        — appState, uiElements
 *   auth.js         — login, logout, createAuthDialog
 *   shell.js        — main screen, menu, sections
 *   documents.js    — all-documents window, load, open, dispatch
 *   directory.js    — F9 reference directory menu
 *   orders.js       — F3 orders window
 *   keyboard.js     — global keyboard shortcuts
 *   NewDocumentDialog.js, DokPriDialog.js, DokRasDialog.js, …
 */

import { uiElements } from './state.js';
import { apiCall } from './api.js';

// Необработанные ошибки браузера → logs/error-*.log на бэкенде (см.
// server.php log_client_error). Фоново, без "режима записи" — цепочку
// действий оператора, предшествующих ошибке, восстанавливаем по
// logs/action-*.log (тот же timestamp/user_id).
function reportClientError(message, stack, context) {
  try {
    apiCall('log_client_error', {
      message: String(message).slice(0, 2000),
      stack: String(stack || '').slice(0, 4000),
      context: String(context || '').slice(0, 64),
      url: location.href,
    });
  } catch { /* логирование не должно ронять приложение */ }
}

window.addEventListener('error', (e) => {
  reportClientError(e.message, e.error?.stack, e.filename ? `${e.filename}:${e.lineno}` : '');
});
window.addEventListener('unhandledrejection', (e) => {
  const reason = e.reason;
  reportClientError(reason?.message || String(reason), reason?.stack, 'unhandledrejection');
});
import { createAuthDialog, login, logout, handleSessionExpired }          from './auth.js';
import { createMainScreen, createMenuScreen, showMainScreen,
         hideMainScreen, showMenuScreen, hideMenuScreen,
         showSection, refreshMenuAccess }                                                from './shell.js';
import { createAllDocumentsWindow, createDocumentWindow,
         showDocumentsWindow }                                        from './documents.js';
import { showDirectoryMenu, initReferenceMenu }                       from './directory.js';
import { showOrdersList }                                             from './orders.js';
import { ProjectsDialog }                                             from './ProjectsDialog.js';
import { setupKeyboard }                                              from './keyboard.js';
import { showToolsDialog }                                            from './ToolsDialog.js';
import { PosDialog }                                                  from './PosDialog.js';
import { ReportsDialog }                                              from './reports.js';
import { HistorySection }                                             from './HistorySection.js';
import { getVersion, getVersionSync }                                 from './version.js';
import { loadDictionary, setLanguage, getLanguage, trs }                   from './i18n.js';
import { setTranslator }                                                 from './UIKit/core/i18n.js';
import './helpSystem.js'; // F1 contextual help — side-effect only

// alert() — единственный способ узнать версию по скриншоту ошибки, когда
// пользователь на другой машине спорит "та или не та программа была
// прислана". Оборачиваем один раз здесь, а не в каждом вызове alert().
getVersion();
const nativeAlert = window.alert;
window.alert = (msg) => nativeAlert(`${msg}\n\n(build ${getVersionSync()})`);

// Окна, которые кешируются на всю страницу (POS, отчёты, проекты, история), хранят корзину, фильтры
// и данные предыдущего пользователя — при выходе/истечении сессии уничтожаем (аудит A3-09).
function resetSessionWindows() {
  for (const key of ['posDialog', 'reportsDialog', 'projectsDialog', 'historySection']) {
    const w = uiElements[key];
    (w?._dialog || w?.dialog || w?._dlg)?.destroy?.();
    uiElements[key] = null;
  }
}

async function init() {
  const app = document.getElementById('app');
  if (!app) { console.error('App container not found'); return; }
  app.style.cssText = 'width:100%;height:100%;display:flex;flex-direction:column;position:relative';

  // Словарь перевода — ДО построения любых диалогов (createAuthDialog ниже
  // строится один раз и дальше только .show()), иначе их trs()-тексты
  // навсегда останутся на базовом языке даже после смены языка (см.
  // i18n.js — язык выбирается кнопками на главном экране и применяется
  // через reload, а не через пересборку уже созданных диалогов).
  setLanguage(getLanguage());
  await loadDictionary();
  setTranslator(trs);   // строки самого UIKit (Apply, No results, Page N of M…) идут через тот же словарь

  // Auth dialog wires login callback
  uiElements.authDialog = createAuthDialog(
    (username, password) => login(username, password, async () => {
      await initReferenceMenu();
      await refreshMenuAccess();   // права загружены в login() — прячем запрещённые пункты меню
      showMenuScreen();
      // Панель нехватки остатков (eventMonitor) — иначе видна только после
      // первой обработки документа в этой сессии, а не сразу при входе.
      const { checkEvents } = await import('./eventMonitor.js');
      checkEvents();
    })
  );

  // Сервер ответил 401 вошедшему пользователю (сессия истекла) — назад на экран входа
  window.addEventListener('ims-session-expired',
    () => handleSessionExpired(() => { resetSessionWindows(); hideMenuScreen(); showMainScreen(); }));

  // Main (pre-login) screen
  uiElements.mainScreen = createMainScreen(() => uiElements.authDialog.show());

  // Menu screen wires all top-level actions
  uiElements.menuScreen = await createMenuScreen({
    logout:        () => logout(() => { resetSessionWindows(); hideMenuScreen(); showMainScreen(); }),
    showDocuments: showDocumentsWindow,
    showOrders:    showOrdersList,
    showDirectory: showDirectoryMenu,
    showSection: (id) => {
      if (id === 'tools')    return showToolsDialog();
      if (id === 'sale')     { (uiElements.posDialog     ??= new PosDialog()).show();     return; }
      if (id === 'reports')  { (uiElements.reportsDialog ??= new ReportsDialog()).show(); return; }
      if (id === 'projects') { (uiElements.projectsDialog ??= new ProjectsDialog()).show(); return; }
      if (id === 'history')  { (uiElements.historySection ??= new HistorySection()).show(); return; }
      showSection(id);
    },
  });

  // Document windows
  uiElements.allDocsWindow = createAllDocumentsWindow();
  uiElements.docWindow     = createDocumentWindow();

  // Global keyboard
  setupKeyboard();

  app.appendChild(uiElements.mainScreen.element);
  app.appendChild(uiElements.menuScreen.element);

  // Раньше здесь был "DEV: skip login" — showMenuScreen() сразу, минуя вход.
  // Теперь server.php реально требует токен на каждое действие (см.
  // [[roadmap_widen_audience_2026_07_12]], Этап 2) — без логина appState.user
  // пуст, токена нет, и первый же запрос (initReferenceMenu и т.д.) упадёт
  // с "Not authenticated". Обход логина больше не совместим с бэкендом.
  showMainScreen();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
