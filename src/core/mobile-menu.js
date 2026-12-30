// Panel «Más» del menú de celular: lo abre y lo cierra, con un velo que tapa la página.
import { createNode } from './dom.js';

const OPEN_CLASS = 'mobile-sheet--open';

// El mismo ancho en que mobile-nav.css muestra el menú de celular.
const MOBILE_QUERY = '(max-width: 759px)';

/**
 * Activa el botón «Más». No hace nada si la página no lo tiene, como la de ingreso.
 */
export function initMobileMenu() {
  const button = document.querySelector('.mobile-nav [aria-controls="mobile-sheet"]');
  const sheet = document.querySelector('#mobile-sheet');
  if (!button || !sheet) return;

  const layout = document.querySelector('.layout');
  const veil = createNode('div', 'mobile-veil');
  const mobile = matchMedia(MOBILE_QUERY);
  const isOpen = () => sheet.classList.contains(OPEN_CLASS);

  function setOpen(open) {
    sheet.classList.toggle(OPEN_CLASS, open);
    button.setAttribute('aria-expanded', String(open));
    // Lo que tapa el velo tampoco se debe alcanzar con el teclado.
    layout.inert = open;
    if (open) sheet.before(veil);
    else veil.remove();
  }

  button.addEventListener('click', () => setOpen(!isOpen()));

  document.addEventListener('click', (event) => {
    if (isOpen() && !sheet.contains(event.target) && !button.contains(event.target)) setOpen(false);
  });

  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || !isOpen()) return;
    setOpen(false);
    button.focus();
  });

  mobile.addEventListener('change', () => {
    if (!mobile.matches && isOpen()) setOpen(false);
  });
}
