// Diálogo modal: lo abre sobre la página, mantiene el foco adentro y lo cierra.
//
// Cada diálogo arma su contenido, con las clases de src/css/dialog.css, y aquí
// está lo que todos hacen igual.

const FOCUSABLE = [
  'a[href]',
  'button:not(:disabled)',
  'input:not(:disabled)',
  'select:not(:disabled)',
  'textarea:not(:disabled)',
].join(', ');

/**
 * Mantiene el foco dentro del diálogo: después del último control sigue el
 * primero, y al revés.
 *
 * @param {KeyboardEvent} event
 * @param {HTMLElement} dialog
 */
function trapFocus(event, dialog) {
  const controls = [...dialog.querySelectorAll(FOCUSABLE)];
  const first = controls[0];
  const last = controls[controls.length - 1];
  const edge = event.shiftKey ? first : last;
  const focused = document.activeElement;
  if (controls.includes(focused) && focused !== edge) return;

  event.preventDefault();
  (event.shiftKey ? last : first).focus();
}

/**
 * Abre un diálogo. Escape lo cierra; sus botones lo cierran con la función que
 * devuelve. Al cerrarlo sale del documento.
 *
 * @param {object} options
 * @param {HTMLElement} options.dialog Elemento con la clase dialog. Lleva al
 *     menos un botón, y un título al que apunta su aria-labelledby.
 * @param {HTMLElement} options.initialFocus Recibe el foco al abrir.
 * @param {HTMLElement} options.opener Recibe el foco al cerrar.
 * @param {() => void} [options.onClose] Se llama una vez al cerrar, antes de
 *     quitar el diálogo.
 * @param {boolean} [options.closeOnOutsideClick] Con true, un clic en el fondo
 *     también lo cierra. Por defecto no, para no perder lo que muestra.
 * @param {() => boolean} [options.canClose] Se consulta cada vez que algo
 *     intenta cerrarlo. Mientras dé false, nada lo cierra, tampoco la función
 *     que se devuelve: sirve para esperar un pedido en curso. Por defecto,
 *     siempre se puede cerrar.
 * @returns {() => void} Cierra el diálogo, si canClose lo permite.
 */
export function openModal({
  dialog,
  initialFocus,
  opener,
  onClose,
  closeOnOutsideClick = false,
  canClose = () => true,
}) {
  const overlay = document.createElement('div');
  overlay.className = 'dialog-overlay';
  overlay.append(dialog);

  dialog.setAttribute('role', 'dialog');
  dialog.setAttribute('aria-modal', 'true');
  // Al hacer clic en el texto, el foco se queda en el diálogo.
  dialog.tabIndex = -1;

  function close() {
    if (!canClose()) return;

    document.removeEventListener('keydown', handleKeydown);
    onClose?.();
    overlay.remove();
    opener.focus();
  }

  function handleKeydown(event) {
    if (event.key === 'Escape') close();
    if (event.key === 'Tab') trapFocus(event, dialog);
  }

  // En document, para que respondan aunque el foco no esté en un control.
  document.addEventListener('keydown', handleKeydown);
  overlay.addEventListener('mousedown', (event) => {
    if (event.target !== overlay) return;
    // Un clic en el fondo quitaría el foco del diálogo.
    event.preventDefault();
    if (closeOnOutsideClick) close();
  });

  document.body.append(overlay);
  initialFocus.focus();
  return close;
}
