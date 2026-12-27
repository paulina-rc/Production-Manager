// Sesión: iniciarla, saber quién la tiene, cerrarla y cambiar la contraseña
// propia. El contrato está en docs/api/sesion.md.
import { api, clearCsrfToken, setCsrfToken } from './http.js';

/**
 * @typedef {object} User
 * @property {number} id
 * @property {string} full_name
 * @property {string} email
 * @property {'admin'|'professor'|'administration'} role
 * @property {boolean} must_change_password Con true, debe cambiar la contraseña
 *     temporal antes de usar el resto del sistema.
 */

/**
 * @typedef {object} SessionData
 * @property {User} user
 * @property {string} csrf_token Ya quedó guardado; la página no lo necesita.
 */

/**
 * @param {{data: SessionData}} response
 * @returns {SessionData}
 */
function saveToken({ data }) {
  setCsrfToken(data.csrf_token);
  return data;
}

/**
 * Inicia sesión.
 *
 * @param {object} credentials
 * @param {string} credentials.email
 * @param {string} credentials.password
 * @returns {Promise<SessionData>}
 * @throws {import('./http.js').ApiError} invalid_credentials,
 *     temporary_password_expired, too_many_requests o validation_failed.
 */
export async function login({ email, password }) {
  return saveToken(await api.post('/session', { email, password }));
}

/**
 * Da el usuario actual y recupera el token CSRF, que se pierde en cada carga de
 * página. Se llama al cargar, antes de cualquier POST o PATCH.
 *
 * @returns {Promise<SessionData>}
 * @throws {import('./http.js').ApiError} unauthenticated si no hay sesión, o
 *     temporary_password_expired.
 */
export async function current() {
  return saveToken(await api.get('/session'));
}

/**
 * Cierra la sesión de este navegador. Si falla, conserva el token para poder
 * intentarlo de nuevo.
 *
 * @returns {Promise<null>}
 * @throws {import('./http.js').ApiError}
 */
export async function logout() {
  await api.post('/session/logout');
  clearCsrfToken();
  return null;
}

/**
 * Cambia la contraseña propia. Cierra las demás sesiones de la persona; esta
 * sigue abierta, con un token nuevo.
 *
 * @param {object} passwords
 * @param {string} passwords.current_password
 * @param {string} passwords.new_password
 * @returns {Promise<SessionData>}
 * @throws {import('./http.js').ApiError} validation_failed, con el mensaje de
 *     cada contraseña en fields.
 */
export async function changePassword({ current_password, new_password }) {
  return saveToken(await api.post('/session/password', { current_password, new_password }));
}
