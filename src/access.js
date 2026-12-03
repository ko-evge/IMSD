/**
 * access.js — три системы доступа.
 *
 * Система 1 (продуктовая)       — config.json: что доступно клиенту
 * Система 2 (административная)  — sprset: что админ разрешил пользователю
 * Система 3 (операционная)       — sprset с весом: иерархия уровней (будущее)
 *
 * Загружается один раз при логине, хранится в памяти.
 *
 * acs('path') → true/false
 * acsLevel()  → уровень пользователя (st_p): 9=admin, 1-8=ограничен
 */

import { apiCall } from './api.js';

let _config = null;    // Система 1 — config.json
let _access = null;    // Система 2 — sprset правила для пользователя
let _userLevel = 1;    // st_p из sprus; до загрузки прав — минимальный (fail-closed, A3-11)
let _userId = 0;
let _loaded = false;
// Уровень при неизвестных правах: минимальный (fail-closed), см. loadAccess()
const MIN_LEVEL = 1;

/**
 * Загрузить всё при логине. Один раз.
 */
export async function loadAccess(userId) {
  _userId = userId || 0;
  try {
    // Система 1 — config.json
    const cfgResp = await fetch('config.json');
    _config = cfgResp.ok ? await cfgResp.json() : {};

    // Система 2 + уровень пользователя — из сервера
    if (_userId) {
      try {
        const data = await apiCall('get_user_access', { user_id: _userId });
        if (data.success) {
          _access = data.access || {};
          _userLevel = data.level ?? MIN_LEVEL;
        } else {
          // Сервер не отдал права (сеть, истёкшая сессия) — НЕ открываем интерфейс «как админу»
          // (раньше уровень по умолчанию был 9, аудит 2026-10-03, U-04). Сами действия сервер
          // всё равно проверяет, но меню админских пунктов без прав показывать не должно.
          _access = {};
          _userLevel = MIN_LEVEL;
        }
      } catch {
        _access = {};
        _userLevel = MIN_LEVEL;
      }
    } else {
      _access = {};
      _userLevel = MIN_LEVEL;
    }

    _loaded = true;
  } catch (e) {
    console.warn('Access config load failed:', e.message);
    _config = {};
    _access = {};
    _userLevel = MIN_LEVEL;
    _loaded = true;
  }
}

/** Сброс при выходе: следующий пользователь не наследует права и уровень предыдущего (A3-11). */
export function resetAccess() {
  _config = null;
  _access = null;
  _userLevel = MIN_LEVEL;
  _userId = 0;
  _loaded = false;
}

/**
 * Проверить доступ.
 *
 * Логика:
 *   1. config.json === false → запрет (продукт не включает)
 *   2. sprset для пользователя === false → запрет (админ запретил)
 *   3. Иначе → разрешено
 */
export function acs(path) {
  if (!_loaded) return true;

  const parts = path.split('.');

  // Система 1 — config.json
  let val1 = _resolve(_config, parts);
  if (val1 === false) return false;

  // Система 2 — sprset правила
  let val2 = _resolve(_access, parts);
  if (val2 === false) return false;

  return true;
}

/**
 * Уровень пользователя. 9 = admin, ниже = ограничен.
 */
export function acsLevel() {
  return _userLevel;
}

/**
 * Проверить что пользователь — админ (уровень >= 9).
 */
export function isAdmin() {
  return _userLevel >= 9;
}

/**
 * Проверить доступ к типу документа.
 */
export function acsDocType(kdOp) {
  return acs('doc_types.' + String(kdOp));
}

/**
 * Проверить доступ к фиче.
 */
export function acsFeature(name) {
  return acs('features.' + name);
}

/**
 * Проверить доступ к пункту Tools.
 */
export function acsTool(name) {
  return acs('tools.' + name);
}

/**
 * Текущий конфиг (для отладки и UserAccessDialog).
 */
export function getConfig() {
  return { config: _config, access: _access, level: _userLevel, userId: _userId, loaded: _loaded };
}

// ── Internal ──

function _resolve(obj, parts) {
  if (!obj) return undefined;
  let cur = obj;
  for (const p of parts) {
    if (cur === null || cur === undefined || typeof cur !== 'object') return undefined;
    if (p.startsWith('comment_')) return undefined;
    cur = cur[p];
  }
  return cur;
}
