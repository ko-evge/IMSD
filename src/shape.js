/**
 * shape.js — форма контролов (скругление кнопок, табов, полей, окон) без
 * перезагрузки страницы. Тот же паттерн, что theme.js/density.js: выбор
 * хранится в localStorage и применяется синхронно из theme-init.js (без
 * мигания). Форма — отдельная ось от темы: темы задают цвета, а скругление
 * пользователь выбирает сам поверх любой темы (2026-12-03).
 *
 * square  — без класса на <html>: остаются скругления самой темы и табы-«папки»;
 * rounded — html.shape-rounded; pill — html.shape-pill (по умолчанию).
 * Значения радиусов — в app.css, раздел «ФОРМА КОНТРОЛОВ».
 */

const STORAGE_KEY = 'ims2Shape';

export const SHAPES = [
  { id: 'square',  label: 'Square' },
  { id: 'rounded', label: 'Rounded' },
  { id: 'pill',    label: 'Round' },
];

export function getShape() {
  return localStorage.getItem(STORAGE_KEY) || 'pill';
}

export function setShape(id) {
  document.documentElement.classList.remove('shape-rounded', 'shape-pill');
  if (id !== 'square') document.documentElement.classList.add('shape-' + id);
  localStorage.setItem(STORAGE_KEY, id);
}
