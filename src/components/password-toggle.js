// Botón para ver u ocultar lo escrito en un campo de contraseña.
import { renderIcons } from '../core/icons.js';

/**
 * Pone el campo y su botón en el mismo estado.
 *
 * @param {HTMLInputElement} input
 * @param {HTMLButtonElement} button
 * @param {boolean} isVisible
 */
function setVisible(input, button, isVisible) {
  input.type = isVisible ? 'text' : 'password';
  button.setAttribute('aria-label', isVisible ? 'Ocultar la contraseña' : 'Mostrar la contraseña');

  const icon = document.createElement('span');
  icon.dataset.icon = isVisible ? 'hide-password' : 'show-password';
  button.replaceChildren(icon);
  renderIcons(button);
}

/**
 * Agrega el botón después del campo. El contenedor lleva access__control y
 * access__control--password, que ubican el botón y le dejan lugar.
 *
 * @param {HTMLInputElement} input Campo con type="password", dentro de un form.
 */
export function addPasswordToggle(input) {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'access__toggle';
  button.dataset.passwordToggle = '';
  setVisible(input, button, false);
  input.after(button);

  button.addEventListener('click', () => {
    setVisible(input, button, input.type === 'password');
  });

  // Al enviar vuelve a ocultarse: así no queda a la vista mientras responde la
  // API, y el navegador reconoce el campo para guardar la contraseña.
  const hide = () => setVisible(input, button, false);
  input.form.addEventListener('submit', hide);
  // Con el botón de atrás, la página puede volver tal como quedó.
  window.addEventListener('pageshow', hide);
}
