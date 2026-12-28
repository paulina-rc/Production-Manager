// Diálogo que muestra una contraseña temporal recién generada, una sola vez.
//
// La contraseña solo está en el texto del diálogo mientras se ve: al cerrarlo
// se borra. No se guarda en el navegador ni en ningún atributo.
import { renderIcons } from '../core/icons.js';

const INSTRUCTIONS =
  'Cópiela ahora: no se vuelve a mostrar. Vence en 72 horas y al entrar hay que cambiarla.';
const COPIED_MESSAGE = 'La contraseña quedó copiada.';
const COPY_ERROR_MESSAGE = 'No se pudo copiar. Selecciónela y cópiela a mano.';

/**
 * @param {string} tag
 * @param {string} className
 * @param {string} [text]
 * @returns {HTMLElement}
 */
function createNode(tag, className, text = '') {
  const node = document.createElement(tag);
  node.className = className;
  node.textContent = text;
  return node;
}

/**
 * @param {string} className
 * @param {string} text
 * @returns {HTMLButtonElement}
 */
function createButton(className, text) {
  const button = createNode('button', className, text);
  button.type = 'button';
  return button;
}

/**
 * Arma el diálogo sin mostrarlo.
 *
 * @param {string} name
 * @param {string} password
 */
function createDialog(name, password) {
  const title = createNode('h2', 'dialog__title', `Contraseña temporal de ${name}`);
  title.id = 'temporary-password-title';
  const instructions = createNode('p', '', INSTRUCTIONS);
  instructions.id = 'temporary-password-instructions';
  const passwordText = createNode('p', 'temporary-password__value', password);
  // Tienen que estar en la página antes de recibir el texto, para que el lector
  // de pantalla lo anuncie.
  const status = createNode('p', 'temporary-password__status');
  status.setAttribute('role', 'status');
  const error = createNode('p', 'message message--error');
  error.setAttribute('role', 'alert');
  error.hidden = true;
  const body = createNode('div', 'dialog__body');
  body.append(instructions, passwordText, status, error);

  const copyLabel = createNode('span', '', 'Copiar');
  const copyButton = createButton('button button--primary', '');
  const icon = document.createElement('span');
  icon.dataset.icon = 'copy';
  copyButton.append(icon, copyLabel);
  const closeButton = createButton('button', 'Cerrar');
  const actions = createNode('div', 'dialog__actions');
  actions.append(copyButton, closeButton);

  const dialog = createNode('div', 'dialog temporary-password');
  dialog.setAttribute('role', 'dialog');
  dialog.setAttribute('aria-modal', 'true');
  dialog.setAttribute('aria-labelledby', title.id);
  dialog.setAttribute('aria-describedby', instructions.id);
  // Al hacer clic en el texto, el foco se queda en el diálogo.
  dialog.tabIndex = -1;
  dialog.append(title, body, actions);

  const overlay = createNode('div', 'dialog-overlay');
  overlay.append(dialog);
  renderIcons(overlay);

  return { overlay, dialog, passwordText, status, error, copyButton, copyLabel, closeButton };
}

/**
 * Copia la contraseña. Si el navegador no deja, la selecciona para copiarla a
 * mano.
 *
 * @param {ReturnType<typeof createDialog>} parts
 */
async function copyPassword({ passwordText, status, error, copyLabel }) {
  try {
    await navigator.clipboard.writeText(passwordText.textContent);
    error.hidden = true;
    error.textContent = '';
    copyLabel.textContent = 'Copiada';
    status.textContent = COPIED_MESSAGE;
  } catch {
    // Pasa si la persona no dio permiso, o sin HTTPS, donde no hay portapapeles.
    status.textContent = '';
    copyLabel.textContent = 'Copiar';
    error.hidden = false;
    error.textContent = COPY_ERROR_MESSAGE;
    getSelection().selectAllChildren(passwordText);
  }
}

/**
 * Mantiene el foco dentro del diálogo: después del último botón sigue el
 * primero, y al revés.
 *
 * @param {KeyboardEvent} event
 * @param {ReturnType<typeof createDialog>} parts
 */
function trapFocus(event, { copyButton, closeButton }) {
  const focused = document.activeElement;
  const isOnButton = focused === copyButton || focused === closeButton;
  const edge = event.shiftKey ? copyButton : closeButton;
  if (isOnButton && focused !== edge) return;

  event.preventDefault();
  (event.shiftKey ? closeButton : copyButton).focus();
}

/**
 * Muestra una contraseña temporal. Se cierra con «Cerrar» o con Escape; un clic
 * fuera no lo cierra, para no perderla sin querer.
 *
 * Quien lo llama no debe guardar la contraseña.
 *
 * @param {object} options
 * @param {string} options.name Nombre de la persona.
 * @param {string} options.password
 * @param {HTMLElement} options.opener Recibe el foco al cerrar.
 * @returns {Promise<void>} Termina al cerrarlo.
 */
export function showTemporaryPassword({ name, password, opener }) {
  const parts = createDialog(name, password);

  return new Promise((resolve) => {
    function close() {
      document.removeEventListener('keydown', handleKeydown);
      parts.passwordText.textContent = '';
      parts.overlay.remove();
      opener.focus();
      resolve();
    }

    function handleKeydown(event) {
      if (event.key === 'Escape') close();
      if (event.key === 'Tab') trapFocus(event, parts);
    }

    // En document, para que respondan aunque el foco no esté en un botón.
    document.addEventListener('keydown', handleKeydown);
    parts.overlay.addEventListener('mousedown', (event) => {
      // Un clic en el fondo quitaría el foco del diálogo.
      if (event.target === parts.overlay) event.preventDefault();
    });
    parts.copyButton.addEventListener('click', () => copyPassword(parts));
    parts.closeButton.addEventListener('click', close);

    document.body.append(parts.overlay);
    parts.copyButton.focus();
  });
}
