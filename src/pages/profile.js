// Página de perfil: muestra los datos de la persona y le permite cambiar su
// contraseña.
import { initPasswordForm } from '../components/password-form.js';
import { guardPage } from '../core/guard.js';
import { renderIcons } from '../core/icons.js';
import { initLogout } from '../core/logout.js';

const SUCCESS_MESSAGE = 'La contraseña quedó cambiada. Se cerraron sus otras sesiones.';

const form = document.querySelector('#password-form');
const success = document.querySelector('#password-success');

function hideSuccess() {
  success.hidden = true;
}

/**
 * Lleva el foco al aviso: queda a la vista aunque el formulario sea largo, y el
 * lector de pantalla lo lee.
 */
function showSuccess() {
  success.textContent = SUCCESS_MESSAGE;
  success.hidden = false;
  success.focus();
}

const user = await guardPage();

// Solo evita mostrar un enlace que no serviría: el permiso lo revisa la API.
if (user.role !== 'admin') {
  for (const link of document.querySelectorAll('[data-admin-only]')) link.remove();
}

document.querySelector('#profile-name').textContent = user.full_name;
document.querySelector('#profile-email').textContent = user.email;
renderIcons();
initLogout();
initPasswordForm(form, showSuccess);
// Un intento nuevo no debe verse junto al aviso del anterior.
form.addEventListener('submit', hideSuccess);
