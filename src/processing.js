/**
 * processing.js — обработка документов (аналог FmOpr.pas OBR* функций).
 *
 * Каждая функция:
 *  1. Вызывает CONTDOK (контроль заполненности) на сервере
 *  2. Выполняет бизнес-логику изменения складских остатков
 *  3. Ставит st_dk='0' строкам и шапке документа
 *
 * Реализованные функции:
 *  - processReceiving(doc, onDone)  — kd_op=1, OBRPRID
 *
 * Планируются:
 *  - processExpenditure             — kd_op=2/5, OBRRASD
 *  - processCash                   — kd_op=3, OBRKASD
 *  - processOrder                  — kd_op=4, OBRCHD
 *  - processWorkshop               — kd_op=7, OBRSTRD
 *  - processDiscount               — kd_op=9, OBRYCND
 */

import * as ui from './UIKit/index.js';
import { checkEvents } from './eventMonitor.js';
import { apiCall } from './api.js';
import { appState } from './state.js';
import { trs } from './i18n.js';

/**
 * Запросить подтверждение и обработать документ-приход (kd_op=1).
 *
 * @param {object}   doc    — шапка документа (nm_zp, kd_dk, dt_dk, ...)
 * @param {function} onDone — callback после успешной обработки (обновить грид)
 */
export function processReceiving(doc, onDone) {
    if (!doc?.nm_zp) {
        ui.Dialog.alert(trs('Processing'), trs('Document not loaded'));
        return;
    }

    // doc may come from allDocsWindow (document_code/document_date) or raw API (kd_dk/dt_dk)
    const docNum  = doc.document_code ?? doc.kd_dk  ?? '';
    const docDate = doc.document_date ?? doc.dt_dk  ?? '';

    ui.Dialog.confirm(
        `${trs('PROCESS DOCUMENT')} №${docNum}  ${docDate}?\n\n${trs('Warehouse stock will be updated.')}`,
        async () => {
            try {
                ui.LoadingOverlay.show(trs('Processing…'));
                const r = await apiCall('process_dok', {
                    nm_zpd:  doc.nm_zp,
                    user_id: appState.user?.user_id ?? 1,
                });

                if (r.success) {
                    ui.Dialog.alert(
                        trs('Processing complete'),
                        trs('Document №{num} processed.\nTotal: {total}').replace('{num}', docNum).replace('{total}', r.total ?? '')
                    );
                    if (typeof onDone === 'function') onDone();
                } else {
                    ui.Dialog.alert(trs('Processing error'), r.error || trs('Unknown error'));
                }
            } catch (e) {
                ui.Dialog.alert(trs('Processing error'), e.message);
            }
            finally {
                ui.LoadingOverlay.hide();
            }
        }
    );
}

/**
 * OBRRASD — обработка расхода / продажи (kd_op=2 или 5).
 * Списывает kol_tk из ms_skl, сбрасывает резервирование,
 * при перемещении (ou_sk>0) создаёт запись на принимающем складе.
 */
export function processExpenditure(doc, onDone) {
    if (!doc?.nm_zp) {
        ui.Dialog.alert(trs('Processing'), trs('Document not loaded'));
        return;
    }

    const docNum  = doc.document_code ?? doc.kd_dk  ?? '';
    const docDate = doc.document_date ?? doc.dt_dk  ?? '';

    ui.Dialog.confirm(
        `${trs('PROCESS DOCUMENT')} №${docNum}  ${docDate}?\n\n${trs('Warehouse stock will be updated.')}`,
        async () => {
            try {
                ui.LoadingOverlay.show(trs('Processing…'));
                const r = await apiCall('process_ras_dok', {
                    nm_zpd:  doc.nm_zp,
                    user_id: appState.user?.user_id ?? 1,
                });

                if (r.success) {
                    ui.Dialog.alert(
                        trs('Processing complete'),
                        trs('Document №{num} processed.\nTotal: {total}').replace('{num}', docNum).replace('{total}', r.total ?? '')
                    );
                    if (typeof onDone === 'function') onDone();
                } else {
                    ui.Dialog.alert(trs('Processing error'), r.error || trs('Unknown error'));
                }
            } catch (e) {
                ui.Dialog.alert(trs('Processing error'), e.message);
            }
            finally {
                ui.LoadingOverlay.hide();
            }
        }
    );
}

/**
 * OBRKASD — обработка кассового документа (kd_op=3).
 * Закрывает строки ms_opr, обновляет баланс контрагента sprps.sm_os.
 */
export function processCash(doc, onDone) {
    if (!doc?.nm_zp) { ui.Dialog.alert(trs('Processing'), trs('Document not loaded')); return; }
    const docNum  = doc.document_code ?? doc.kd_dk ?? '';
    const docDate = doc.document_date ?? doc.dt_dk ?? '';
    ui.Dialog.confirm(
        `${trs('PROCESS CASH DOCUMENT')} №${docNum}  ${docDate}?`,
        async () => {
            try {
                ui.LoadingOverlay.show(trs('Processing…'));
                const r = await apiCall('process_kas_dok', {
                    nm_zpd:  doc.nm_zp,
                    user_id: appState.user?.user_id ?? 1,
                });
                if (r.success) {
                    ui.Dialog.alert(trs('Processing complete'), trs('Document №{num} processed.\nLines: {lines}').replace('{num}', docNum).replace('{lines}', r.processed ?? ''));
                    if (typeof onDone === 'function') onDone();
                } else {
                    ui.Dialog.alert(trs('Processing error'), r.error || trs('Unknown error'));
                }
            } catch (e) {
                ui.Dialog.alert(trs('Processing error'), e.message);
            }
            finally {
                ui.LoadingOverlay.hide();
            }
        }
    );
}

/**
 * OBRSTRD — обработка производства/корректировки склада (kd_op=7).
 *
 * Строки '+' (PRODUCE): создаёт новую партию в ms_skl.
 * Строки '-' (CONSUME): списывает kol_tk из существующей партии.
 * Skip-строки (kd_st='Delete'|'Not found'): только ставит st_dk='0'.
 */
export function processWorkshop(doc, onDone) {
    if (!doc?.nm_zp) {
        ui.Dialog.alert(trs('Processing'), trs('Document not loaded'));
        return;
    }

    const docNum  = doc.document_code ?? doc.kd_dk  ?? '';
    const docDate = doc.document_date ?? doc.dt_dk  ?? '';

    ui.Dialog.confirm(
        `${trs('PROCESS DOCUMENT')} №${docNum}  ${docDate}?\n\n${trs('Warehouse stock will be updated.')}`,
        async () => {
            try {
                ui.LoadingOverlay.show(trs('Processing…'));
                const r = await apiCall('process_sto_dok', {
                    nm_zpd:  doc.nm_zp,
                    user_id: appState.user?.user_id ?? 1,
                });

                if (r.success) {
                    // r.warning — цена изделия была не задана и посчиталась
                    // автоматически из компонентов/Charges (см. process_workshop_doc).
                    const msg = trs('Document №{num} processed.\nTotal: {total}').replace('{num}', docNum).replace('{total}', r.total ?? '')
                        + (r.warning ? `\n\n⚠ ${r.warning}` : '');
                    ui.Dialog.alert(trs('Processing complete'), msg);
                    if (typeof onDone === 'function') onDone();
                } else {
                    ui.Dialog.alert(trs('Processing error'), r.error || trs('Unknown error'));
                }
            } catch (e) {
                ui.Dialog.alert(trs('Processing error'), e.message);
            }
            finally {
                ui.LoadingOverlay.hide();
            }
        }
    );
}

/**
 * OBRKOR — обработка корректировки склада (kd_op=7, pr_ch=70).
 * В отличие от processWorkshop (Manufacture, pr_ch=71) — не проверяет остаток,
 * прямо задаёт складу зафиксированное в строках состояние "после".
 */
export function processCorrection(doc, onDone) {
    if (!doc?.nm_zp) { ui.Dialog.alert(trs('Processing'), trs('Document not loaded')); return; }
    const docNum  = doc.document_code ?? doc.kd_dk ?? '';
    const docDate = doc.document_date ?? doc.dt_dk ?? '';
    ui.Dialog.confirm(
        `${trs('PROCESS CORRECTION')} №${docNum}  ${docDate}?\n\n${trs('Warehouse stock will be set to the entered "after" values.')}`,
        async () => {
            try {
                ui.LoadingOverlay.show(trs('Processing…'));
                const r = await apiCall('process_correction_doc', {
                    nm_zpd:  doc.nm_zp,
                    user_id: appState.user?.user_id ?? 1,
                });
                if (r.success) {
                    ui.Dialog.alert(trs('Processing complete'), trs('Document №{num} processed.').replace('{num}', docNum));
                    if (typeof onDone === 'function') onDone();
                } else {
                    ui.Dialog.alert(trs('Processing error'), r.error || trs('Unknown error'));
                }
            } catch (e) {
                ui.Dialog.alert(trs('Processing error'), e.message);
            }
            finally {
                ui.LoadingOverlay.hide();
            }
        }
    );
}

/**
 * OBRYCND — обработка уценки/переоценки (kd_op=9).
 * Переоценивает партии ms_skl: старая партия → kol_tk=0,
 * новая партия с ценой sm_op, запись движения в ms_ops.
 */
export function processDiscount(doc, onDone) {
    if (!doc?.nm_zp) { ui.Dialog.alert(trs('Processing'), trs('Document not loaded')); return; }
    const docNum  = doc.document_code ?? doc.kd_dk ?? '';
    const docDate = doc.document_date ?? doc.dt_dk ?? '';
    ui.Dialog.confirm(
        `${trs('PROCESS REVALUATION')} №${docNum}  ${docDate}?\n\n${trs('Stock batches will be repriced.')}`,
        async () => {
            try {
                ui.LoadingOverlay.show(trs('Processing…'));
                const r = await apiCall('process_dis_dok', {
                    nm_zpd:  doc.nm_zp,
                    user_id: appState.user?.user_id ?? 1,
                });
                if (r.success) {
                    ui.Dialog.alert(trs('Processing complete'), trs('Document №{num} processed.\nLines: {lines}').replace('{num}', docNum).replace('{lines}', r.processed ?? ''));
                    if (typeof onDone === 'function') onDone();
                } else {
                    ui.Dialog.alert(trs('Processing error'), r.error || trs('Unknown error'));
                }
            } catch (e) {
                ui.Dialog.alert(trs('Processing error'), e.message);
            }
            finally {
                ui.LoadingOverlay.hide();
            }
        }
    );
}

/**
 * Универсальный диспетчер — вызывается из кнопки "Processing" в тулбаре.
 * Определяет нужную функцию по kd_op документа.
 */
export function processDocument(doc, onDone) {
    const kdOp = String(doc?.kd_op ?? '');
    const dispatch = {
        '1': processReceiving,
        '2': processExpenditure,
        '5': processExpenditure,
        '3': processCash,
        // pr_ch=70 Correction и 71 Manufacture делят kd_op=7, но обрабатываются
        // по-разному (см. database/correction.php vs process_workshop_doc).
        '7': Number(doc?.pr_ch) === 70 ? processCorrection : processWorkshop,
        '9': processDiscount,
    };
    const fn = dispatch[kdOp];
    if (fn) {
        fn(doc, () => {
            if (typeof onDone === 'function') onDone();
            checkEvents();
        });
    } else {
        ui.Dialog.alert(trs('Processing'), trs('Processing not implemented for operation type {type}').replace('{type}', kdOp));
    }
}
