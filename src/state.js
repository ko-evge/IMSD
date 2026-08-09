/**
 * state.js — единственный источник истины для всего приложения.
 *
 * Намеренно не импортирует ничего из других модулей приложения —
 * это разрывает циклические зависимости: любой модуль может взять
 * appState/uiElements отсюда, не создавая круговых ссылок.
 */

// i18n.js — независимый leaf-модуль (ничего не импортирует), не нарушает
// правило выше про отсутствие импортов из других модулей приложения.
import { trs } from './i18n.js';

// Цвета приоритета документа. Хранятся прямо в ms_dok.color (hex-строка).
// "none" = белый = нет пометки. Остальные — визуальная расстановка приоритетов
// в общем списке документов (кто важнее, тому красный/оранжевый).
export const colorImportance = {
  'none':   { color: '#ffffff', label: trs('No Priority') },
  'low':    { color: '#51cf66', label: trs('Low Priority') },
  'normal': { color: '#ffd700', label: trs('Normal') },
  'high':   { color: '#ff9800', label: trs('High Priority') },
  'urgent': { color: '#ff4444', label: trs('Urgent') },
};

// Живое состояние сессии. Сбрасывается при logout.
export const appState = {
  user:             null,   // объект пользователя после login (содержит user_id, username)
  selectedDocument: null,   // документ, выбранный в гриде All Documents — нужен кнопкам Open/Delete
  documents:        [],     // кэш последнего get_alldoc — синхронизируется с гридом
  refData:          [],     // временный кэш справочника (legacy createSimpleReferenceDialog)
  activeSection:    'home', // текущий раздел меню — для подсветки активной кнопки
  breadcrumb:       [],     // путь навигации [{label, action}]
};

// Ссылки на DOM/UIKit объекты, создаются в init() и переиспользуются везде.
// Хранятся здесь, а не в замыканиях модулей, потому что несколько модулей
// должны обращаться к одним и тем же элементам (например, documents.js
// записывает docsGrid, а shell.js читает menuContent).
export const uiElements = {
  mainScreen:    null,  // экран до логина (градиентный фон + кнопка Access)
  menuScreen:    null,  // основной рабочий экран после логина
  menuContent:   null,  // область контента под панелью меню
  authDialog:    null,  // диалог ввода логина/пароля
  allDocsWindow: null,  // диалог "All Documents" с гридом
  docsGrid:      null,  // сам Grid внутри allDocsWindow (для setRows при refresh)
  docWindow:     null,  // заглушка — форма одного документа (пока не используется)
  docForm:       null,  // форма внутри docWindow (пока не используется)
};
