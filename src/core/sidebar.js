// Menú lateral: lo pliega y lo despliega, y recuerda la elección en este
// navegador.

const STORAGE_KEY = 'sidebar-collapsed';
const COLLAPSED_CLASS = 'sidebar--collapsed';

/**
 * @returns {boolean} false si no hay nada guardado.
 */
function readCollapsed() {
  // El navegador puede tener bloqueado el almacenamiento y lanzar un error.
  // Recordar la elección es opcional: el menú debe funcionar igual.
  try {
    return localStorage.getItem(STORAGE_KEY) === 'true';
  } catch {
    return false;
  }
}

/**
 * @param {boolean} collapsed
 */
function saveCollapsed(collapsed) {
  try {
    localStorage.setItem(STORAGE_KEY, String(collapsed));
  } catch {
    // Sin almacenamiento, la elección dura hasta salir de la página.
  }
}

/**
 * Aplica el estado a la vista y a lo que anuncia el lector de pantalla.
 *
 * @param {Element} sidebar
 * @param {Element} toggle
 * @param {boolean} collapsed
 */
function applyState(sidebar, toggle, collapsed) {
  sidebar.classList.toggle(COLLAPSED_CLASS, collapsed);
  toggle.setAttribute('aria-expanded', String(!collapsed));
  toggle.setAttribute('aria-label', collapsed ? 'Desplegar menú' : 'Plegar menú');
}

/**
 * Activa el botón de plegar y aplica el estado guardado. No hace nada si la
 * página no tiene menú, como la de ingreso.
 */
export function initSidebar() {
  const sidebar = document.querySelector('.sidebar');
  const toggle = sidebar?.querySelector('.sidebar__toggle');
  if (!toggle) return;

  applyState(sidebar, toggle, readCollapsed());
  toggle.addEventListener('click', () => {
    const collapsed = !sidebar.classList.contains(COLLAPSED_CLASS);
    applyState(sidebar, toggle, collapsed);
    saveCollapsed(collapsed);
  });
}
