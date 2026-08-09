/**
 * i18n.js — перевод интерфейса IMS2.
 *
 * Источник переводов — таблица sprtr в БД (базовый ключ = английский текст,
 * до двух колонок перевода; нет перевода → используется базовый ключ).
 * Управление переводами — Tools → Translations (обычный ReferenceDialogDynamic/
 * EditDialog поверх sprtr, ничего специального писать не пришлось).
 *
 * НЕ путать с параметром `lg` в get_alldoc/sql_alldoc/PosDialog.js и т.п. —
 * тот означает РЫНОК сбыта (США/Китай — разные названия товаров, не перевод,
 * см. память lg_market_parameter), это независимый домен. Здесь `currentLg` —
 * язык интерфейса, из справочника sprtr, ничего общего с рыночным `lg`.
 *
 * НЕ пропускать через trs():
 *  - данные из БД (названия товаров, комментарии пользователей и т.п.);
 *  - идентификаторы/коды, которые не показываются пользователю напрямую.
 *
 * Словарь грузится ОДНИМ запросом (get_full_dictionary — не через обычный
 * постраничный get_reference_data_dynamic, нужны сразу все строки) и
 * кэшируется в памяти на всю сессию — как loadAccess() в access.js.
 * Содержит сразу обе колонки перевода, поэтому переключение языка после
 * загрузки не требует повторного похода в БД.
 *
 * Выбор языка делается ДО входа в систему — кнопками на главном экране
 * (shell.js:createLanguageSwitcher(), тот же паттерн, что переключатель темы
 * в theme.js). В отличие от темы (просто смена <link href>, применяется
 * мгновенно без пересборки DOM) текст внутри уже построенных диалогов сам
 * не обновится — поэтому смена языка перезагружает страницу
 * (localStorage → location.reload(), как уже делает тема), а не пытается
 * на лету перерисовывать открытые диалоги. app.js:init() читает сохранённый
 * язык и вызывает loadDictionary()+setLanguage() ДО создания диалогов —
 * все trs()-вызовы при первом построении уже отдают перевод.
 */

import { apiCall } from './api.js';

const STORAGE_KEY = 'ims2Lg';

export const LANGUAGES = [
  { id: 1, label: 'English' },
  { id: 2, label: 'Русский' },
  { id: 3, label: 'Français' },
];

let DICT = { 2: {}, 3: {} };
let currentLg = 1;
let loaded = false;

export function getLanguage() {
  const saved = parseInt(localStorage.getItem(STORAGE_KEY), 10);
  return LANGUAGES.some(l => l.id === saved) ? saved : 1;
}

// Один запрос на весь сеанс — таблица переводов не меняется на лету никем,
// кроме админа через Tools → Translations (следующий вход подхватит правки).
export async function loadDictionary() {
  if (loaded) return;
  try {
    const r = await apiCall('get_full_dictionary', {});
    const rows = r?.success ? r.data : [];
    DICT = { 2: {}, 3: {} };
    rows.forEach(row => {
      if (row.im_tr2) DICT[2][row.im_tr] = row.im_tr2;
      if (row.im_tr3) DICT[3][row.im_tr] = row.im_tr3;
    });
    loaded = true;
  } catch (e) {
    // Сеть недоступна/сервер лежит — интерфейс остаётся на базовом языке
    // (ключах), не блокируем вход из-за словаря.
    console.error('[i18n] loadDictionary failed:', e);
  }
}

export function setLanguage(lg) {
  currentLg = lg;
  localStorage.setItem(STORAGE_KEY, String(lg));
}

export function trs(key) {
  return DICT[currentLg]?.[key] ?? key;
}
