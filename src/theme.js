/**
 * theme.js — переключение CSS-темы UIKit без перезагрузки страницы.
 * Выбор сохраняется в localStorage и подхватывается синхронным скриптом
 * в <head> index.html при следующем входе (без мигания дефолтной темой).
 */

const STORAGE_KEY = 'ims2Theme';

export const THEMES = [
  { id: 'modern',    label: 'Modern' },
  { id: 'tabulator', label: 'Terminal' },
  { id: 'beige',     label: 'Warm' },
  { id: 'gruvbox',   label: 'Gruvbox' },
];

export function getTheme() {
  return localStorage.getItem(STORAGE_KEY) || 'modern';
}

export function setTheme(id) {
  const link = document.getElementById('theme-link');
  if (link) link.href = `UIKit/styles/${id}.css?v=87`;
  localStorage.setItem(STORAGE_KEY, id);
}
