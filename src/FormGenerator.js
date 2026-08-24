/**
 * FormGenerator - Simple field generation from structure
 * Generates form fields based on reference structure (from syspl)
 */

import * as ui from './UIKit/index.js';

export class FormGenerator {
  constructor(structure, data = null) {
    this.structure = structure || [];
    this.data = data || {};
    this.fields = {};
    this.container = null;
  }

  /**
   * Generate form and return container
   */
  generate() {
    this.container = document.createElement('div');
    this.container.style.cssText = `
      display: flex;
      flex-direction: column;
      gap: 16px;
      padding: 12px;
    `;

    // Create field for each in structure
    this.structure.forEach(field => {
      // Skip hidden fields (start with _)
      if (field.field_code.toLowerCase().startsWith('_')) return;

      const fieldGroup = this.createFieldGroup(field);
      this.container.appendChild(fieldGroup);
    });

    return this.container;
  }

  /**
   * Create single field group (label + input)
   */
  createFieldGroup(field) {
    const group = document.createElement('div');
    group.style.cssText = `
      display: flex;
      flex-direction: column;
      gap: 4px;
    `;

    // Label with description
    const label = document.createElement('label');
    label.style.cssText = `
      font-size: 12px;
      font-weight: 500;
      color: var(--text-primary);
      display: flex;
      justify-content: space-between;
      align-items: center;
    `;

    const labelText = document.createElement('span');
    labelText.textContent = field.field_name || field.field_code;
    label.appendChild(labelText);

    // Required indicator
    if (field.required) {
      const required = document.createElement('span');
      required.textContent = '*';
      required.style.cssText = 'color: var(--error-color); font-weight: bold;';
      label.appendChild(required);
    }

    // Create input based on type
    const inputElement = this.createInput(field);

    group.appendChild(label);
    group.appendChild(inputElement);

    // Store reference
    this.fields[field.field_code] = inputElement;

    return group;
  }

  /**
   * Create input based on field type
   */
  createInput(field) {
    const fieldType = this.mapFieldType(field.field_type);
    let input;

    if (fieldType === 'date') {
      input = new ui.DatePicker();
    } else if (fieldType === 'number') {
      input = new ui.Input('number');
    } else if (fieldType === 'checkbox') {
      input = new ui.Checkbox(field.field_name || field.field_code);
    } else if (fieldType === 'textarea') {
      input = new ui.Textarea(field.field_name || '');
    } else {
      input = new ui.Input('text');
    }

    // Add metadata
    input._fieldCode = field.field_code;
    input._fieldType = field.field_type;
    input._fieldFormat = field.field_format;

    // Set value if data provided
    if (this.data && this.data[field.field_code]) {
      if (input.setValue) {
        input.setValue(this.data[field.field_code]);
      } else if (input.element && input.element.tagName === 'INPUT') {
        input.element.value = this.data[field.field_code];
      }
    }

    return input;
  }

  /**
   * Map database type to UI component type
   */
  mapFieldType(dbType) {
    if (!dbType) return 'text';

    const type = dbType.toLowerCase();
    if (type.includes('date')) return 'date';
    if (type.includes('number') || type.includes('int')) return 'number';
    if (type.includes('bool') || type.includes('bit')) return 'checkbox';
    if (type.includes('text') || type.includes('memo')) return 'textarea';
    return 'text';
  }

  /**
   * Get all field values
   */
  getValues() {
    const values = {};

    Object.keys(this.fields).forEach(fieldCode => {
      const input = this.fields[fieldCode];
      let value;

      if (input.getValue) {
        value = input.getValue();
      } else if (input.element && input.element.tagName === 'INPUT') {
        value = input.element.value;
      } else if (input.element && input.element.tagName === 'TEXTAREA') {
        value = input.element.value;
      } else {
        value = null;
      }

      if (value !== null && value !== undefined) {
        values[fieldCode] = value;
      }
    });

    return values;
  }

  /**
   * Get form container
   */
  getContainer() {
    return this.container;
  }

  /**
   * Get individual field
   */
  getField(fieldCode) {
    return this.fields[fieldCode];
  }
}

export default FormGenerator;
