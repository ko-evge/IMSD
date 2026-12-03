/**
 * docUtils.js — общие утилиты для форм документов.
 * Используется в DokPriDialog, DokRasDialog, DokKasDialog, DokStoDialog, DokChDialog.
 */

import * as ui from './UIKit/index.js';
import { apiCall } from './api.js';

// POST к server.php — единственная точка входа для всех форм документов.
// Тонкая обёртка над apiCall (токен, таймаут, курсор «занято», разбор ошибок сервера, сигнал истёкшей
// сессии — всё там). Раньше здесь была своя копия без таймаута, и ответ не-JSON падал «Unexpected token <»
// (аудит A3-12). Ошибки не бросаются: возвращается { success:false, error }.
export function apiPost(action, params) {
    return apiCall(action, params);
}

// Сегодняшняя дата ГГГГ-ММ-ДД по ЛОКАЛЬНОМУ времени. new Date().toISOString() даёт UTC: в часовом
// поясе восточнее UTC после полуночи по местному получалась вчерашняя дата (продажа, новый
// документ, проверка скидки; аудит 2026-10-03, F-14).
export function localToday() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

// Форматирование числа: 0 и пустые значения → пустая строка.
export function fmtNum(v, dec = 2) {
    // Раньше был доп. спецкейс `v === '0.0000'` — гасил "0.0000" в пустую
    // строку, но не гасил 0 (число), '0', '0.00' и т.п.: одно и то же
    // нулевое значение отображалось по-разному в зависимости от того, в
    // каком именно строковом виде оно пришло из API (см. task_progress.md).
    // Убрано — теперь ноль всегда "0", независимо от исходного формата.
    if (v == null || v === '') return '';
    const n = parseFloat(v);
    if (isNaN(n)) return '';
    return n.toLocaleString('en-US', {
        minimumFractionDigits: 0,
        maximumFractionDigits: dec,
    });
}

// Панель кнопок документа (toolbar вверху формы).
// items: [{ label, onClick, title? }]
export function makeDocToolbar(items) {
    const bar = document.createElement('div');
    bar.className = 'doc-toolbar';
    items.forEach(({ label, onClick, title }) => {
        const btn = new ui.Button(label, onClick);
        btn.element.classList.add('doc-toolbar-btn');
        if (title) btn.element.title = title;
        bar.appendChild(btn.element);
    });
    return bar;
}

// Строка шапки документа: «Supplier: ООО Ромашка»
// Возвращает raw DOM — UIKit не имеет компонента label:value строки.
export function hrow(label, value) {
    const wrap = document.createElement('div');
    wrap.className = 'dpri-hrow';
    const lbl = document.createElement('span');
    lbl.className = 'dpri-hlabel';
    lbl.textContent = label + ':';
    const val = document.createElement('span');
    val.className = 'dpri-hvalue';
    val.textContent = value || '—';
    wrap.appendChild(lbl);
    wrap.appendChild(val);
    return wrap;
}


/** Экранирует текст для вставки в innerHTML: данные из БД (названия, имена) пользователь мог ввести с разметкой (аудит A2-02). */
export function esc(v) {
  return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}
