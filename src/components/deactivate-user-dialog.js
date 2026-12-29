// Diálogo para confirmar que se desactiva una cuenta. La página hace el pedido
// y muestra el resultado.
import { openConfirmDialog } from './confirm-dialog.js';

const WARNING =
  'Perderá el acceso de inmediato y se cerrarán sus sesiones abiertas. Podrá volver a entrar cuando la active.';

/**
 * @template T
 * @param {object} options
 * @param {string} options.name De quién es la cuenta.
 * @param {HTMLElement} options.opener Recibe el foco al cerrar.
 * @param {() => Promise<T>} options.onConfirm Hace el pedido.
 * @returns {Promise<T|null>} Lo que dio onConfirm, también si es un error; null
 *     si se canceló.
 */
export function confirmDeactivation({ name, opener, onConfirm }) {
  return openConfirmDialog({
    title: `Desactivar a ${name}`,
    warning: WARNING,
    confirmText: 'Desactivar',
    busyText: 'Desactivando…',
    opener,
    onConfirm,
  });
}
