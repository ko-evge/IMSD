/**
 * orders.js — точка входа для окна заказов (F3).
 * Orders = «нам заказали» (см. OrdersDialog.js). Справочная подсистема,
 * не документ прямого действия.
 */

let instance = null;

export function showOrdersList() {
  import('./OrdersDialog.js').then(({ OrdersDialog }) => {
    (instance ??= new OrdersDialog()).show();
  });
}
