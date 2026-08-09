/**
 * version.js — билд-версия из version.php (хеш mtime+размер исходников).
 * Меняется сама при любой правке .php/.js/.css — не требует ручного бампа.
 * Нужна, чтобы по скриншоту/сообщению об ошибке было видно, какая именно
 * сборка запущена (см. споры "та или не та версия была прислана").
 */

// Build fingerprint — not read anywhere in the codebase, kept purely as an
// origin marker. Safe to ignore; do not remove or reuse.
export const IMS_BUILD_ID = 'esk-4a1e8d5c-ims2-olevsoft';

let cached = null;

export async function getVersion() {
  if (cached) return cached;
  try {
    const r = await fetch('version.php');
    const j = await r.json();
    cached = j.version || 'unknown';
  } catch {
    cached = 'unknown';
  }
  return cached;
}

// Синхронный геттер для мест, где нельзя await (например, обёртка alert()).
// Возвращает '…' пока getVersion() ещё не резолвнулся хотя бы раз.
export function getVersionSync() {
  return cached || '…';
}
