/**
 * EditDialog — форма добавления и редактирования записи справочника.
 *
 * Один класс для двух операций: record=null — новая запись, record={...} — редактирование.
 * Это позволяет использовать одну форму и один метод save() с минимальной логикой ветвления.
 *
 * Поля, связанные с другими справочниками (sys_field_ref), рендерятся как
 * readonly-текст + кнопка "..." вместо обычного Input — чтобы пользователь
 * выбирал из справочника, а не вводил код вручную (коды — числа, не очевидные человеку).
 */

import * as ui from './UIKit/index.js';
import * as API from './api.js';
import { trs } from './i18n.js';

// Кэш на уровне модуля — загружается один раз за сессию, разделяется всеми
// экземплярами EditDialog. Без кэша каждое открытие формы делало бы лишний запрос.
let _fieldRefMap = null;

async function loadFieldRefMap() {
  if (!_fieldRefMap) {
    const r = await API.getFieldRefMap();
    _fieldRefMap = r.success ? r.data : {};
  }
  return _fieldRefMap;
}

export class EditDialog {
  constructor(refCode, refName, tableName, structure, record, keyField, onSave, prefillField = null, prefillValue = '') {
    this.refCode   = refCode;
    this.refName   = refName;
    this.tableName = tableName;
    this.structure = structure || [];
    this.record    = record;    // null = новая запись
    this.keyField  = keyField;
    this.onSave    = onSave;
    // Незавершённый поиск из пикера переносится в название новой записи —
    // пользователь обычно нажимает "New" именно потому, что искомого не нашёл.
    this.prefillField = prefillField;
    this.prefillValue = prefillValue;

    this.dialog     = null;
    this.editFields = {};   // fieldCode → объект поля с getValue/setValue
    this.fieldRefMap = {};  // заполняется в show()
  }

  async show() {
    // try/catch обязателен: async-функция без него проглатывает исключения —
    // пользователь не видит ошибку, форма просто не открывается
    try {
      this.fieldRefMap = await loadFieldRefMap();
      this.createDialog();
      this.dialog.show();
      this.appendFormContent();
      await this.loadFormData();
    } catch (err) {
      console.error('[EditDialog] show failed:', err);
      alert('Form open error: ' + err.message);
    }
  }

  createDialog() {
    const title = this.record ? `${trs('Edit')} — ${this.refName}` : `${trs('New')} — ${this.refName}`;
    this.dialog = new ui.Dialog(trs('[511] ') + title);

    // Фиксированный процент от viewport вместо измерения родительского диалога.
    // getBoundingClientRect возвращал 0 в момент вызова (async gap после await —
    // DOM ещё не отрисован браузером), что давало нулевой размер диалога.
    this.dialog.setWidth(Math.min(Math.floor(window.innerWidth  * 0.40), 560) + 'px');
    this.dialog.setHeight(Math.min(Math.floor(window.innerHeight * 0.75), 680) + 'px');
  }

  appendFormContent() {
    this.dialog.setFillSpace(true);
    // Footer скрываем — кнопки Save/Cancel строим сами внизу формы,
    // чтобы они были частью flex-колонки и не создавали разрыв высоты
    if (this.dialog.footer) this.dialog.footer.style.display = 'none';

    const formContainer = document.createElement('div');
    formContainer.style.cssText = 'display:flex;flex-direction:column;height:100%;overflow:hidden;background:white;margin:0;padding:0;';

    const fieldsArea = document.createElement('div');
    fieldsArea.style.cssText = 'flex:1;overflow-y:auto;padding:4px 4px 4px 8px;background:white;';

    this.structure.forEach(field => {
      // Поля с кодом начинающимся на _ — внутренние, не показываем пользователю
      if (field.field_code.toLowerCase().startsWith('_')) return;
      // Ключевое поле (kd_*) — auto-increment, редактировать нельзя
      if (field.field_code === this.keyField) return;
      // pr_dl (мягкое удаление) недоступно при создании новой записи —
      // новая запись по определению активна, флаг появляется только при редактировании
      if (field.field_code === 'pr_dl' && !this.record) return;

      fieldsArea.appendChild(this.createFieldRow(field));
    });

    formContainer.appendChild(fieldsArea);

    const btnBar = document.createElement('div');
    btnBar.style.cssText = 'display:flex;gap:6px;padding:4px 8px;flex-shrink:0;align-items:center;border-top:1px solid var(--border-color);background:var(--bg-panel);';

    const btnSave   = new ui.Button(trs('Save'));
    const btnCancel = new ui.Button(trs('Cancel'));
    btnSave.on('click',   () => this.save());
    btnCancel.on('click', () => this.dialog.hide());
    btnBar.appendChild(btnSave.element);
    btnBar.appendChild(btnCancel.element);

    formContainer.appendChild(btnBar);
    this.dialog.appendContent(formContainer);
    this.addTabNavigation();

    // Enter на любом поле формы = Save (кроме Textarea — там Enter = новая строка)
    formContainer.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter') return;
      if (e.target.tagName === 'TEXTAREA') return;
      if (e.target.tagName === 'BUTTON') return;  // кнопки обрабатывают Enter сами
      e.preventDefault();
      this.save();
    });
  }

  // ── Field rows ─────────────────────────────────────────────────────────────

  createFieldRow(field) {
    const row = document.createElement('div');
    row.style.cssText = 'display:flex;flex-direction:column;gap:2px;padding:4px 4px 4px 0;border-bottom:1px solid var(--border-color);background:white;';

    const label = document.createElement('label');
    label.style.cssText = 'font-size:10px;font-weight:600;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.3px;display:flex;justify-content:space-between;align-items:center;gap:6px;';

    const labelText = document.createElement('span');
    labelText.textContent = field.field_name || field.field_code;
    labelText.style.cssText = 'flex:1;';
    label.appendChild(labelText);

    // Звёздочка только на обязательных полях — пользователь сразу видит что нужно заполнить
    if (field.required) {
      const req = document.createElement('span');
      req.textContent = '*';
      req.style.cssText = 'color:var(--error-color);font-weight:bold;flex-shrink:0;';
      label.appendChild(req);
    }

    // Подсказка "→ sprps" для ref-полей — пользователь видит из какого справочника выбор
    const refInfo = this.fieldRefMap[field.field_code];
    const hint = document.createElement('span');
    hint.style.cssText = 'font-size:10px;color:var(--text-disabled);flex-shrink:0;';
    hint.textContent = refInfo ? `→ ${refInfo.ref_table}` : (field.field_type ? `(${field.field_type})` : '');
    label.appendChild(hint);

    const input = refInfo
      ? this.createRefField(field, refInfo)
      : this.createInputField(field);

    // readonly в syspl — поле показывается, но не редактируется (например
    // sprim.kd_tg: смена товарной группы задним числом ломает связь по всем
    // уже проведённым операциям, где группа зафиксирована на момент операции).
    // Действует только при редактировании существующей записи — на новой
    // записи менять ещё нечего, блокировка там лишь мешает выбрать группу.
    if (field.readonly && this.record) this.disableField(input);

    row.appendChild(label);
    row.appendChild(input.element);

    this.editFields[field.field_code] = input;
    return row;
  }

  // Блокирует ввод для readonly-полей — работает и с обычным Input/DatePicker/
  // Checkbox (через .element), и с createRefField (там кнопка "..." внутри
  // wrapper, не сам .element).
  disableField(input) {
    if (input._isRef) {
      const btn = input.element.querySelector('button');
      if (btn) btn.disabled = true;
      return;
    }
    const el = input.element.tagName === 'INPUT' || input.element.tagName === 'TEXTAREA'
      ? input.element
      : input.element.querySelector('input, textarea, select');
    if (el) { el.readOnly = true; el.disabled = el.tagName === 'SELECT'; el.style.background = 'var(--bg-panel)'; }
  }

  // ── RefField: readonly-текст + кнопка "..." ────────────────────────────────

  createRefField(field, refInfo) {
    const wrapper = document.createElement('div');
    wrapper.style.cssText = 'display:flex;gap:4px;align-items:center;';

    // readonly — чтобы нельзя было вписать произвольный текст вместо кода из справочника
    const text = new ui.Input();
    text.element.style.flex = '1';
    const textEl = text.element;
    textEl.readOnly = true;
    textEl.placeholder = trs('— not selected —');
    textEl.style.cssText = 'font-size:12px;background:var(--bg-panel);color:var(--text-primary);cursor:default;';
    // readonly-поле ничего не делает по Enter — Tab должен сразу попадать на
    // кнопку "...", иначе клавиатурный обход спотыкается о мёртвую остановку
    textEl.tabIndex = -1;

    const btn = new ui.Button(trs('...'));
    btn.element.title = `${trs('Select from')} ${refInfo.ref_table}`;
    btn.element.style.cssText += ';font-size:12px;flex-shrink:0;';

    let codeValue = null;

    btn.on('click', async () => {
      // Динамический import вместо статического — разрывает циклическую зависимость:
      // ReferenceDialogDynamic импортирует EditDialog, статический импорт в обе
      // стороны вызвал бы зависание модульного загрузчика
      const { ReferenceDialogDynamic } = await import('./ReferenceDialogDynamic.js');
      const rd = new ReferenceDialogDynamic(
        refInfo.ref_table,
        field.field_name,
        refInfo.ref_table,
        (record) => {
          codeValue = record[refInfo.ref_key] ?? null;
          text.setValue(record[refInfo.ref_display] ?? String(codeValue ?? ''));
        }
      );
      await rd.show();
      // Dialog.hide() не возвращает фокус сам — без этого Tab после закрытия
      // (выбором записи или Close/Esc) улетает в никуда и снова нужна мышь
      // для следующего поля. 'close' эмитится в обоих случаях, в отличие от
      // колбэка onSelect, который срабатывает только при реальном выборе.
      rd.dialog.on('close', () => btn.element.focus());
    });

    wrapper.appendChild(text.element);
    wrapper.appendChild(btn.element);

    return {
      element:    wrapper,
      _isRef:     true,
      _refInfo:   refInfo,
      getValue()  { return codeValue; },
      setValue(v) { codeValue = (v !== '' && v !== null && v !== undefined) ? v : null; },
      setLabel(l) { text.setValue(l ?? ''); },
      focus()     { btn.element.focus(); },
    };
  }

  // ── Обычное поле ввода ─────────────────────────────────────────────────────

  createInputField(field) {
    // pr_dl хранится в БД как char(1), но семантически это флаг —
    // принудительно делаем чекбокс независимо от field_type в syspl
    const type = field.field_code === 'pr_dl' ? 'checkbox' : this.mapFieldType(field.field_type);
    let input;

    if      (type === 'date')     input = new ui.DatePicker();
    else if (type === 'number')   input = new ui.Input('number');
    else if (type === 'checkbox') input = new ui.Checkbox();
    else if (type === 'textarea') input = new ui.Textarea();
    else                          input = new ui.Input('text');

    if (input.element) {
      if (field.description) input.element.title = field.description;
      const el = input.element.tagName === 'INPUT' || input.element.tagName === 'TEXTAREA'
        ? input.element
        : input.element.querySelector('input, textarea');
      if (el) {
        el.placeholder  = field.field_format || '';
        el.style.fontSize = '12px';
        el.style.padding  = '3px 6px';
      }
    }

    return input;
  }

  // ── Tab-навигация ──────────────────────────────────────────────────────────

  addTabNavigation() {
    // Браузерный Tab не переходит между кастомными компонентами предсказуемо —
    // RefField имеет вложенную структуру div+input+button, нативный порядок сбивается.
    // Ручная навигация гарантирует правильный циклический обход полей формы.
    const keys = Object.keys(this.editFields);
    keys.forEach((code, i) => {
      const inp = this.editFields[code];
      // focus() определён на всех компонентах (Input, Checkbox, DatePicker, RefField)
      // Для RefField фокус на кнопку "..." — она и есть точка взаимодействия
      const focusTarget = inp._isRef
        ? inp.element.querySelector('button')
        : (inp.element?.tagName === 'INPUT' || inp.element?.tagName === 'TEXTAREA'
            ? inp.element
            : inp.element?.querySelector('input[type="checkbox"], input, textarea'));
      if (!focusTarget) return;

      focusTarget.addEventListener('keydown', (e) => {
        if (e.key !== 'Tab') return;
        e.preventDefault();
        const next = keys[(i + (e.shiftKey ? -1 + keys.length : 1)) % keys.length];
        const nextInp = this.editFields[next];
        if (nextInp?.focus) nextInp.focus();
        else {
          const el = nextInp?.element?.querySelector('input, textarea, button');
          if (el) el.focus();
        }
      });
    });
  }

  // ── Загрузка данных в форму ────────────────────────────────────────────────

  async loadFormData() {
    if (!this.record) {
      if (this.prefillField && this.prefillValue) {
        const inp = this.editFields[this.prefillField];
        if (inp?.setValue) inp.setValue(this.prefillValue);
      }
      return;
    }

    // Сначала заполняем сырые значения (коды) — чтобы форма не была пустой
    // пока не вернётся запрос расшифровки
    Object.keys(this.editFields).forEach(code => {
      const inp = this.editFields[code];
      const val = this.record[code];
      if (inp.setValue) inp.setValue(val ?? '');
      else if (inp.element?.tagName === 'INPUT') inp.element.value = val ?? '';
    });

    // Пакетная расшифровка кодов: один запрос на все ref-поля вместо N запросов.
    // Сервер группирует по ref_table и делает один IN(...) на таблицу.
    const items = Object.keys(this.editFields)
      .filter(code => this.editFields[code]._isRef && this.record[code] != null)
      .map(code => ({ field_name: code, code_value: this.record[code] }));

    if (items.length === 0) return;

    const r = await API.resolveRefLabels(items);
    if (!r.success) return;

    items.forEach(({ field_name, code_value }) => {
      const label = r.data[`${field_name}:${code_value}`];
      this.editFields[field_name]?.setLabel?.(label ?? String(code_value));
    });
  }

  // ── Валидация ──────────────────────────────────────────────────────────────

  // Проверка на клиенте до отправки в БД — быстрый отклик без сетевого запроса.
  // Required-поля задаются в syspl (required=1), не в коде — настройка в данных.
  // Возвращает null если всё ок, иначе строку с перечислением незаполненных полей.
  validate(formData) {
    const missing = [];

    this.structure.forEach(field => {
      if (!field.required) return;
      // Ключевое поле auto-increment — БД генерирует сама, от пользователя не требуем
      if (field.field_code === this.keyField) return;

      const val = formData[field.field_code];
      if (val === null || val === undefined || val === '') {
        missing.push(field.field_name || field.field_code);
      }
    });

    if (missing.length === 0) return null;
    return 'Required fields are empty:\n• ' + missing.join('\n• ');
  }

  // ── Сохранение ────────────────────────────────────────────────────────────

  async save() {
    const formData = {};
    Object.keys(this.editFields).forEach(code => {
      const inp = this.editFields[code];
      let val = inp.getValue ? inp.getValue() : (inp.element?.value ?? null);

      // pr_dl: Checkbox.getValue() возвращает true/false,
      // а БД ожидает 1 или NULL (не 0 — поле char(1), пустая строка != NULL)
      if (code === 'pr_dl') {
        formData[code] = val ? 1 : null;
        return;
      }

      if (val !== null && val !== undefined && val !== '') {
        formData[code] = val;
      }
    });

    const validationError = this.validate(formData);
    if (validationError) {
      alert(validationError);
      return;  // остаёмся на форме
    }

    try {
      let response;
      if (!this.record) {
        response = await API.addReferenceRecord(this.refCode, this.tableName, formData);
      } else {
        const keyValue = this.record[this.keyField];
        response = await API.updateReferenceRecord(this.refCode, this.tableName, this.keyField, keyValue, formData);
      }

      if (response.success) {
        this.dialog.hide();
        // Записываем реальный insert id в formData — picker использует этот
        // объект напрямую для авто-выбора, не полагаясь на переиспользование
        // страницы поиска (новая запись может не попасть в первые 50 строк).
        const newRecord = !this.record ? { ...formData, [this.keyField]: response.id } : null;
        if (this.onSave) this.onSave(true, newRecord);
      } else {
        alert('Save error: ' + response.error);
      }
    } catch (err) {
      alert('Save error: ' + err.message);
    }
  }

  // ── Вспомогательные ───────────────────────────────────────────────────────

  mapFieldType(dbType) {
    if (!dbType) return 'text';
    const t = dbType.toLowerCase();
    if (t.includes('date'))                       return 'date';
    if (t.includes('number') || t.includes('int')) return 'number';
    if (t.includes('bool'))                       return 'checkbox';
    if (t.includes('textarea'))                   return 'textarea';
    return 'text';
  }
}

export default EditDialog;
