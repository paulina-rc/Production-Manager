// Botones de «Cerrar sesión»: el del menú lateral y el del panel «Más».
import { logout } from '../api/auth.js';
import { ApiError } from '../api/http.js';
import { paths } from './paths.js';

const UNEXPECTED_MESSAGE = 'No se pudo cerrar la sesión. Intente de nuevo.';

let errorNotice = null;

/**
 * El aviso queda hasta el siguiente intento: en una computadora compartida, la
 * persona debe notar que su sesión sigue abierta.
 *
 * @param {string} message
 */
function showError(message) {
  errorNotice = document.createElement('div');
  errorNotice.className = 'toast';
  errorNotice.setAttribute('role', 'alert');
  errorNotice.textContent = message;
  document.body.append(errorNotice);
}

/**
 * @param {HTMLButtonElement} button
 */
async function handleLogout(button) {
  errorNotice?.remove();
  button.disabled = true;

  try {
    await logout();
  } catch (error) {
    // Con un 401 la sesión ya estaba cerrada, que es lo que se quería.
    if (!(error instanceof ApiError && error.status === 401)) {
      if (!(error instanceof ApiError)) console.error(error);
      showError(error instanceof ApiError ? error.message : UNEXPECTED_MESSAGE);
      button.disabled = false;
      // Al desactivarlo perdió el foco.
      button.focus();
      return;
    }
  }

  location.replace(paths.login());
}

/**
 * Activa cada <button data-logout> de la página. Es un botón y no un enlace
 * porque ejecuta una acción.
 */
export function initLogout() {
  for (const button of document.querySelectorAll('button[data-logout]')) {
    button.addEventListener('click', () => handleLogout(button));
  }
}
