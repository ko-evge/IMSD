/**
 * ToolsDialog — хаб меню Tools (F8).
 *
 * Единая точка входа `showToolsDialog()` строит список служебных инструментов и
 * диспетчеризует к их диалогам (Rollback, ReportManager, Assembly/BOM, Warehouse,
 * EventLog, справочники через ReferenceDialogDynamic, смена курса валют и др.).
 * Доступность пунктов фильтруется правами: acsTool()/isAdmin() из access.js.
 */
import * as ui from './UIKit/index.js';
import { appState } from './state.js';
import { openReport } from './api.js';
import { showRollbackDialog } from './RollbackDialog.js';
import { showSpecialOpsDialog } from './SpecialOpsDialog.js';
import { showLocationManagerDialog } from './LocationManagerDialog.js';
import { showTranslationsDialog } from './TranslationsDialog.js';
import { ReportManagerDialog } from './ReportManagerDialog.js';
import { AssemblyDialog } from './AssemblyDialog.js';
import { WarehouseDialog } from './WarehouseDialog.js';
import { EventLogDialog } from './EventLogDialog.js';
import { LogViewerDialog } from './LogViewerDialog.js';
import { PriceListDialog } from './PriceListDialog.js';
import { DiscountDialog } from './DiscountDialog.js';
import { addHelpButton } from './helpSystem.js';
import { apiPost } from './docUtils.js';
import { acsTool, isAdmin } from './access.js';
import { trs } from './i18n.js';

function openRef(table, title) {
    import('./ReferenceDialogDynamic.js').then(({ ReferenceDialogDynamic }) => {
        new ReferenceDialogDynamic(table, title, table).show();
    });
}

function changeCurrency() {
    const dlg = new ui.Dialog(trs('Change Currency Rate'));
    dlg.setWidth('350px');
    const body = document.createElement('div');
    body.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:12px';

    const lbl = new ui.Label(trs('Exchange rate (local / USD):'));
    const inp = new ui.Input('number', 'Rate');

    apiPost('get_sprarm', {}).then(r => {
        if (r.success && r.data) inp.setValue(String(r.data.kr_dol || 1));
    }).catch(() => {});

    body.appendChild(lbl.element);
    body.appendChild(inp.element);
    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Save'), async () => {
        const val = parseFloat(inp.getValue()) || 1;
        const r = await apiPost('update_sprarm', { kr_dol: val });
        if (r.success) { ui.Dialog.alert(trs('Currency'), trs('Rate updated: {val}').replace('{val}', val)); dlg.hide(); }
        else ui.Dialog.alert(trs('Error'), r.error || trs('Failed'));
    }).element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
}

function changeDate() {
    const dlg = new ui.Dialog(trs('Close Period'));
    dlg.setWidth('350px');
    const body = document.createElement('div');
    body.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:12px';

    const lbl = new ui.Label(trs('Close period up to date (documents before this date cannot be modified):'));
    lbl.element.style.cssText = 'font-size:12px;color:var(--text-secondary)';
    const dp = new ui.DatePicker('Select date');

    apiPost('get_sprarm', {}).then(r => {
        if (r.success && r.data?.dt_zk) dp.setValue(r.data.dt_zk);
    }).catch(() => {});

    body.appendChild(lbl.element);
    body.appendChild(dp.element);
    dlg.setContent(body);

    const footer = dlg.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Save'), async () => {
        const val = dp.getValue();
        if (!val) { ui.Dialog.alert(trs('Error'), trs('Select a date')); return; }
        ui.Dialog.confirm(trs('Close period up to {date}?\nDocuments before this date will be locked.').replace('{date}', val), async () => {
            const r = await apiPost('update_sprarm', { dt_zk: val });
            if (r.success) { ui.Dialog.alert(trs('Period'), trs('Period closed up to: {date}').replace('{date}', val)); dlg.hide(); }
            else ui.Dialog.alert(trs('Error'), r.error || trs('Failed'));
        });
    }).element);
    footer.appendChild(new ui.Button(trs('Cancel'), () => dlg.hide()).element);
    dlg.show();
}

// Control (Tools → Control) — точки контроля документа: настраиваемые
// проверки (sprctl → database/control_hooks.php), выполняются перед
// process_expenditure_doc и могут запретить обработку документа с текстом
// ошибки. Здесь — только просмотр зарегистрированных правил (какие активны
// и на какой тип документа), включение/выключение делается в БД напрямую —
// это демонстрация возможности расширения программы под конкретного
// клиента точечными модулями, не полноценный редактор правил.
function showControlHooksDialog() {
    const dlg = new ui.Dialog(trs('[402] Control — Document Validation Rules'));
    dlg.setWidth('520px');
    const body = document.createElement('div');
    body.style.cssText = 'padding:16px';

    const note = new ui.Label(trs(
        'Rules registered here run BEFORE a document is processed and can block it ' +
        '(return an error) — e.g. "No sale below cost" below. This is the extension ' +
        'point for customer-specific business rules without changing core code.'
    ));
    note.element.style.cssText = 'font-size:12px;color:var(--text-muted);display:block;margin-bottom:12px';
    body.appendChild(note.element);

    const grid = new ui.Grid();
    grid.setProperty('filterable', false);
    grid.setProperty('sortable', false);
    grid.setProperty('hideToolbar', true);
    grid.setHeaders([
        { key: 'kd_op',   label: trs('Doc Type'), nowrap: true },
        { key: 'im_ctl',  label: trs('Rule') },
        { key: 'fn_name', label: trs('Function') },
        { key: 'pr_akt',  label: trs('Active'), nowrap: true },
    ]);
    grid.element.style.cssText = 'height:220px;';
    body.appendChild(grid.element);

    apiPost('get_control_hooks', {}).then(r => {
        const rows = (r.success ? r.data : []).map(row => ({
            ...row, pr_akt: Number(row.pr_akt) ? trs('Yes') : trs('No'),
        }));
        grid.setRows(rows);
    }).catch(() => {});

    dlg.setContent(body);
    const footer = dlg.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Close'), () => dlg.hide()).element);
    dlg.show();
}

function systemSettings() {
    const dlg = new ui.Dialog(trs('[410] System Settings'));
    dlg.setWidth('450px');
    const body = document.createElement('div');
    body.style.cssText = 'padding:16px;display:flex;flex-direction:column;gap:10px';

    const fields = {};
    const mkField = (label, key, type = 'text') => {
        const row = document.createElement('div');
        row.style.cssText = 'display:flex;align-items:center;gap:8px';
        const lbl = new ui.Label(trs(label));
        lbl.element.style.cssText = 'width:160px;font-size:13px;color:var(--text-secondary);flex-shrink:0';
        const inp = new ui.Input(type, '');
        row.appendChild(lbl.element);
        row.appendChild(inp.element);
        body.appendChild(row);
        fields[key] = inp;
    };

    mkField(trs('Company Code (kd_ps)'), 'kd_ps', 'number');
    mkField(trs('Exchange Rate'), 'kr_dol', 'number');
    mkField(trs('Close Period Date'), 'dt_zk', 'date');
    // Операция, которую POS проставляет в ms_dok.pr_ch при продаже (pos_sell_items) —
    // код операции из sprchk (Tools → Operations), напр. 50 = SALES. Без этого
    // движок налогов (calculate_document_taxes) не может применить переопределение
    // налога на уровне операции для POS-продаж, только по товарной группе.
    mkField(trs('Default Sale Operation (pr_ch)'), 'kd_pos', 'number');

    apiPost('get_sprarm', {}).then(r => {
        if (r.success && r.data) {
            if (fields.kd_ps) fields.kd_ps.setValue(String(r.data.kd_ps || ''));
            if (fields.kr_dol) fields.kr_dol.setValue(String(r.data.kr_dol || ''));
            if (fields.dt_zk) fields.dt_zk.setValue(r.data.dt_zk || '');
            if (fields.kd_pos) fields.kd_pos.setValue(String(r.data.kd_pos || ''));
        }
    }).catch(() => {});

    dlg.setContent(body);
    const footer = dlg.getFooter();
    footer.innerHTML = '';
    footer.appendChild(new ui.Button(trs('Save'), async () => {
        const data = {};
        for (const [k, inp] of Object.entries(fields)) data[k] = inp.getValue();
        const r = await apiPost('update_sprarm', data);
        if (r.success) { ui.Dialog.alert(trs('System'), trs('Settings saved')); dlg.hide(); }
        else ui.Dialog.alert(trs('Error'), r.error || trs('Failed'));
    }).element);
    footer.appendChild(new ui.Button(trs('Close'), () => dlg.hide()).element);
    dlg.show();
}

// label, onClick, acsKey, desc — desc — краткое объяснение "что делает эта
// кнопка", выводится и в строку-пояснение под панелью (наведение/фокус), и
// в нативный title (см. showToolsDialog). Интерфейс полностью на английском —
// второй колонки с русским переводом названия здесь больше нет.
const BUTTONS = [
    ['Inventory',       () => new WarehouseDialog().show(),        'inventory',       'Take a full physical stock count and reconcile it against system quantities.'],
    ['Stock',           () => new WarehouseDialog().show(),        'stock',           'View current on-hand quantities across all warehouses.'],
    // Резервирование сознательно не раскрываем как generic-редактор сырой
    // таблицы ms_res: полноценный инструмент со своей бизнес-логикой делаем
    // только под конкретный запрос заказчика (см. память reservation_tools_backlog).
    ['Reserve',         () => ui.Dialog.alert(trs('Reservations'), trs('Available by request only')), 'reserve', 'Reserve stock for a customer/order ahead of shipment. Built on customer request only.'],
    // Location реализован — карта ячеек стабильна (создаётся/правится редко),
    // количество не ведём (это дело ms_skl), только что где лежит.
    ['Location',        showLocationManagerDialog,                 'location', 'Manage the warehouse cell grid and what item is stored in each cell — add/remove cells, assign or clear item. Quantities are tracked by stock, not here.'],
    // sprim — на нём держатся все связи по операциям (ms_opr.kd_im и т.д.),
    // отсюда особый статус: ограниченный доступ (admin) и запрет физического
    // удаления (ReferenceDialogDynamic и так только помечает pr_dl=1 для
    // всех справочников — здесь это особенно критично, а не просто общее
    // поведение). Название по sysfl.im_fl ("DIRECTORY OF NAME OF GOODS"),
    // не "Products" — так и назывался в старой системе.
    ['Name of Goods',   () => openRef('sprim', 'Name of Goods'),   'goods',           'Master list of every item/product name used across all operations. Admin-only — edits affect the whole system.'],
    ['Price List',      () => new PriceListDialog().show(),        'price_list',      'Set and manage selling prices per item, optionally per customer or price group.'],
    ['Change Currency', changeCurrency,                            'currency',        'Update the exchange rate used to convert amounts between the local currency and USD.'],
    ['Rollback',        showRollbackDialog,                        'rollback',        'Reverse a previously posted document, restoring the stock/cash state from before it was processed.'],
    ['Special Operations', showSpecialOpsDialog,                   'special_ops',     'Directly fix a document\'s number/date without a full rollback — for header typos only, blocked if it would break stock chronology anywhere down the chain. Operation type cannot be changed.'],
    ['Change Date',     changeDate,                                'close_period',    'Lock all documents up to a chosen date so they can no longer be edited or deleted.'],
    ['Operations',      () => openRef('sprchk', 'Operations'),     'operations',      'Manage the list of operation types used to classify documents.'],
    ['Contracts',       () => openRef('sprdg', 'Contracts'),       'contracts',       'Manage contract records linked to companies.'],
    ['Description',     () => openRef('sprops', 'Descriptions'),   'description',     'Manage reusable text templates for document descriptions.'],
    ['Products',        () => new AssemblyDialog().show(),          'assemblies',      'Build and edit product assemblies (BOM) — which components make up a manufactured item.'],
    ['Discount',        () => new DiscountDialog().show(),         'discount',        'Manage discount rules applied to sales.'],
    ['Control',         showControlHooksDialog,                    'control', 'View document validation rules that can block processing (e.g. "No sale below cost") — the extension point for customer-specific business rules.'],
    ['Query',           () => import('./QueryBuilderDialog.js').then(m => new m.QueryBuilderDialog().show()), 'query', 'Build and save custom filters that can be applied to reports (Saved query filter).'],
    ['Users',           () => openRef('sprus', 'Users'),           'users',           'Manage user accounts — login, password, role.'],
    ['User Access',     () => import('./UserAccessDialog.js').then(m => new m.UserAccessDialog().show()), 'users', 'Assign per-user permissions for menus and actions.'],
    ['System',          systemSettings,                            'system',          'Configure company-wide settings: default company, exchange rate, period lock, default POS sale operation.'],
    ['Events',          () => new EventLogDialog().show(),          'events',          'Manage automatic alert rules (e.g. low-stock thresholds) and view triggered event history.'],
    ['Import',          () => openReport('import/import.html'), 'import', 'Bulk-import data from an Excel/CSV file into the system.'],
    ['Report Designer', () => new ReportManagerDialog().show(),     'report_designer', 'Open the visual editor to design or modify printed report templates.'],
    ['Companies',       () => openRef('sprps', 'Companies'),       'companies',       'Manage the list of companies — suppliers, customers, counterparties.'],
    ['Warehouses',      () => openRef('sprsk', 'Warehouses'),       'warehouses',      'Manage the list of physical warehouses.'],
    ['Departments',     () => openRef('sprpd', 'Departments'),     'departments',     'Manage the list of internal departments/divisions.'],
    // sprtr — базовый ключ (английский) + до двух переводов, см. i18n.js.
    // Пусто = используется базовый ключ (trs() возвращает key как есть).
    // Не через openRef() (generic New/Edit/Delete) — базовые ключи заводит
    // только поставщик (scripts/collect_i18n_strings.php), UI даёт лишь
    // править перевод у уже существующих строк, см. TranslationsDialog.js.
    ['Translations',    showTranslationsDialog,                    'translations',    'Correct interface translations for existing keys. New base keys are added by the vendor, not from this screen.'],
    ['Log Viewer',      () => new LogViewerDialog().show(),        'log_viewer',      'View the background action/error log — the trail of what an operator did, and code errors, for diagnosing "it worked wrong" reports after the fact.'],
];

let toolsDialogInstance = null;
let toolsDialogUserId = null;

export function showToolsDialog() {
    // Окно кешируется между открытиями, а logout страницу не перезагружает: следующий вошедший
    // пользователь видел бы набор кнопок предыдущего (например, админские System/Special Ops) —
    // пересобираем окно, если пользователь сменился (аудит 2026-10-03, F-18).
    const uid = appState.user?.user_id ?? null;
    if (toolsDialogInstance && toolsDialogUserId !== uid) {
        toolsDialogInstance.destroy();
        toolsDialogInstance = null;
    }
    if (toolsDialogInstance) { toolsDialogInstance.show(); return; }
    toolsDialogUserId = uid;

    const dialog = new ui.Dialog(trs('[401] Tools'));
    toolsDialogInstance = dialog;
    dialog.setWidth('520px');

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column';

    const panel = document.createElement('div');
    panel.style.cssText = 'display:grid;grid-template-columns:repeat(3,1fr);gap:6px;padding:12px';

    // Строка-пояснение — обновляется при наведении/фокусе на кнопку, показывает
    // description (что делает кнопка) — выводится и в неё, и в нативный title.
    // Остаётся видимой после ухода курсора (последнее наведённое), а не мигает —
    // так длинное объяснение успеваешь дочитать.
    // Высота ФИКСИРОВАНА (не min-height) — иначе диалог меняет размер/дёргается
    // при переключении между короткими и длинными описаниями (1 строка vs 2).
    // Текст длиннее двух строк обрезается многоточием, а не растягивает панель.
    const descLine = document.createElement('div');
    descLine.style.cssText = 'padding:6px 14px;font-size:12px;color:var(--text-muted);height:44px;border-top:1px solid var(--border-color);background:var(--bg-panel);display:flex;align-items:center;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;';
    descLine.textContent = trs('Hover a button for details.');

    // Кнопки требующие admin (уровень >= 9, как KodDos < 9 в Delphi)
    const adminOnly = new Set(['system', 'users', 'close_period', 'import', 'query', 'control', 'goods', 'special_ops', 'translations', 'log_viewer']);
    // Заглушек без активного действия сейчас нет — Reserve активна, но
    // показывает "Available by request only" (см. reservation_tools_backlog:
    // полноценный инструмент со своей бизнес-логикой делаем только под
    // конкретный запрос заказчика). Location реализован
    // (showLocationManagerDialog). Control реализован (см.
    // showControlHooksDialog / database/control_hooks.php).
    const stubs = new Set();

    // Сортировка по имени — фиксированный порядок массива BUTTONS исторический
    // (по мере добавления функций), пользователю искать по алфавиту удобнее.
    const sortedButtons = [...BUTTONS].sort((a, b) => a[0].localeCompare(b[0]));
    sortedButtons.forEach(([label, onClick, acsKey, desc]) => {
        if (acsKey && !acsTool(acsKey)) return;
        if (acsKey && adminOnly.has(acsKey) && !isAdmin()) return;
        const btn = document.createElement('button');
        btn.className   = 'tools-btn';
        btn.textContent = trs(label);
        btn.title       = trs(desc) || trs(label);
        if (acsKey && stubs.has(acsKey)) {
            btn.classList.add('tools-btn-stub');
            btn.title += ' (not implemented yet)';
        }
        btn.addEventListener('click', onClick ?? (() => ui.Dialog.alert(trs(label), trs('Not yet implemented'))));
        if (desc) {
            const showDesc = () => { descLine.textContent = `${trs(label)}: ${trs(desc)}`; };
            btn.addEventListener('mouseenter', showDesc);
            btn.addEventListener('focus', showDesc);
        }
        panel.appendChild(btn);
    });

    wrap.appendChild(panel);
    wrap.appendChild(descLine);
    dialog.setContent(wrap);

    const footer = dialog.getFooter();
    footer.innerHTML = '';
    const closeBtn = new ui.Button(trs('Close'), () => dialog.hide());
    closeBtn.setFKey('Esc');
    footer.appendChild(closeBtn.element);

    dialog.show();
    addHelpButton(dialog, 'ToolsDialog');
}
