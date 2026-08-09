/**
 * API Module — unified server communication
 *
 * Encapsulates all server interactions. If server access format changes
 * (URL params → JSON body, adding headers, auth tokens, etc.),
 * modify ONLY this module — no changes needed elsewhere.
 *
 * Токен (appState.user.token) прикладывается к КАЖДОМУ запросу автоматически
 * здесь — единственное место, не в каждом вызывающем коде. server.php
 * проверяет его для всех action, кроме 'login'/'verify_token' (см. 2026-07-13,
 * [[roadmap_widen_audience_2026_07_12]] — Этап 2 аудита безопасности).
 */
import { appState } from './state.js';

// Configuration
const API_CONFIG = {
    endpoint: 'server.php',
    method: 'POST',  // POST with JSON body for complex data
    timeout: 10000   // ms
};

/**
 * Call server API with action and data
 *
 * @param {string} action - API action (login, get_alldoc, search_ref, etc.)
 * @param {object} data - Additional data for the action
 * @returns {Promise<object>} - {success: bool, data?: any, error?: string}
 */
// Курсор "занято" на время запроса — без этого пользователь не видит,
// что клик уже обрабатывается, и кликает повторно, пока сервер отвечает
// (особенно заметно на медленном встроенном dev-сервере). Счётчик — на
// случай нескольких параллельных запросов (Promise.all и т.п.), курсор
// возвращается в обычный только когда завершились ВСЕ.
let pendingRequests = 0;
function showBusyCursor() {
    pendingRequests++;
    document.body.style.cursor = 'wait';
}
function hideBusyCursor() {
    pendingRequests = Math.max(0, pendingRequests - 1);
    if (pendingRequests === 0) document.body.style.cursor = '';
}

export async function apiCall(action, data = {}) {
    showBusyCursor();
    try {
        // Build request based on configured method
        let response;
        const token = appState.user?.token;
        const payload = token ? { action, token, ...data } : { action, ...data };

        if (API_CONFIG.method === 'GET') {
            // URL parameters (current)
            const params = new URLSearchParams(payload);
            response = await fetch(`${API_CONFIG.endpoint}?${params}`, {
                method: 'GET',
                timeout: API_CONFIG.timeout
            });
        } else if (API_CONFIG.method === 'POST') {
            // JSON body (alternative)
            response = await fetch(API_CONFIG.endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
                timeout: API_CONFIG.timeout
            });
        }

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }

        const result = await response.json();
        return result;
    } catch (error) {
        console.error(`API error [${action}]:`, error);
        return {
            success: false,
            error: error.message || 'Server communication failed'
        };
    } finally {
        hideBusyCursor();
    }
}

/**
 * Login user
 * @param {string} username
 * @param {string} password
 * @returns {Promise<object>}
 */
export async function login(username, password, kd_lg) {
    return apiCall('login', { username, password, kd_lg });
}

/**
 * Get all documents for user
 * @param {number} userId
 * @returns {Promise<object>}
 */
export async function getAllDocuments(userId) {
    return apiCall('get_alldoc', { user_id: userId });
}

/**
 * Search in reference table
 * @param {string} table - Table name (sprim, sprsk, etc.)
 * @param {string} query - Search query
 * @returns {Promise<object>}
 */
export async function searchReference(table, query) {
    return apiCall('search_ref', { table, query });
}

/**
 * Create/update document
 * @param {object} docData - Document fields
 * @returns {Promise<object>}
 */
export async function saveDocument(docData) {
    return apiCall('save_doc', docData);
}

/**
 * Get warehouse balances
 * @param {object} filters - { warehouse, product, partner, etc. }
 * @returns {Promise<object>}
 */
export async function getBalances(filters = {}) {
    return apiCall('get_balances', filters);
}

/**
 * Get report data
 * @param {string} reportType - Report identifier
 * @param {object} params - Report parameters
 * @returns {Promise<object>}
 */
export async function getReport(reportType, params = {}) {
    return apiCall('get_report', { type: reportType, ...params });
}

//==================================================================================================
// NEW: Dynamic Configuration-based References (sysfl, syspl)
//==================================================================================================

/**
 * Get all references from sysfl
 * @returns {Promise<object>}
 */
export async function getReferences() {
    return apiCall('get_references');
}

/**
 * Get reference structure from syspl
 * @param {string} refCode - Reference code (e.g., 'Clients', 'Suppliers')
 * @returns {Promise<object>}
 */
export async function getReferenceStructure(refCode) {
    return apiCall('get_reference_structure', { ref_code: refCode });
}

/**
 * Get global field → reference mapping from sys_field_ref
 * Returns { field_name: { ref_table, ref_key, ref_display }, ... }
 */
export async function getFieldRefMap() {
    return apiCall('get_field_ref_map', {});
}

/**
 * Resolve field codes to display labels in one round-trip
 * @param {Array<{field_name, code_value}>} items
 * @returns {Promise<{ 'field_name:code' -> label }>}
 */
export async function resolveRefLabels(items) {
    return apiCall('resolve_ref_labels', { items: JSON.stringify(items) });
}

/**
 * Get reference data dynamically
 * @param {string} refCode - Reference code
 * @param {string} table - Table name
 * @param {string} search - Search query (optional)
 * @param {number} limit - Records per page
 * @param {number} offset - Pagination offset
 * @returns {Promise<object>}
 */
export async function getReferenceData(refCode, table, search = '', limit = 50, offset = 0, includeDeleted = false) {
    return apiCall('get_reference_data_dynamic', {
        ref_code: refCode,
        table,
        search,
        limit,
        offset,
        include_deleted: includeDeleted ? 1 : 0
    });
}

/**
 * Add reference record
 * @param {string} refCode - Reference code
 * @param {string} table - Table name
 * @param {object} data - Record data
 * @returns {Promise<object>}
 */
export async function addReferenceRecord(refCode, table, data) {
    return apiCall('add_reference_record_dynamic', {
        ref_code: refCode,
        table,
        data
    });
}

/**
 * Update reference record
 * @param {string} refCode - Reference code
 * @param {string} table - Table name
 * @param {string} keyField - Primary key field name
 * @param {*} keyValue - Primary key value
 * @param {object} data - Updated data
 * @returns {Promise<object>}
 */
export async function updateReferenceRecord(refCode, table, keyField, keyValue, data) {
    return apiCall('update_reference_record_dynamic', {
        ref_code: refCode,
        table,
        key_field: keyField,
        key_value: keyValue,
        data
    });
}

/**
 * Delete reference record
 * @param {string} table - Table name
 * @param {string} keyField - Primary key field name
 * @param {*} keyValue - Primary key value
 * @returns {Promise<object>}
 */
export async function deleteReferenceRecord(table, keyField, keyValue) {
    return apiCall('delete_reference_record_dynamic', {
        table,
        key_field: keyField,
        key_value: keyValue
    });
}

/**
 * Открыть отчёт в новой вкладке с приложенным токеном.
 *
 * Отчёты (reports/*.php) — отдельные файлы, открываемые напрямую через
 * window.open(), не через apiCall()/server.php — поэтому токен туда не
 * попадал автоматически (см. reports/_auth_guard.php, добавлен 2026-07-23
 * по итогам аудита: раньше отчёты отдавали данные вообще без авторизации).
 * Единая точка — как apiCall() для обычных запросов, чтобы не дописывать
 * token в каждом вызывающем месте (их ~15 по всему проекту).
 *
 * @param {string} pathAndQuery — например 'reports/sale_register/sale_register.php?dt_from=...'
 * @returns {Window|null} — как window.open(), без автопечати; пользователь
 *   печатает вручную из открытой вкладки отчёта.
 */
export function openReport(pathAndQuery) {
    const token = appState.user?.token;
    const sep = pathAndQuery.includes('?') ? '&' : '?';
    const url = token ? `${pathAndQuery}${sep}token=${encodeURIComponent(token)}` : pathAndQuery;
    return window.open(url, '_blank');
}

export default {
    apiCall,
    openReport,
    login,
    getAllDocuments,
    searchReference,
    saveDocument,
    getBalances,
    getReport,
    getReferences,
    getReferenceStructure,
    getReferenceData,
    addReferenceRecord,
    updateReferenceRecord,
    deleteReferenceRecord
};
