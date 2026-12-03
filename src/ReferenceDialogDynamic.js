/**
 * ReferenceDialogDynamic — диалог работы со справочником.
 *
 * Два режима работы определяются наличием onSelect:
 *   - Режим выбора (onSelect задан): открывается из RefField формы редактирования.
 *     Показывает только активные записи, клик по строке выбирает запись.
 *   - Режим справочника (onSelect=null): открывается из меню F9.
 *     Показывает все записи включая удалённые, кнопки New/Edit/Delete.
 *
 * Один класс — два режима — потому что структура диалога идентична.
 * Дублировать два отдельных класса не нужно.
 */

import * as ui from './UIKit/index.js';
import * as API from './api.js';
import { EditDialog } from './EditDialog.js';
import { addHelpButton } from './helpSystem.js';
import { trs } from './i18n.js';

export class ReferenceDialogDynamic {
  static DEBUG = false;

  constructor(refCode, refName, tableName, onSelect = null) {
    this.refCode = refCode;
    this.refName = refName;
    this.tableName = tableName;
    this.onSelect = onSelect;

    this.structure = [];
    this.data = [];
    this.totalRecords = 0;
    this.shownRecords = 0;

    this.dialog = null;
    this.grid = null;
    this.recordCounter = null;
    this.keyField = null;
  }

  async show() {
    try {
      const structResponse = await API.getReferenceStructure(this.refCode);
      if (!structResponse.success || !structResponse.data) {
        alert('Failed to load reference structure: ' + structResponse.error);
        return;
      }

      this.structure = structResponse.data;

      // Ключевое поле определяем эвристически по соглашению об именовании в ИС.
      // Явного флага "это ключ" в syspl нет — поле всегда называется kd_*/kod/nm_*.
      // Fallback на первое поле структуры если соглашение нарушено.
      this.keyField = this.structure.find(f =>
        f.field_code.toLowerCase().includes('kod') ||
        f.field_code.toLowerCase().includes('code') ||
        f.field_code.toLowerCase().includes('nm_') ||
        f.field_code.toLowerCase().includes('kd_')
      )?.field_code || this.structure[0]?.field_code;

      await this.loadData();

      this.createDialog();
      this.dialog.show();
      addHelpButton(this.dialog, 'ReferenceDialog');
      this.appendPanelLayout();
      this.updateRecordCounter();

      // Фокус на грид, а не на поле поиска — стрелки сразу работают.
      // setTimeout(0) — грид должен быть в DOM до вызова focus()
      setTimeout(() => this.grid?.table?.focus(), 0);
    } catch (error) {
      console.error('ReferenceDialogDynamic error:', error);
      alert(trs('Error: {msg}').replace('{msg}', error.message));
    }
  }

  // onSelect===null означает режим справочника; иначе — режим выбора значения
  isManagementMode() { return this.onSelect === null; }

  async loadData() {
    // В режиме справочника нужны все записи включая удалённые (чтобы можно было
    // восстановить). В режиме выбора удалённые не участвуют в поиске.
    const response = await API.getReferenceData(
      this.refCode, this.tableName, '', 50, 0, this.isManagementMode()
    );

    if (response.success) {
      this.data = response.data || [];
      this.totalRecords = response.total || 0;
      this.shownRecords = response.shown || this.data.length;
    } else {
      console.error('Data load error:', response.error);
      this.data = [];
    }
  }

  async search(query) {
    const response = await API.getReferenceData(
      this.refCode, this.tableName, query, 50, 0, this.isManagementMode()
    );

    if (response.success) {
      this.data = response.data || [];
      this.totalRecords = response.total || 0;
      this.shownRecords = response.shown || this.data.length;
      this.grid.setRows(this.data);
      this.applyDeletedRowStyles();
      this.updateRecordCounter();
    }
  }

  createDialog() {
    this.dialog = new ui.Dialog(trs('[201] ') + (this.refName || this.refCode));

    const width = Math.floor(window.innerWidth * 0.35) + 'px';
    const height = Math.floor(window.innerHeight * 0.90) + 'px';
    this.dialog.setWidth(width);
    this.dialog.setHeight(height);

    // Footer скрываем — кнопки строим сами в нижней панели VerticalLayout,
    // чтобы они занимали фиксированную высоту и не выдавливали грид.
    if (this.dialog.footer) {
      this.dialog.footer.style.display = 'none';
    }
  }

  appendPanelLayout() {
    const container = this.dialog.dialog.querySelector('.ui-dialog-content');
    if (!container) return;

    // Убираем padding и задаём flex чтобы VerticalLayout заполнил весь диалог.
    // minHeight:0 — без него flex-item не может уменьшиться ниже своего содержимого.
    container.style.cssText = 'position:relative;overflow:hidden;flex:1;min-height:0;display:flex;flex-direction:column;padding:0!important;';

    const layout = new ui.VerticalLayout();
    container.appendChild(layout.element);

    // ── TOP: строка поиска ──────────────────────────────────────────────────
    const searchRow = document.createElement('div');
    searchRow.style.cssText = 'height:44px;display:flex;gap:6px;align-items:center;padding:6px 4px;';

    const searchLabel = document.createElement('label');
    searchLabel.textContent = trs('Search:');
    searchLabel.style.cssText = 'font-weight:bold;font-size:11px;white-space:nowrap;';

    const searchInput = document.createElement('input');
    searchInput.type = 'text';
    searchInput.placeholder = trs('Enter to search...');
    searchInput.style.cssText = 'padding:4px 8px;border:2px solid var(--primary-color);border-radius:var(--shape-field, 4px);font-size:12px;flex:1;background:var(--bg-info-subtle);';
    searchInput.addEventListener('input', (e) => this.search(e.target.value));
    this.searchInput = searchInput;

    this.recordCounter = document.createElement('span');
    this.recordCounter.style.cssText = 'font-size:11px;color:var(--primary-color);font-weight:600;white-space:nowrap;';

    searchRow.appendChild(searchLabel);
    searchRow.appendChild(searchInput);
    searchRow.appendChild(this.recordCounter);

    const topContainer = document.createElement('div');
    topContainer.style.cssText = 'display:flex;flex-direction:column;width:100%;height:100%;';
    topContainer.appendChild(searchRow);

    layout.setTopContent(topContainer);
    layout.setTopHeight(44);

    // ── MIDDLE: грид ────────────────────────────────────────────────────────
    this.grid = new ui.Grid();
    this.grid.setProperty('multiSelect', false);
    this.grid.setProperty('keyboard', true);
    this.grid.setProperty('hideToolbar', true);

    // Показываем главное поле-наименование (im_*).
    // Второй вариант (im_*2) пропускаем — это дублирующее поле для другого языка.
    const mainField = this.structure.find(f =>
      f.field_code.toLowerCase().includes('im_') &&
      !f.field_code.toLowerCase().includes('_2')
    ) || this.structure.find(f =>
      f.field_code.toLowerCase().includes('name')
    ) || this.structure[1];
    this.mainField = mainField;

    const headers = mainField ? [{
      key: mainField.field_code,
      label: mainField.field_name,
      sortable: true
    }] : [];

    this.grid.setHeaders(headers);
    this.grid.setRows(this.data);
    this.applyDeletedRowStyles();

    // В режиме выбора клик по строке сразу выбирает запись — одно действие.
    // В режиме справочника клик только выделяет строку; редактирование — кнопкой.
    this.grid.on('rowClick', (e) => {
      if (e.record && !this.isManagementMode()) {
        this.selectRecord();
      }
    });

    layout.setMiddleContent(this.grid.element);

    // ── BOTTOM: кнопки зависят от режима ───────────────────────────────────
    const buttonContainer = document.createElement('div');
    buttonContainer.style.cssText = 'display:flex;gap:4px;align-items:flex-start;padding:8px 4px;width:100%;';

    if (this.isManagementMode()) {
      const btnNew    = new ui.Button(trs('New'));
      const btnEdit   = new ui.Button(trs('Edit'));
      const btnDelete = new ui.Button(trs('Delete'));
      const btnExit   = new ui.Button(trs('Close'));

      btnNew.on('click',    () => this.openEditDialog(null));
      btnEdit.on('click',   () => this.editSelected());
      btnDelete.on('click', () => this.toggleDeleteSelected());
      btnExit.on('click',   () => this.dialog.hide());

      buttonContainer.appendChild(btnNew.element);
      buttonContainer.appendChild(btnEdit.element);
      buttonContainer.appendChild(btnDelete.element);
      buttonContainer.appendChild(btnExit.element);
    } else {
      const btnNew    = new ui.Button(trs('New'));
      const btnSelect = new ui.Button(trs('Select'));
      const btnExit   = new ui.Button(trs('Close'));

      // Позволяет создать недостающую запись справочника прямо во время
      // поиска, не прерывая заполнение документа (см. openEditDialog).
      // Текст незавершённого поиска переносится в название новой записи —
      // обычно "New" нажимают именно потому, что искомого не нашли.
      btnNew.on('click',    () => this.openEditDialog(null, this.searchInput.value));
      btnSelect.on('click', () => this.selectRecord());
      btnExit.on('click',   () => this.dialog.hide());

      buttonContainer.appendChild(btnNew.element);
      buttonContainer.appendChild(btnSelect.element);
      buttonContainer.appendChild(btnExit.element);
    }

    layout.setBottomContent(buttonContainer);
    layout.setBottomHeight(44);
  }

  // Зачёркивание удалённых строк делается через DOM после setRows,
  // потому что Grid не поддерживает row-level CSS из данных.
  // setTimeout(0) — ждём один тик отрисовки: setRows рендерит строки асинхронно.
  applyDeletedRowStyles() {
    if (!this.grid?.element) return;
    setTimeout(() => {
      const rows = this.grid.element.querySelectorAll('tr.ui-grid-row');
      rows.forEach((tr, i) => {
        const record = this.data[i];
        const isDeleted = record && (record.pr_dl == 1 || record.pr_dl === '1');
        tr.style.color          = isDeleted ? 'var(--text-disabled)' : '';
        tr.style.textDecoration = isDeleted ? 'line-through' : '';
      });
    }, 0);
  }

  editSelected() {
    const idx = this.grid.currentRow;
    if (idx < 0) {
      alert('Please select a record to edit');
      return;
    }
    const record = this.data[idx];
    if (record) this.openEditDialog(record);
  }

  // Удаление двунаправленное: активная → удалена, удалённая → восстановлена.
  // Физически запись не удаляем — pr_dl=1 исключает её из поиска и выбора,
  // но история в документах остаётся корректной.
  async toggleDeleteSelected() {
    const idx = this.grid.currentRow;
    if (idx < 0) {
      alert('Please select a record');
      return;
    }
    const record = this.data[idx];
    if (!record) return;

    const isDeleted = record.pr_dl == 1 || record.pr_dl === '1';
    const action = isDeleted ? 'Restore record?' : 'Mark record as deleted?';
    if (!confirm(action)) return;

    const keyValue = record[this.keyField];
    const response = await API.updateReferenceRecord(
      this.refCode, this.tableName, this.keyField, keyValue,
      { pr_dl: isDeleted ? null : 1 }
    );

    if (response.success) {
      await this.loadData();
      this.grid.setRows(this.data);
      this.applyDeletedRowStyles();
      this.updateRecordCounter();
    } else {
      alert(trs('Error: {msg}').replace('{msg}', response.error));
    }
  }

  selectRecord() {
    const idx = this.grid.currentRow;
    if (idx < 0) {
      alert('Please select a record');
      return;
    }

    const record = this.data[idx];
    if (!record) return;

    if (this.onSelect) this.onSelect(record);
    this.dialog.hide();
  }

  openEditDialog(record, prefillValue = '') {
    const editDialog = new EditDialog(
      this.refCode,
      this.refName,
      this.tableName,
      this.structure,
      record,
      this.keyField,
      async (updated, newRecord) => {
        if (updated) {
          // loadData async — ждём завершения перед setRows,
          // иначе грид покажет данные до сохранения
          await this.loadData();
          this.grid.setRows(this.data);
          this.applyDeletedRowStyles();
          this.updateRecordCounter();

          // Режим пикера + только что создана новая запись — выбираем её
          // автоматически, чтобы не заставлять пользователя искать её заново.
          // Используем сам сохранённый объект, а не поиск в this.data —
          // новая запись может не попасть в первую страницу результатов.
          if (this.onSelect && newRecord) {
            this.onSelect(newRecord);
            this.dialog.hide();
          }
        }
      },
      this.mainField?.field_code,
      prefillValue
    );
    editDialog.show();
  }

  updateRecordCounter() {
    if (this.recordCounter) {
      this.recordCounter.textContent = `${this.shownRecords}/${this.totalRecords}`;
    }
  }
}

export default ReferenceDialogDynamic;
