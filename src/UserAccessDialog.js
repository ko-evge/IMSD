/**
 * UserAccessDialog — управление правами доступа пользователей (Уровень 2).
 *
 * Админ выбирает пользователя → видит все объекты из config.json →
 * снимает/ставит галочки → сохраняет в sprset.
 *
 * [420] User Access
 */

import * as ui from './UIKit/index.js';
import { apiPost } from './docUtils.js';
import { getConfig } from './access.js';
import { trs } from './i18n.js';

export class UserAccessDialog {
  constructor() {
    this._users = [];
    this._config = {};
    this._userRules = {};
    this._currentUser = null;
    this._checkboxes = {};
    this._build();
  }

  _build() {
    this._dialog = new ui.Dialog(trs('[420] User Access'));
    this._dialog.setWidth('650px');
    this._dialog.setHeight('600px');
    this._dialog.setProperty('autoFocus', false);

    const wrap = document.createElement('div');
    wrap.style.cssText = 'display:flex;flex-direction:column;height:100%;gap:0';

    // ── User selector ──
    const bar = document.createElement('div');
    bar.style.cssText = 'display:flex;align-items:center;gap:10px;padding:10px 12px;background:var(--bg-info-subtle);border-bottom:1px solid var(--border-info-subtle);flex-shrink:0';

    const lbl = document.createElement('span');
    lbl.style.cssText = 'font-size:13px;color:var(--text-secondary);font-weight:bold';
    lbl.textContent = trs('User:');

    this._userSelect = new ui.Dropdown('Select user');
    this._userSelect.element.style.width = '250px';
    this._userSelect.on('change', () => this._onUserChange());

    bar.appendChild(lbl);
    bar.appendChild(this._userSelect.element);
    wrap.appendChild(bar);

    // ── Checkboxes area ──
    this._checkArea = document.createElement('div');
    this._checkArea.style.cssText = 'flex:1;overflow-y:auto;padding:12px';
    wrap.appendChild(this._checkArea);

    this._dialog.setContent(wrap);

    // ── Footer ──
    const footer = this._dialog.getFooter();
    footer.innerHTML = '';
    const saveBtn = new ui.Button(trs('Save'), () => this._save());
    saveBtn.setType('primary');
    footer.appendChild(saveBtn.element);
    footer.appendChild(new ui.Button(trs('Select All'), () => this._setAll(true)).element);
    footer.appendChild(new ui.Button(trs('Clear All'), () => this._setAll(false)).element);
    footer.appendChild(new ui.Button(trs('Close'), () => this._dialog.hide()).element);
  }

  async _loadUsers() {
    try {
      const r = await apiPost('search_ref', { table: 'sprus', query: '' });
      this._users = r.success ? r.data : [];
      const opts = [{ value: '', label: trs('— Select user —') }];
      this._users.forEach(u => opts.push({
        value: String(u.kd_p),
        label: `${u.im_p || 'User #' + u.kd_p}`,
      }));
      this._userSelect.setOptions(opts);
    } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
  }

  async _loadConfig() {
    try {
      const r = await fetch('config.json');
      this._config = r.ok ? await r.json() : {};
    } catch { this._config = {}; }
  }

  async _onUserChange() {
    const userId = parseInt(this._userSelect.getValue());
    if (!userId) { this._checkArea.innerHTML = '<div style="color:var(--text-muted);padding:20px">Select a user</div>'; return; }
    this._currentUser = userId;

    // Загрузить текущие права пользователя
    try {
      const r = await apiPost('get_user_access', { user_id: userId });
      this._userRules = r.success ? (r.access || {}) : {};
    } catch { this._userRules = {}; }

    this._renderCheckboxes();
  }

  _renderCheckboxes() {
    this._checkArea.innerHTML = '';
    this._checkboxes = {};

    const sections = [
      { title: 'Menu',       key: 'menu',     items: this._config.menu || {} },
      { title: 'Modules',    key: 'modules',  items: this._config.modules || {} },
      { title: 'Doc Types',  key: 'doc_types', items: this._config.doc_types || {} },
      { title: 'Features',   key: 'features', items: this._config.features || {} },
      { title: 'Tools',      key: 'tools',    items: this._config.tools || {} },
    ];

    const labels = {
      F1_home: 'Home (F1)', F2_documents: 'Documents (F2)', F3_orders: 'Orders (F3)',
      F4_projects: 'Projects (F4)', F5_reports: 'Reports (F5)', F6_pos: 'POS (F6)',
      F7_history: 'History (F7)', F8_tools: 'Tools (F8)', F9_directory: 'Directory (F9)',
      '1': 'Receiving', '2': 'Expenditure', '3': 'Cash/Bank', '4': 'Orders',
      '5': 'Selling', '7': 'Workshop', '9': 'Discount',
    };

    sections.forEach(sec => {
      const items = Object.entries(sec.items).filter(([k]) => !k.startsWith('comment_'));
      if (!items.length) return;

      // Section header
      const hdr = document.createElement('div');
      hdr.style.cssText = 'font-weight:bold;font-size:13px;color:var(--primary-color);margin:12px 0 6px;border-bottom:1px solid var(--border-color);padding-bottom:4px';
      hdr.textContent = sec.title;
      this._checkArea.appendChild(hdr);

      // Grid of checkboxes
      const grid = document.createElement('div');
      grid.style.cssText = 'display:grid;grid-template-columns:repeat(3,1fr);gap:4px 12px';

      items.forEach(([itemKey, configValue]) => {
        if (configValue !== true && configValue !== false) return;
        if (!configValue) return; // скрыто на Уровне 1 — не показываем

        const fullKey = sec.key + '.' + itemKey;
        const userValue = this._resolveUserValue(sec.key, itemKey);

        const wrap = document.createElement('label');
        wrap.style.cssText = 'display:flex;align-items:center;gap:5px;font-size:12px;cursor:pointer;padding:2px 0';

        const cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.checked = userValue;
        cb.dataset.key = fullKey;

        const text = document.createElement('span');
        text.textContent = labels[itemKey] || itemKey.replace(/_/g, ' ');

        wrap.appendChild(cb);
        wrap.appendChild(text);
        grid.appendChild(wrap);

        this._checkboxes[fullKey] = cb;
      });

      this._checkArea.appendChild(grid);
    });
  }

  _resolveUserValue(section, key) {
    // Если есть запись в sprset для этого пользователя — использовать её
    const formRules = this._userRules[section];
    if (formRules && key in formRules) return formRules[key];
    return true; // по умолчанию разрешено
  }

  _setAll(value) {
    Object.values(this._checkboxes).forEach(cb => cb.checked = value);
  }

  async _save() {
    if (!this._currentUser) { ui.Dialog.alert(trs('Save'), trs('Select a user first')); return; }

    // Собрать только те что false (запрещено)
    const rules = [];
    Object.entries(this._checkboxes).forEach(([fullKey, cb]) => {
      if (!cb.checked) {
        const [form, element] = fullKey.split('.');
        rules.push({ form, element, type: 'VISIBLE', value: 'FALSE' });
      }
    });

    try {
      const { userId: adminId } = getConfig();
      const r = await apiPost('save_user_access', { user_id: this._currentUser, admin_id: adminId, rules });
      if (r.success) {
        ui.Dialog.alert(trs('Saved'), `Access rules saved. ${r.rules_saved ?? rules.length} restriction(s).`);
      } else {
        ui.Dialog.alert(trs('Error'), r.error);
      }
    } catch (e) { ui.Dialog.alert(trs('Error'), e.message); }
  }

  async show() {
    this._dialog.show();
    await Promise.all([this._loadUsers(), this._loadConfig()]);
    this._checkArea.innerHTML = '<div style="color:var(--text-muted);padding:20px">Select a user to configure access</div>';
    return this;
  }
}
