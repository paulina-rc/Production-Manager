// Diálogo para confirmar que se desactiva una cuenta. La página hace el pedido
// y muestra el resultado.
import { openModal } from './modal.js';

const WARNING =
  'Perderá el acceso de inmediato y se cerrarán sus sesiones abiertas. Podrá volver a entrar cuando la active.';

/**
 * @param {string} tag
 * @param {string} className
 * @param {string} [text] Entra como texto, nunca como HTML.
 * @returns {HTMLElement}
 */
function createNode(tag, className, text = '') {
  const node = document.createElement(tag);
  node.className = className;
  node.textContent = text;
  return node;
}

/**
 * Arma el diálogo sin mostrarlo.
 *
 * @param {string} name
 */
function createDialog(name) {
  const title = createNode('h2', 'dialog__title', `Desactivar a ${name}`);
  title.id = 'deactivate-user-title';
  const warning = createNode('p', 'dialog__body', WARNING);
  warning.id = 'deactivate-user-warning';

  const confirmButton = createNode('button', 'button button--danger', 'Desactivar');
  confirmButton.type = 'button';
  const cancelButton = createNode('button', 'button', 'Cancelar');
  cancelButton.type = 'button';
  const actions = createNode('div', 'dialog__actions');
  actions.append(confirmButton, cancelButton);

  const dialog = createNode('div', 'dialog deactivate-user');
  dialog.setAttribute('aria-labelledby', title.id);
  dialog.setAttribute('aria-describedby', warning.id);
  dialog.append(title, warning, actions);
  return { dialog, confirmButton, cancelButton };
}

/**
 * @param {ReturnType<typeof createDialog>} parts
 * @param {boolean} isBusy
 */
function setBusy({ confirmButton, cancelButton }, isBusy) {
  confirmButton.disabled = isBusy;
  confirmButton.setAttribute('aria-busy', String(isBusy));
  confirmButton.textContent = isBusy ? 'Desactivando…' : 'Desactivar';
  // Con disabled perdería el foco si lo tiene; no cerrar lo asegura canClose.
  cancelButton.setAttribute('aria-disabled', String(isBusy));
}

/**
 * Pide confirmar y, si la persona acepta, hace el pedido. Mientras responde no
 * se puede cerrar; después se cierra solo, haya salido bien o mal.
 *
 * @template T
 * @param {object} options
 * @param {string} options.name De quién es la cuenta.
 * @param {HTMLElement} options.opener Recibe el foco al cerrar.
 * @param {() => Promise<T>} options.onConfirm Hace el pedido.
 * @returns {Promise<T|null>} Lo que dio onConfirm, también si es un error; null
 *     si se canceló.
 */
export function confirmDeactivation({ name, opener, onConfirm }) {
  const parts = createDialog(name);
  const { dialog, confirmButton, cancelButton } = parts;

  return new Promise((resolve) => {
    let request = null;
    const close = openModal({
      dialog,
      initialFocus: cancelButton,
      opener,
      onClose() {
        resolve(request);
      },
      canClose: () => !confirmButton.disabled,
    });

    async function confirm() {
      setBusy(parts, true);
      // El botón desactivado pierde el foco: así se queda en el diálogo.
      dialog.focus();
      request = onConfirm();
      // Aquí solo se espera: si falla, el error lo recibe quien abrió el diálogo.
      await Promise.allSettled([request]);
      setBusy(parts, false);
      close();
    }

    confirmButton.addEventListener('click', confirm);
    cancelButton.addEventListener('click', close);
  });
}
