/**
 * Reference Menu - Dynamic Version
 * Loads references from sysfl table
 */

import * as API from './api.js';
import { ReferenceDialogDynamic } from './ReferenceDialogDynamic.js';
import { trs } from './i18n.js';

export class ReferenceMenu {
  constructor(app) {
    this.app = app;
    this.references = [];
  }

  async load() {
    try {
      const response = await API.getReferences();
      if (response.success) {
        this.references = response.data || [];
        return this.references;
      } else {
        console.error('Failed to load references:', response.error);
        return [];
      }
    } catch (error) {
      console.error('Error loading references:', error);
      return [];
    }
  }

  /**
   * Show reference dialog for given reference code
   * @param {string} refCode - Reference code (e.g., 'SPRPS', 'MS_DOK')
   * @param {function} onSelect - Callback when record selected
   */
  async showReference(refCode, onSelect = null) {
    try {
      // Find reference in loaded list
      const ref = this.references.find(r => r.code === refCode);
      if (!ref) {
        alert('Reference not found: ' + refCode);
        return;
      }

      // Determine table name (usually lowercase of refCode)
      const tableName = refCode.toLowerCase();
      const refName = ref.name || refCode;

      // Open dialog
      const dialog = new ReferenceDialogDynamic(refCode, refName, tableName, onSelect);
      await dialog.show();

    } catch (error) {
      console.error('Error showing reference:', error);
      alert(trs('Error: {msg}').replace('{msg}', error.message));
    }
  }

  /**
   * Get menu structure for navigation
   */
  getMenuItems() {
    return this.references.map(ref => ({
      code: ref.code,
      label: ref.name || ref.code,
      description: ref.description || ''
    }));
  }
}

export default ReferenceMenu;
