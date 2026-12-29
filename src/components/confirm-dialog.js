// Diálogo para confirmar una acción delicada, como desactivar. La página hace el
// pedido y muestra el resultado.
import { createNode } from '../core/dom.js';
import { openModal } from './modal.js';

/**
 * Arma el diálogo sin mostrarlo.
 *
 * @param {string} titleText
 * @param {string} warningText
 * @param {string} confirmText
 */
function createDialog(titleText, warningText, confirmText) {
  const title = createNode('h2', 'dialog__title', titleText);
  title.id = 'confirm-dialog-title';
  const warning = createNode('p', 'dialog__body', warningText);
  warning.id = 'confirm-dialog-warning';

  const confirmButton = createNode('button', 'button button--danger', confirmText);
  confirmButton.type = 'button';
  const cancelButton = createNode('button', 'button', 'Cancelar');
  cancelButton.type = 'button';
  const actions = createNode('div', 'dialog__actions', confirmButton, cancelButton);

  const dialog = createNode('div', 'dialog', title, warning, actions);
  dialog.setAttribute('aria-labelledby', title.id);
  dialog.setAttribute('aria-describedby', warning.id);
  return { dialog, confirmButton, cancelButton };
}

/**
 * @param {ReturnType<typeof createDialog>} parts
 * @param {boolean} isBusy
 * @param {string} text El del botón que confirma.
 */
function setBusy({ confirmButton, cancelButton }, isBusy, text) {
  confirmButton.disabled = isBusy;
  confirmButton.setAttribute('aria-busy', String(isBusy));
  confirmButton.textContent = text;
  // Con disabled perdería el foco si lo tiene; no cerrar lo asegura canClose.
  cancelButton.setAttribute('aria-disabled', String(isBusy));
}

/**
 * Pide confirmar y, si la persona acepta, hace el pedido. Mientras responde no
 * se puede cerrar; después se cierra solo, haya salido bien o mal.
 *
 * @template T
 * @param {object} options
 * @param {string} options.title
 * @param {string} options.warning Qué pasa si acepta.
 * @param {string} options.confirmText Botón que confirma, como «Desactivar».
 * @param {string} options.busyText El mismo botón mientras responde la API.
 * @param {HTMLElement} options.opener Recibe el foco al cerrar.
 * @param {() => Promise<T>} options.onConfirm Hace el pedido.
 * @returns {Promise<T|null>} Lo que dio onConfirm, también si es un error; null
 *     si se canceló.
 */
export function openConfirmDialog({ title, warning, confirmText, busyText, opener, onConfirm }) {
  const parts = createDialog(title, warning, confirmText);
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
      setBusy(parts, true, busyText);
      // El botón desactivado pierde el foco: así se queda en el diálogo.
      dialog.focus();
      request = onConfirm();
      // Aquí solo se espera: si falla, el error lo recibe quien abrió el diálogo.
      await Promise.allSettled([request]);
      setBusy(parts, false, confirmText);
      close();
    }

    confirmButton.addEventListener('click', confirm);
    cancelButton.addEventListener('click', close);
  });
}
