/**
 * Перевод строк самого UIKit («Apply», «No results», «Page 1 of 3»…).
 * UIKit не зависит от приложения: по умолчанию строки остаются как есть, а приложение
 * подключает свой переводчик один раз: setTranslator(trs). Подстановки — «{n}» через replace у вызывающего.
 */
let _t = (s) => s;

export function setTranslator(fn) {
  _t = typeof fn === 'function' ? fn : (s) => s;
}

export function t(s) {
  return _t(s);
}
