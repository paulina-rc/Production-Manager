// Guardia de las páginas internas: las muestra solo con una sesión válida.
//
// La página empieza con <html data-auth="pending">, y src/css/guard.css la
// oculta. Es una ayuda para la persona, no la protección: los datos los cuida la
// API, que revisa la sesión en cada pedido.
import { current } from '../api/auth.js';
import { ApiError } from '../api/http.js';
import { paths } from './paths.js';

const UNEXPECTED_MESSAGE = 'No se pudo abrir la página. Intente de nuevo.';

/**
 * Va a otra página sin dejar esta en el historial: con el botón de atrás se
 * volvería aquí y se redirigiría otra vez.
 *
 * @param {string} path
 * @returns {Promise<never>} No termina nunca, para que la página no siga
 *     ejecutándose mientras el navegador cambia.
 */
function redirect(path) {
  location.replace(path);
  return new Promise(() => {});
}

/**
 * Muestra el aviso y espera a que la persona pida reintentar.
 *
 * @param {string} message
 * @returns {Promise<void>}
 */
function waitForRetry(message) {
  const container = document.createElement('div');
  container.className = 'guard-error';

  const text = document.createElement('p');
  text.className = 'message message--error';
  text.setAttribute('role', 'alert');
  text.textContent = message;

  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'button button--primary';
  button.textContent = 'Reintentar';

  container.append(text, button);
  document.body.append(container);
  button.focus();

  return new Promise((resolve) => {
    button.addEventListener('click', () => {
      container.remove();
      resolve();
    });
  });
}

/**
 * Pide el usuario actual las veces que haga falta.
 *
 * @returns {Promise<import('../api/auth.js').User>}
 */
async function loadUser() {
  for (;;) {
    try {
      const { user } = await current();
      return user;
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) return redirect(paths.login());
      // Sin conexión o con el servidor fallando no se sabe si hay sesión: no se
      // manda al ingreso, porque ahí tampoco funcionaría.
      if (!(error instanceof ApiError)) console.error(error);
      await waitForRetry(error instanceof ApiError ? error.message : UNEXPECTED_MESSAGE);
    }
  }
}

/**
 * Revisa la sesión y muestra la página. Se llama una vez, al cargar, y antes de
 * pedir otros datos. La página de ingreso no la usa.
 *
 * Antes de mostrarla, si la persona no es Admin, quita los elementos con
 * data-admin-only, como los enlaces del menú que no le servirían. Es solo una
 * ayuda: el permiso lo revisa la API.
 *
 * Solo termina si la persona puede ver la página. Si no puede, redirige; si no
 * se pudo revisar, muestra un aviso con un botón para reintentar.
 *
 * @param {object} [options]
 * @param {boolean} [options.allowPendingPassword] Con true, la página también
 *     se ve si falta cambiar la contraseña temporal.
 * @returns {Promise<import('../api/auth.js').User>}
 */
export async function guardPage({ allowPendingPassword = false } = {}) {
  // La sesión también puede terminar después, en cualquier otro pedido.
  document.addEventListener('api:unauthorized', () => redirect(paths.login()));

  // Con el botón de atrás, el navegador puede mostrar la página tal como quedó,
  // aunque ya se haya cerrado la sesión. Recargarla la revisa de nuevo.
  window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    document.documentElement.dataset.auth = 'pending';
    location.reload();
  });

  const user = await loadUser();
  if (user.must_change_password && !allowPendingPassword) return redirect(paths.newPassword());

  if (user.role !== 'admin') {
    for (const node of document.querySelectorAll('[data-admin-only]')) node.remove();
  }

  document.documentElement.dataset.auth = 'ready';
  return user;
}
