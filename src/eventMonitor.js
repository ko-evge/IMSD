/**
 * eventMonitor.js — мониторинг событий на главном экране.
 *
 * Панель слева от основного контента. Показывает открытые алерты "остаток
 * ниже нормы" (только это, см. фильтр в checkEvents).
 *
 * Только для чтения — нет кнопки "убрать": закрыть сообщение может только
 * более компетентный пользователь через справочник правил (Tools → Events →
 * Rules → Close), см. close_event_rule(). Само сообщение закрывается
 * автоматически, если остаток снова поднялся выше порога (см. obr_event()
 * в database/locations_events.php) — считается ложным, раз проблема ушла.
 */

import { apiCall } from './api.js';
import { trs } from './i18n.js';
import { localToday, esc } from './docUtils.js';

let _panel = null;
let _alerts = [];

/**
 * Создать панель событий. Возвращает DOM-элемент.
 */
export function createEventPanel() {
  _panel = document.createElement('div');
  _panel.id = 'event-panel';
  _panel.style.cssText =
    'width:0;overflow:hidden;transition:width 0.2s;background:#fff8f0;' +
    'border-right:2px solid #f0d0a0;flex-shrink:0;overflow-y:auto;font-size:12px';
  return _panel;
}

/**
 * Проверить события и обновить панель.
 * Вызывается: после логина, после обработки документа.
 */
export async function checkEvents() {
  try {
    // Запустить проверку правил
    await apiCall('obr_event', { date: localToday() });

    // Загрузить открытые события — только "остаток ниже нормы" (kd_im+kl_op
    // заданы у правила, см. obr_event в database/locations_events.php). Прочие
    // типы сюда не выводим — по требованию: панель только про нехватку
    // остатков, не про все события. pr_ev: 2/3 = Orders (F3, позиция/заказ
    // закрыты, см. fulfill_order_line в database/orders.php), 4/5 = Projects
    // (F4, аналогично, см. fulfill_project_line в database/projects.php) —
    // оба видны в полном журнале (Tools → Events), просто не всплывают здесь.
    const r = await apiCall('get_event_log', { st_ev: 0 });
    const HIDDEN_PR_EV = [2, 3, 4, 5];
    _alerts = r.success ? (r.data || []).filter(a => parseFloat(a.kl_op) > 0 && !HIDDEN_PR_EV.includes(Number(a.pr_ev))) : [];
    _render();
  } catch (e) {
    console.warn('Event check failed:', e.message);
  }
}

function _render() {
  if (!_panel) return;

  if (_alerts.length === 0) {
    _panel.style.width = '0';
    _panel.innerHTML = '';
    return;
  }

  _panel.style.width = '260px';
  _panel.innerHTML = '';

  const header = document.createElement('div');
  header.style.cssText =
    'padding:8px 10px;background:#f5deb3;font-weight:bold;font-size:13px;' +
    'border-bottom:1px solid #e0c090;display:flex;justify-content:space-between;align-items:center';
  header.textContent = `⚠ ${trs('Alerts')} (${_alerts.length})`;
  _panel.appendChild(header);

  _alerts.forEach(alert => {
    const item = document.createElement('div');
    item.style.cssText =
      'padding:8px 10px;border-bottom:1px solid #f0e0c0;display:flex;gap:6px;align-items:flex-start';

    const text = document.createElement('div');
    text.style.cssText = 'flex:1;line-height:1.4';

    // Панель только про нехватку остатков (см. фильтр в checkEvents) — здесь
    // всегда kd_im+kl_op заданы, ветвить по типу события не нужно.
    const title = alert.nm_im || 'Event';
    const detail = [`Stock: ${parseFloat(alert.kl_ev).toFixed(0)} / min: ${parseFloat(alert.kl_op).toFixed(0)}`];
    if (alert.ps_name) detail.push(alert.ps_name);
    if (alert.dt_ev) detail.push(alert.dt_ev);

    text.innerHTML = `<b>${esc(title)}</b><br><span style="color:#888">${esc(detail.join(' · '))}</span>`;

    item.appendChild(text);
    _panel.appendChild(item);
  });
}
