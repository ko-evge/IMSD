/**
 * shell.js — визуальная оболочка приложения.
 *
 * Отвечает за:
 *  - Экран до логина (градиент + кнопка Access)
 *  - Рабочий экран после логина (панель меню F1–F9 + область контента)
 *  - Переключение видимости между экранами
 *
 * Все действия кнопок меню приходят снаружи через объект actions —
 * это позволяет shell.js не знать о documents.js, directory.js и т.д.,
 * и не создавать циклических зависимостей.
 */

import * as ui from './UIKit/index.js';
import { appState, uiElements } from './state.js';
import { trs } from './i18n.js';
import { getVersion } from './version.js';
import { THEMES, getTheme, setTheme } from './theme.js';
import { DENSITIES, getDensity, setDensity } from './density.js';
import { SHAPES, getShape, setShape } from './shape.js';
import { LANGUAGES, getLanguage, setLanguage } from './i18n.js';
import { apiCall } from './api.js';

// Один запрос на весь сеанс — DB не меняется на лету, не нужно спрашивать
// сервер повторно на каждом экране, где нужен бейдж.
let dbInfoPromise = null;
function getDbInfo() {
    if (!dbInfoPromise) {
        dbInfoPromise = apiCall('get_db_info').then(r => r?.data ?? null).catch(() => null);
    }
    return dbInfoPromise;
}

// actions: { logout, showDocuments, showOrders, showDirectory, showSection, showHome }
export async function createMenuScreen(actions) {
  const container = document.createElement('div');
  container.id = 'menuScreen';
  container.className = 'menu-screen';
  container.style.cssText = 'display:none;flex-direction:column;height:100%';

  const buttonsPanel = new ui.Panel('IMS2 — Warehouse Management');
  buttonsPanel.element.className = 'menu-buttons-panel';

  // Шапка панели: заголовок слева, имя пользователя + кнопка Logout справа
  const buttonsHeader = buttonsPanel.getHeader();
  if (buttonsHeader) {
    buttonsHeader.classList.add('menu-buttons-header');
    const headerFlex = document.createElement('div');
    headerFlex.style.cssText = 'display:flex;justify-content:space-between;align-items:center;width:100%';

    const logo = document.createElement('img');
    logo.src = 'logo.png';
    logo.alt = 'IMS2';
    logo.style.cssText = 'width:48px;height:48px;margin-right:12px;object-fit:contain';
    headerFlex.appendChild(logo);

    const titleEl = buttonsHeader.querySelector('.ui-panel-title');
    if (titleEl) {
      titleEl.style.cursor = 'help';
      titleEl.title = trs('Click for help');
      titleEl.addEventListener('click', () => import('./helpSystem.js').then(m => m.showHelp('Menu')));
      headerFlex.appendChild(titleEl);
    }

    const userDiv = document.createElement('div');
    userDiv.style.cssText = 'display:flex;gap:15px;align-items:center';

    // #currentUser обновляется в auth.js после успешного login
    const userText = document.createElement('span');
    userText.id = 'currentUser';
    userText.style.cssText = 'color:white;font-size:12px';
    userText.textContent = trs('User: —');

    const logoutBtn = new ui.Button(trs('Logout'), actions.logout);
    logoutBtn.element.classList.add('menu-logout-btn');

    const versionText = document.createElement('span');
    versionText.id = 'versionBadge';
    versionText.style.cssText = 'color:rgba(255,255,255,0.6);font-size:11px;font-family:monospace';
    getVersion().then(v => { versionText.textContent = trs('build {v}').replace('{v}', v); });

    const dbText = document.createElement('span');
    dbText.id = 'dbBadge';
    dbText.style.cssText = 'color:rgba(255,255,255,0.6);font-size:11px;font-family:monospace';
    getDbInfo().then(info => { if (info?.label) dbText.textContent = trs('db: {label}').replace('{label}', info.label); });

    userDiv.appendChild(dbText);
    userDiv.appendChild(versionText);
    userDiv.appendChild(userText);
    userDiv.appendChild(logoutBtn.element);
    headerFlex.appendChild(userDiv);
    buttonsPanel.setHeaderContent(headerFlex);
  }

  // Кнопки меню F1–F9. Порядок важен — совпадает с индексами в keyboard.js
  const menuButtonsContainer = document.createElement('div');
  menuButtonsContainer.className = 'menu-button-bar';


  const menuButtons = [
    // trs('key') — заготовка под перевод интерфейса (см. i18n.js), пока
    // просто возвращает ключ. Здесь ключ = сам английский лейбл, чтобы
    // ничего не меняя в поведении, при заполнении словаря нужно будет
    // только добавить DICT[lg]['Home'] = '...', без правок этого файла.
    { label: trs('Documents'),     action: actions.showDocuments,                fKey: 'F2', acsKey: 'menu.F2_documents' },
    { label: trs('Orders'),        action: actions.showOrders,                   fKey: 'F3', acsKey: 'menu.F3_orders' },
    { label: trs('Projects'),      action: () => actions.showSection('projects'),fKey: 'F4', acsKey: 'menu.F4_projects' },
    { label: trs('Reports'),       action: () => actions.showSection('reports'), fKey: 'F5', acsKey: 'menu.F5_reports' },
    { label: trs('Point of Sale'), action: () => actions.showSection('sale'),    fKey: 'F6', acsKey: 'menu.F6_pos' },
    { label: trs('History'),       action: () => actions.showSection('history'), fKey: 'F7', acsKey: 'menu.F7_history' },
    { label: trs('Tools'),         action: () => actions.showSection('tools'),   fKey: 'F8', acsKey: 'menu.F8_tools' },
    { label: trs('Directory'),     action: actions.showDirectory,                fKey: 'F9', acsKey: 'menu.F9_directory' },
  ];

  // Создаём ВСЕ кнопки и прячем недоступные через refreshMenuAccess(): меню строится в init() ДО
  // входа, когда права ещё не загружены (acs() тогда пропускает всё), поэтому прежнее
  // «не создавать кнопку, если acs() запретил» никогда не срабатывало (аудит 2026-10-03, U-03).
  menuButtons.forEach(btn => {
    const b = new ui.Button(btn.label, btn.action);
    b.element.dataset.acs = btn.acsKey;
    if (btn.fKey) {
      b.setFKey(btn.fKey);
      // Атрибут для keyboard.js — искать кнопку по F-key напрямую, не по
      // позиции в списке. Позиция ломается, если acs() выше скрыл кнопку
      // для роли без прав: следующие кнопки сдвигаются, а F-клавиши — нет.
      b.element.dataset.fkey = btn.fKey;
    }
    b.element.classList.add('menu-button');
    menuButtonsContainer.appendChild(b.element);
  });

  buttonsPanel.insertBeforeContent(menuButtonsContainer);

  // menuContent — область под панелью, куда рендерятся секции (Projects, Reports и т.д.)
  // Обернуть контент в flex-контейнер с панелью событий слева
  const mainArea = document.createElement('div');
  mainArea.style.cssText = 'display:flex;flex:1;min-height:0';

  const { createEventPanel } = await import('./eventMonitor.js');
  const eventPanel = createEventPanel();
  mainArea.appendChild(eventPanel);

  const contentWrap = document.createElement('div');
  contentWrap.style.cssText = 'flex:1;overflow:auto';
  mainArea.appendChild(contentWrap);

  uiElements.menuContent = contentWrap;
  buttonsPanel.appendToBody(mainArea);
  container.appendChild(buttonsPanel.element);

  return { element: container };
}

/** Спрятать кнопки меню, запрещённые текущему пользователю. Вызывать после loadAccess(). */
export async function refreshMenuAccess() {
  const { acs } = await import('./access.js');
  document.querySelectorAll('.menu-button-bar button[data-acs]').forEach(b => {
    b.style.display = acs(b.dataset.acs) ? '' : 'none';
  });
}

export function createMainScreen(onAccess) {
  const panel = new ui.Panel();
  panel.element.id = 'mainScreen';
  panel.element.className = 'main-screen';

  const content = document.createElement('div');
  content.className = 'main-screen-content';

  const logo = document.createElement('div');
  logo.className = 'main-screen-logo';
  const logoImg = document.createElement('img');
  logoImg.src = 'logo.png';
  logoImg.alt = 'IMS2';
  logo.appendChild(logoImg);

  const title = new ui.Label(trs('Warehouse Management'));
  title.element.className = 'main-screen-title';

  const subtitle = new ui.Label(trs('Inventory & Operations System'));
  subtitle.element.className = 'main-screen-subtitle';

  const accessBtn = new ui.Button(trs('Access'), onAccess);
  accessBtn.element.classList.add('main-screen-access-btn');

  content.append(logo, title.element, subtitle.element, accessBtn.element);
  panel.setContent(content);

  const versionBadge = document.createElement('div');
  versionBadge.id = 'versionBadge';
  versionBadge.style.cssText = 'position:absolute;bottom:8px;right:12px;color:rgba(255,255,255,0.6);font-size:11px;font-family:monospace';
  getVersion().then(v => { versionBadge.textContent = trs('build {v}').replace('{v}', v); });

  // DB-бейдж — на каком именно инстансе БД сейчас сидим (ims/ims_demo/
  // SQLite-файл десктоп-сборки), чтобы не путать боевые и демо-данные.
  const dbBadge = document.createElement('div');
  dbBadge.id = 'dbBadge';
  dbBadge.style.cssText = 'position:absolute;bottom:8px;left:12px;color:rgba(255,255,255,0.6);font-size:11px;font-family:monospace';
  getDbInfo().then(info => { if (info?.label) dbBadge.textContent = trs('db: {label}').replace('{label}', info.label); });

  panel.element.style.position = 'relative';
  panel.element.appendChild(versionBadge);
  panel.element.appendChild(dbBadge);
  // Язык/тема/плотность/форма — одна кнопка вместо четырёх рядов кнопок на экране входа
  // (2026-12-03): сами переключатели живут в окне настроек.
  const settingsBtn = new ui.Button('⚙ ' + trs('Settings'), showSettingsDialog);
  settingsBtn.element.classList.add('main-screen-settings-btn');
  settingsBtn.element.title = trs('Language, theme, density, shape');
  panel.element.appendChild(settingsBtn.element);

  return panel;
}

/** Строка окна настроек: подпись + группа кнопок-вариантов. Кнопки — ui.Button;
 *  выбранная помечается .active. onPick(item) вызывается по клику; вернуть false —
 *  выбор не принят (ничего не подсвечиваем). */
function createSettingsRow(label, items, activeId, titleTpl, onPick) {
  const row = document.createElement('div');
  row.className = 'settings-row';

  const caption = document.createElement('div');
  caption.className = 'settings-row-label';
  caption.textContent = label;

  const group = document.createElement('div');
  group.className = 'settings-row-options';
  items.forEach(item => {
    const btn = new ui.Button(item.label, () => {
      if (!onPick(item)) return;
      group.querySelectorAll('.settings-option').forEach(b => b.classList.remove('active'));
      btn.element.classList.add('active');
    });
    btn.element.classList.add('settings-option');
    if (item.id === activeId) btn.element.classList.add('active');
    btn.element.title = trs(titleTpl).replace('{name}', item.label);
    group.appendChild(btn.element);
  });

  row.append(caption, group);
  return row;
}

/** Окно настроек интерфейса (экран входа). Тема, плотность и форма применяются сразу
 *  и запоминаются в localStorage; язык перезагружает страницу — текст уже построенных
 *  диалогов сам не обновится, а app.js:init() грузит словарь до построения экрана. */
function showSettingsDialog() {
  const dlg = new ui.Dialog(trs('[604] Settings'));
  ui.Dialog.autoDestroy(dlg);

  const body = document.createElement('div');
  body.className = 'settings-dialog-body';

  const lang = getLanguage();
  body.append(
    createSettingsRow(trs('Language'), LANGUAGES, lang, 'Switch to {name}', l => {
      if (l.id === lang) return false;
      setLanguage(l.id);
      location.reload();
      return true;
    }),
    createSettingsRow(trs('Theme'), THEMES, getTheme(), 'Switch to {name} theme', t => { setTheme(t.id); return true; }),
    createSettingsRow(trs('Density'), DENSITIES, getDensity(), 'Switch to {name} density', d => { setDensity(d.id); return true; }),
    createSettingsRow(trs('Shape'), SHAPES, getShape(), 'Switch to {name} shape', sh => { setShape(sh.id); return true; }),
  );
  dlg.setContent(body);

  const closeBtn = new ui.Button(trs('Close'), () => dlg.close());
  closeBtn.setType('primary');
  dlg.getFooter().appendChild(closeBtn.element);
  dlg.setFKeys({ Escape: () => dlg.close() });
  dlg.show();
}

// ── Переключение видимости ───────────────────────────────────────────────────
// Два экрана живут одновременно в DOM — переключаем display, не удаляем.

export function showMainScreen() {
  if (uiElements.mainScreen) uiElements.mainScreen.element.style.display = 'flex';
  if (uiElements.menuScreen) uiElements.menuScreen.element.style.display = 'none';
}

export function hideMainScreen() {
  if (uiElements.mainScreen) uiElements.mainScreen.element.style.display = 'none';
}

export function showMenuScreen() {
  if (uiElements.mainScreen) uiElements.mainScreen.element.style.display = 'none';
  if (uiElements.menuScreen) {
    // !important нужен — UIKit Panel иногда выставляет display через style attribute
    uiElements.menuScreen.element.style.setProperty('display', 'flex', 'important');
    // Фокус на первую кнопку чтобы сразу работали F-клавиши с клавиатуры
    const firstBtn = document.querySelector('.menu-button-bar button');
    if (firstBtn) firstBtn.focus();
  }
}

export function hideMenuScreen() {
  if (uiElements.menuScreen) uiElements.menuScreen.element.style.display = 'none';
}

// ── Секции меню ──────────────────────────────────────────────────────────────
// Breadcrumb и подсветка активной кнопки удалены (аудит 2026-10-06): контейнера .breadcrumb-path
// в DOM нет, подсветка сравнивала подпись кнопки с id секции и никогда не совпадала.

export function showHome() {
  appState.activeSection = 'home';
  // Очистить область контента — Home не показывает ничего специфичного
  if (uiElements.menuContent) uiElements.menuContent.innerHTML = '';
}

// Заглушка для секций, которые ещё не реализованы (Projects, Reports, Tools и т.д.)
export function showSection(sectionId) {
  appState.activeSection = sectionId;
  if (uiElements.menuContent) {
    uiElements.menuContent.innerHTML = '';
    const stub = document.createElement('div');
    stub.style.cssText = 'padding:20px;color:var(--text-muted)';
    stub.textContent = trs('Section: {id}').replace('{id}', sectionId);
    uiElements.menuContent.appendChild(stub);
  }
}
