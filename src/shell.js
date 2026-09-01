/**
 * shell.js — визуальная оболочка приложения.
 *
 * Отвечает за:
 *  - Экран до логина (градиент + кнопка Access)
 *  - Рабочий экран после логина (панель меню F1–F9 + breadcrumb + область контента)
 *  - Переключение видимости между экранами
 *  - Breadcrumb-навигацию
 *  - Подсветку активной кнопки меню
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
    logoutBtn.element.style.cssText = 'padding:5px 10px;background:rgba(255,255,255,0.3);color:white;border:none;border-radius:3px;cursor:pointer;margin-left:10px';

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

  const { acs } = await import('./access.js');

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

  menuButtons.forEach(btn => {
    if (!acs(btn.acsKey)) return;
    const b = new ui.Button(btn.label, btn.action);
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
  panel.element.appendChild(createThemeSwitcher());
  panel.element.appendChild(createDensitySwitcher());
  panel.element.appendChild(createLanguageSwitcher());

  return panel;
}

/** Переключатель темы на экране входа — выбор запоминается в localStorage
 *  и применяется сразу (без перезагрузки) и при следующих входах. */
function createThemeSwitcher() {
  const wrap = document.createElement('div');
  wrap.className = 'theme-switcher';

  const active = getTheme();
  THEMES.forEach(t => {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'theme-switcher-btn' + (t.id === active ? ' active' : '');
    btn.textContent = t.label;
    btn.title = trs('Switch to {name} theme').replace('{name}', t.label);
    btn.addEventListener('click', () => {
      setTheme(t.id);
      wrap.querySelectorAll('.theme-switcher-btn').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
    });
    wrap.appendChild(btn);
  });

  return wrap;
}

/** Переключатель плотности интерфейса (размер кнопок/шапки диалогов) на
 *  экране входа — тот же паттерн, что createThemeSwitcher() выше. Применяется
 *  сразу через CSS-класс на <html>, без перезагрузки. */
function createDensitySwitcher() {
  const wrap = document.createElement('div');
  wrap.className = 'theme-switcher density-switcher';

  const active = getDensity();
  DENSITIES.forEach(d => {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'theme-switcher-btn' + (d.id === active ? ' active' : '');
    btn.textContent = d.label;
    btn.title = trs('Switch to {name} density').replace('{name}', d.label);
    btn.addEventListener('click', () => {
      setDensity(d.id);
      wrap.querySelectorAll('.theme-switcher-btn').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
    });
    wrap.appendChild(btn);
  });

  return wrap;
}

/** Переключатель языка интерфейса на экране входа — тот же паттерн, что
 *  createThemeSwitcher() выше. В отличие от темы (мгновенная смена <link
 *  href>) текст уже построенных диалогов сам не обновится — поэтому клик
 *  перезагружает страницу; на следующей загрузке app.js:init() читает
 *  сохранённый язык и грузит словарь ДО построения диалогов логина/меню
 *  (см. i18n.js). Просто, без диалогов подтверждения — как и тема. */
function createLanguageSwitcher() {
  const wrap = document.createElement('div');
  wrap.className = 'theme-switcher lang-switcher';

  const active = getLanguage();
  LANGUAGES.forEach(l => {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'theme-switcher-btn' + (l.id === active ? ' active' : '');
    btn.textContent = l.label;
    btn.title = trs('Switch to {name}').replace('{name}', l.label);
    btn.addEventListener('click', () => {
      if (l.id === active) return;
      setLanguage(l.id);
      location.reload();
    });
    wrap.appendChild(btn);
  });

  return wrap;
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
    updateActiveButton(appState.activeSection);
    // Фокус на первую кнопку чтобы сразу работали F-клавиши с клавиатуры
    const firstBtn = document.querySelector('.menu-button-bar button');
    if (firstBtn) firstBtn.focus();
  }
}

export function hideMenuScreen() {
  if (uiElements.menuScreen) uiElements.menuScreen.element.style.display = 'none';
}

// ── Breadcrumb ───────────────────────────────────────────────────────────────

export function updateBreadcrumb() {
  const container = document.querySelector('.breadcrumb-path');
  if (!container) return;
  container.innerHTML = '';
  appState.breadcrumb.forEach((item, i) => {
    if (i > 0) {
      const sep = document.createElement('span');
      sep.className = 'breadcrumb-separator';
      sep.textContent = ' > ';
      container.appendChild(sep);
    }
    const link = new ui.Link(item.label, item.action);
    link.element.className = 'breadcrumb-link';
    container.appendChild(link.element);
  });
}

export function setBreadcrumb(items) {
  appState.breadcrumb = items;
  updateBreadcrumb();
}

// ── Секции меню ──────────────────────────────────────────────────────────────

export function updateActiveButton(sectionId) {
  // Подсвечивает кнопку чья метка совпадает с sectionId
  document.querySelectorAll('.menu-button-bar button').forEach(btn => {
    btn.classList.toggle('active', btn.textContent.toLowerCase().trim() === sectionId.toLowerCase());
  });
}

export function showHome() {
  appState.activeSection = 'home';
  updateActiveButton('home');
  setBreadcrumb([{ label: trs('Home'), action: showHome }]);
  // Очистить область контента — Home не показывает ничего специфичного
  if (uiElements.menuContent) uiElements.menuContent.innerHTML = '';
}

// Заглушка для секций, которые ещё не реализованы (Projects, Reports, Tools и т.д.)
export function showSection(sectionId) {
  appState.activeSection = sectionId;
  updateActiveButton(sectionId);
  const name = sectionId.charAt(0).toUpperCase() + sectionId.slice(1);
  setBreadcrumb([
    { label: trs('Home'), action: showHome },
    { label: name,   action: () => showSection(sectionId) },
  ]);
  if (uiElements.menuContent) {
    uiElements.menuContent.innerHTML = '';
    const stub = document.createElement('div');
    stub.style.cssText = 'padding:20px;color:var(--text-muted)';
    stub.textContent = trs('Section: {id}').replace('{id}', sectionId);
    uiElements.menuContent.appendChild(stub);
  }
}
