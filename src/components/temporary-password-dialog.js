// Diálogo que muestra una contraseña temporal recién generada, una sola vez.
//
// La contraseña solo está en el texto del diálogo mientras se ve: al cerrarlo
// se borra. No se guarda en el navegador ni en ningún atributo.
import { createNode } from '../core/dom.js';
import { renderIcons } from '../core/icons.js';
import { openModal } from './modal.js';

const INSTRUCTIONS =
  'Cópiela ahora: no se vuelve a mostrar. Vence en 72 horas y al entrar hay que cambiarla.';
const COPIED_MESSAGE = 'La contraseña quedó copiada.';
const COPY_ERROR_MESSAGE = 'No se pudo copiar. Selecciónela y cópiela a mano.';

/**
 * @param {string} className
 * @param {...(Node|string)} children
 * @returns {HTMLButtonElement}
 */
function createButton(className, ...children) {
  const button = createNode('button', className, ...children);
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
  const body = createNode('div', 'dialog__body', instructions, passwordText, status, error);

  const copyLabel = createNode('span', '', 'Copiar');
  const icon = document.createElement('span');
  icon.dataset.icon = 'copy';
  const copyButton = createButton('button button--primary', icon, copyLabel);
  const closeButton = createButton('button', 'Cerrar');
  const actions = createNode('div', 'dialog__actions', copyButton, closeButton);

  const dialog = createNode('div', 'dialog', title, body, actions);
  dialog.setAttribute('aria-labelledby', title.id);
  dialog.setAttribute('aria-describedby', instructions.id);
  renderIcons(dialog);

  return { dialog, passwordText, status, error, copyButton, copyLabel, closeButton };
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
    const close = openModal({
      dialog: parts.dialog,
      initialFocus: parts.copyButton,
      opener,
      onClose() {
        parts.passwordText.textContent = '';
        resolve();
      },
    });

    parts.copyButton.addEventListener('click', () => copyPassword(parts));
    parts.closeButton.addEventListener('click', close);
  });
}
