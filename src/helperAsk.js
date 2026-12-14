/**
 * helperAsk — окно «Спросить» (помощник, версия 1, выбросная).
 *
 * Почему отдельный модуль: помощник — экспериментальный слой, его можно
 * убрать целиком, не трогая справку (helpSystem.js). Контекст экрана собирает
 * вызывающий код (только факты: числа и флаги, без данных клиента); здесь —
 * только отправка на сервер помощника и показ ответа. Адрес сервера задаётся
 * в localStorage 'helperUrl' (по умолчанию локальный 127.0.0.1:8770).
 */
import * as ui from './UIKit/index.js';
import { trs } from './i18n.js';

const helperUrl = () => localStorage.getItem('helperUrl') || 'http://127.0.0.1:8770';

async function post(path, payload) {
  const r = await fetch(helperUrl() + path, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  if (!r.ok) throw new Error('HTTP ' + r.status);
  return r.json();
}

/** context: { screen: {dialog, ...}, facts: {...}, recent_actions?: [] } */
export function askHelper(context) {
  const dlg = new ui.Dialog(trs('Ask'));
  dlg.setWidth('460px');

  const body = document.createElement('div');
  body.style.cssText = 'display:flex;flex-direction:column;gap:10px;padding:12px';

  const q = document.createElement('textarea');
  q.rows = 3;
  q.placeholder = trs('Describe what is unclear');
  q.style.cssText = 'width:100%;resize:vertical;font:inherit;padding:8px 12px;box-sizing:border-box;border:1px solid var(--border-color);border-radius:var(--shape-area, 4px);background:var(--bg-input);color:var(--text-primary)';
  body.appendChild(q);

  const out = document.createElement('div');
  out.style.cssText = 'white-space:pre-wrap;line-height:1.5;font-size:13px;color:var(--text-primary);min-height:40px';
  body.appendChild(out);

  const fb = document.createElement('div');
  fb.style.cssText = 'display:none;gap:8px;align-items:center;font-size:12px;color:var(--text-muted)';
  body.appendChild(fb);

  dlg.setContent(body);

  let lastId = null;
  const send = async () => {
    const question = q.value.trim();
    if (!question) { q.focus(); return; }
    out.textContent = trs('Thinking…');
    fb.style.display = 'none';
    try {
      const res = await post('/ask', { question, lang: localStorage.getItem('lang') || 'ru', ...context });
      lastId = res.id;
      out.textContent = res.text;
      fb.style.display = 'flex';
    } catch (e) {
      out.textContent = trs('Helper is not available') + ' (' + e.message + ')';
    }
  };

  fb.appendChild(document.createTextNode(trs('Did it help?')));
  for (const [label, helped] of [[trs('Yes'), true], [trs('No'), false]]) {
    const b = new ui.Button(label, async () => {
      try { await post('/feedback', { id: lastId, helped }); } catch (_) { /* журнал необязателен */ }
      fb.textContent = trs('Thanks');
    });
    fb.appendChild(b.element);
  }

  const footer = dlg.getFooter();
  footer.innerHTML = '';
  const sendBtn = new ui.Button(trs('Send'), send);
  sendBtn.setType('primary');
  const closeBtn = new ui.Button(trs('Close'), () => dlg.hide());
  closeBtn.setFKey('Esc');
  footer.appendChild(sendBtn.element);
  footer.appendChild(closeBtn.element);

  document.body.appendChild(dlg.getDOMElement());
  dlg.show();
  q.focus();
}
