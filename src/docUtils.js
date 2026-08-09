/**
 * docUtils.js — общие утилиты для форм документов.
 * Используется в DokPriDialog, DokRasDialog, DokKasDialog, DokStoDialog, DokChDialog.
 */

import * as ui from './UIKit/index.js';
import { appState } from './state.js';

// POST к server.php — единственная точка входа для всех форм документов.
// Токен прикладывается автоматически (см. тот же приём в api.js) — server.php
// проверяет его для всех action, кроме login/verify_token.
export function apiPost(action, params) {
    const token = appState.user?.token;
    return fetch('server.php', {
        method:  'POST',
        headers: { 'Content-Type': 'application/json' },
        body:    JSON.stringify(token ? { action, token, ...params } : { action, ...params }),
    }).then(r => r.json());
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
