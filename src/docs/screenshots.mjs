import puppeteer from 'puppeteer';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const IMAGES_DIR = path.join(__dirname, 'images');
const BASE_URL = 'http://localhost:8000';
const sleep = ms => new Promise(r => setTimeout(r, ms));

async function shot(page, filename, w = 1100, h = 680) {
  await page.setViewport({ width: w, height: h });
  await sleep(500);
  await page.screenshot({ path: path.join(IMAGES_DIR, filename), clip: { x: 0, y: 0, width: w, height: h } });
  console.log('✓', filename);
}

async function clickButton(page, label) {
  const buttons = await page.$$('button');
  let match = null;
  for (const b of buttons) {
    const t = await b.evaluate(el => el.textContent.trim());
    const visible = await b.evaluate(el => el.offsetParent !== null);
    // Берём ПОСЛЕДНЮЮ подходящую видимую кнопку — при нескольких открытых
    // диалогах верхний (самый свежий) в DOM обычно идёт последним, и его
    // кнопки — то, что реально видит и может нажать пользователь.
    if (visible && t.includes(label)) match = b;
  }
  if (match) { await match.click(); return true; }
  return false;
}

async function login(page) {
  await page.goto(BASE_URL, { waitUntil: 'domcontentloaded', timeout: 10000 });
  await sleep(1200);
  await clickButton(page, 'Access');
  await sleep(800);
  const inputs = await page.$$('input');
  if (inputs.length >= 2) {
    await inputs[0].type('admin');
    await inputs[1].type('USR');
    await clickButton(page, 'Sign In');
    await sleep(1500);
  }
}

async function closeTopDialog(page) {
  // Не у всех диалогов есть "Close" в футере (некоторые — Save/Cancel).
  // ВАЖНО: искать "Close" и "Cancel" НАДО одним проходом, а не двумя
  // последовательными clickButton() — иначе при двух открытых диалогах
  // (напр. Tools-панель под маленьким Change Currency) поиск "Close"
  // находит "Close [Esc]" ПОД-лежащей Tools-панели (она тоже technically
  // visible — offsetParent!=null, хоть и перекрыта визуально) раньше, чем
  // успевает попробовать "Cancel" верхнего диалога — закрывается не тот
  // диалог (баг, найден 2026-07-31 на скриншотах Tools admin-инструментов).
  const buttons = await page.$$('button');
  let match = null;
  for (const b of buttons) {
    const t = await b.evaluate(el => el.textContent.trim());
    const visible = await b.evaluate(el => el.offsetParent !== null);
    if (visible && (t.includes('Close') || t === 'Cancel')) match = b;
  }
  if (match) { await match.click(); return true; }
  return false;
}

async function closeAll(page) {
  // Escape срабатывает только если диалог сам зарегистрировал fkeys — не
  // надёжно из скрипта. Кликаем по кнопке закрытия явно, пока диалоги есть.
  for (let i = 0; i < 10; i++) {
    const closed = await closeTopDialog(page);
    if (!closed) break;
    await sleep(350);
  }
  await sleep(300);
}

async function openDocForm(page, opText) {
  await closeAll(page);
  await clickButton(page, 'Documents');
  await sleep(600);
  await clickButton(page, 'New');
  await sleep(800);

  // Select operation from list
  const items = await page.$$('.ui-list-item');
  let found = false;
  for (const item of items) {
    const t = await item.evaluate(el => el.textContent.trim().toUpperCase());
    const v = await item.evaluate(el => el.offsetParent !== null);
    if (v && t.includes(opText.toUpperCase())) {
      await item.click();
      found = true;
      break;
    }
  }
  if (!found) { console.log(`  Operation "${opText}" not found`); return false; }
  await sleep(400);

  // Click Select button
  await clickButton(page, 'Select');
  await sleep(1000);

  // Now in New Document dialog — click Save to create and open
  await clickButton(page, 'Save');
  await sleep(1500);
  return true;
}

(async () => {
  const browser = await puppeteer.launch({
    executablePath: '/snap/bin/chromium',
    args: ['--no-sandbox', '--disable-setuid-sandbox'],
  });
  const page = await browser.newPage();
  page.on('console', m => { if (m.type() === 'error') console.log('ERR:', m.text()); });

  try {
    await login(page);
    console.log('App loaded, logged in');

    // ── Orders (F3) ──
    await closeAll(page);
    await clickButton(page, 'Orders');
    await sleep(800);
    await shot(page, 'orders_list.png');

    await clickButton(page, 'New');
    await sleep(700);
    await shot(page, 'orders_new.png');
    await clickButton(page, 'Close [Esc]');
    await sleep(600);

    // Select an order row with actual lines (index 2 has Requested > 0), then Open
    const rows = await page.$$('.ui-grid-row');
    if (rows.length) {
      await rows[Math.min(2, rows.length - 1)].click();
      await sleep(300);
      await clickButton(page, 'Open');
      await sleep(900);
      await shot(page, 'orders_detail.png');
    }
    await closeAll(page);

    // ── Reports (F5) ──
    await clickButton(page, 'Reports');
    await sleep(900);
    await shot(page, 'reports_main.png');
    await closeAll(page);

    // ── Point of Sale (F6) ──
    await clickButton(page, 'Point of Sale');
    await sleep(900);
    await shot(page, 'pos_main.png');
    await closeAll(page);

    // ── History (F7) ──
    await clickButton(page, 'History');
    await sleep(900);
    await shot(page, 'history_main.png');
    await closeAll(page);

    // ── Tools (F8) ──
    await clickButton(page, 'Tools');
    await sleep(800);
    await shot(page, 'tools_main.png');

    const tool = async (label, filename, extra) => {
      await clickButton(page, 'Tools');
      await sleep(500);
      const ok = await clickButton(page, label);
      if (!ok) { console.log(`  Tool "${label}" button not found`); return; }
      await sleep(800);
      if (extra) await extra();
      await shot(page, filename);
      await closeAll(page);
    };

    await tool('Location', 'tools_location.png');
    await tool('Products', 'tools_assembly.png');
    await tool('Price List', 'tools_pricelist.png');
    await tool('Discount', 'tools_discount.png');
    await tool('Rollback', 'tools_rollback.png');
    await tool('Special Operations', 'tools_special_ops.png');
    await tool('Events', 'tools_events.png');
    await tool('Query', 'tools_query.png');
    await tool('User Access', 'tools_user_access.png');
    await tool('Stock', 'tools_warehouse_stock.png');
    await tool('Report Designer', 'tools_report_designer.png');
    await tool('Translations', 'tools_translations.png');
    await tool('Change Currency', 'tools_change_currency.png');
    await tool('Change Date', 'tools_change_date.png');
    await tool('System', 'tools_system.png');
    await tool('Control', 'tools_control.png');

    await closeAll(page);

    // ── Directory (F9) ──
    await clickButton(page, 'Directory');
    await sleep(800);
    await shot(page, 'directory_menu.png');
    // Нативный <select> — открываем конкретный справочник напрямую через
    // page.select() (реальный клик по опции нативного попапа headless
    // Chromium не эмулирует стабильно), а не через UIKit-события.
    await page.select('[data-directory-picker] select', 'SPRPS');
    await sleep(1000);
    await shot(page, 'directory_reference.png');

    const refRows = await page.$$('.ui-grid-row');
    if (refRows.length) {
      await refRows[0].click();
      await sleep(300);
      await clickButton(page, 'Edit');
      await sleep(700);
      await shot(page, 'directory_edit.png');
    }
    await closeAll(page);

  } catch (e) {
    console.error('Fatal:', e.message);
    await page.screenshot({ path: path.join(IMAGES_DIR, 'debug_error.png') });
  }

  await browser.close();
  console.log('Done');
})();
