// Página de perfil: muestra los datos de la persona y le permite cambiar su
// contraseña.
import { initPasswordForm } from '../components/password-form.js';
import { createCardHeader, createUserData } from '../components/user-card.js';
import { createNode } from '../core/dom.js';
import { guardPage } from '../core/guard.js';
import { renderIcons } from '../core/icons.js';
import { initLogout } from '../core/logout.js';
import { initMobileMenu } from '../core/mobile-menu.js';
import { paths } from '../core/paths.js';
import { getRole } from '../core/roles.js';

const SUCCESS_MESSAGE = 'La contraseña quedó cambiada. Se cerraron sus otras sesiones.';

const CORRECTION_MESSAGE =
  'Si hay un error en sus datos, pídale a un administrador que lo corrija.';

const form = document.querySelector('#password-form');
const success = document.querySelector('#password-success');

/**
 * Dice cómo se corrigen los datos: aquí solo se leen.
 *
 * @param {boolean} isAdmin
 * @returns {HTMLElement}
 */
function createDataHelp(isAdmin) {
  if (!isAdmin) return createNode('p', 'user-card__help', CORRECTION_MESSAGE);

  const link = createNode('a', '', 'Cuentas');
  link.href = paths.users();
  return createNode('p', 'user-card__help', 'Sus datos se cambian en ', link, '.');
}

/**
 * @param {import('../api/auth.js').User} user
 */
function showCard(user) {
  const { label, description } = getRole(user.role);
  const data = createUserData([
    { label: 'Correo', value: user.email },
    { label: 'Rol', value: label, help: description },
  ]);
  document
    .querySelector('#profile-card')
    .append(
      createCardHeader(user, 'profile-name'),
      createNode('div', 'user-card__section', data, createDataHelp(user.role === 'admin'))
    );
}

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
showCard(user);
renderIcons();
initLogout();
initMobileMenu();
initPasswordForm(form, showSuccess);
// Un intento nuevo no debe verse junto al aviso del anterior.
form.addEventListener('submit', hideSuccess);
