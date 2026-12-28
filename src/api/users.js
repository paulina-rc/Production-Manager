// Cuentas: listarlas, crearlas, editarlas y dar contraseñas temporales. Solo
// para Admin. El contrato está en docs/api/cuentas.md.
//
// Además de los errores que dice cada función, todas pueden dar unauthenticated,
// temporary_password_expired, password_change_required y forbidden; las que
// cambian datos, también csrf_invalid.
import { api } from './http.js';

/**
 * @typedef {object} UserAccount
 * @property {number} id
 * @property {string} full_name
 * @property {string} email
 * @property {'admin'|'professor'|'administration'} role
 * @property {boolean} is_active Si la cuenta puede usar el sistema.
 * @property {boolean} must_change_password Con true, debe cambiar la contraseña
 *     temporal al entrar.
 * @property {string|null} temporary_password_expires_at En UTC; null si no tiene
 *     una contraseña temporal.
 * @property {string|null} last_login_at En UTC; null si nunca ha entrado.
 * @property {string} created_at En UTC.
 */

/**
 * La contraseña se muestra una sola vez: la API no la vuelve a dar. No se debe
 * guardar en el navegador.
 *
 * @typedef {object} TemporaryPassword
 * @property {string} temporary_password
 * @property {string} temporary_password_expires_at En UTC.
 */

/**
 * @param {number|string} id
 * @returns {string}
 */
function userEndpoint(id) {
  return `/users/${encodeURIComponent(id)}`;
}

/**
 * Arma la consulta sin los filtros vacíos. Un false sí es un valor: pide las
 * cuentas inactivas.
 *
 * @param {Record<string, string|number|boolean|null|undefined>} filters
 * @returns {string} Con el ? inicial, o vacía si no hay filtros.
 */
function buildQuery(filters) {
  const used = Object.entries(filters).filter(([, value]) => (value ?? '') !== '');
  return used.length > 0 ? `?${new URLSearchParams(used)}` : '';
}

/**
 * Da una página de cuentas, activas e inactivas, ordenadas por nombre.
 *
 * @param {object} [filters] Los vacíos no se mandan.
 * @param {'admin'|'professor'|'administration'|''} [filters.role]
 * @param {boolean|'true'|'false'|''} [filters.is_active]
 * @param {string} [filters.q] Texto que se busca en el nombre y en el correo.
 * @param {number|string} [filters.page] Desde 1.
 * @param {number|string} [filters.per_page] De 1 a 100; 50 si no se indica.
 * @returns {Promise<{data: UserAccount[], meta: {page: number, per_page: number, total: number}}>}
 * @throws {import('./http.js').ApiError} validation_failed, con el mensaje de
 *     cada filtro en fields.
 */
export async function listUsers({ role, is_active, q, page, per_page } = {}) {
  return api.get(`/users${buildQuery({ role, is_active, q, page, per_page })}`);
}

/**
 * Crea una cuenta activa, con una contraseña temporal.
 *
 * @param {object} user
 * @param {string} user.full_name
 * @param {string} user.email
 * @param {'admin'|'professor'|'administration'} user.role
 * @returns {Promise<UserAccount & TemporaryPassword>}
 * @throws {import('./http.js').ApiError} bad_request, o validation_failed con el
 *     mensaje de cada campo en fields, también si el correo ya se usa.
 */
export async function createUser({ full_name, email, role }) {
  const { data } = await api.post('/users', { full_name, email, role });
  return data;
}

/**
 * Da una cuenta, activa o inactiva.
 *
 * @param {number|string} id
 * @returns {Promise<UserAccount>}
 * @throws {import('./http.js').ApiError} not_found.
 */
export async function getUser(id) {
  const { data } = await api.get(userEndpoint(id));
  return data;
}

/**
 * Edita una cuenta, la activa o la desactiva. Desactivarla cierra sus sesiones.
 *
 * @param {number|string} id
 * @param {object} changes Solo los campos que cambian, al menos uno.
 * @param {string} [changes.full_name]
 * @param {string} [changes.email]
 * @param {'admin'|'professor'|'administration'} [changes.role]
 * @param {boolean} [changes.is_active]
 * @returns {Promise<UserAccount>} La cuenta ya cambiada.
 * @throws {import('./http.js').ApiError} not_found; bad_request si no hay nada
 *     que cambiar; validation_failed, con el mensaje de cada campo en fields; o
 *     last_admin (409) si no quedaría un administrador activo.
 */
export async function updateUser(id, changes) {
  const { data } = await api.patch(userEndpoint(id), changes);
  return data;
}

/**
 * Genera otra contraseña temporal para una cuenta. La anterior deja de servir y
 * se cierran sus sesiones.
 *
 * @param {number|string} id
 * @returns {Promise<TemporaryPassword>}
 * @throws {import('./http.js').ApiError} not_found, o forbidden si es la cuenta
 *     propia: esa se cambia con changePassword(), en auth.js.
 */
export async function resetUserPassword(id) {
  const { data } = await api.post(`${userEndpoint(id)}/password`);
  return data;
}
