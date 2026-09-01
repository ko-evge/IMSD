/**
 * density.js — переключение плотности интерфейса (размер кнопок, шапки
 * диалогов) без перезагрузки страницы. Тот же паттерн, что theme.js:
 * выбор сохраняется в localStorage и подхватывается синхронным скриптом
 * в <head> index.html при следующем входе (без мигания дефолтной плотностью).
 */

const STORAGE_KEY = 'ims2Density';

export const DENSITIES = [
  { id: 'compact',     label: 'Compact' },
  { id: 'normal',      label: 'Normal' },
  { id: 'comfortable', label: 'Comfortable' },
];

export function getDensity() {
  return localStorage.getItem(STORAGE_KEY) || 'compact';
}

export function setDensity(id) {
  document.documentElement.classList.remove('density-normal', 'density-comfortable');
  if (id !== 'compact') document.documentElement.classList.add('density-' + id);
  localStorage.setItem(STORAGE_KEY, id);
}
