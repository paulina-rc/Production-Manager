// Producciones: listar, ver, registrar y editar, y la lista de personas que usan el
// formulario y los filtros. El contrato está en docs/api/producciones.md.
//
// Además de los errores que dice cada función, todas pueden dar unauthenticated,
// temporary_password_expired y password_change_required; las que cambian datos,
// también csrf_invalid.
import { api } from './http.js';
import { buildQuery } from './query.js';

/** @typedef {import('./catalogs.js').ListMeta} ListMeta */

/**
 * @typedef {object} Production
 * @property {number} id
 * @property {string} code Como PM-0007; no cambia.
 * @property {string} production_date Solo el día, en YYYY-MM-DD.
 * @property {{id: number, name: string}} product
 * @property {{id: number, name: string, school_year: number}} section
 * @property {string} quantity Con punto y dos decimales, como 12.50.
 * @property {Pick<import('./catalogs.js').Unit, 'id'|'name'|'symbol'|'allows_decimals'>} unit
 *     La que tenía el producto al registrar; puede no ser la de ahora.
 * @property {string} raw_materials
 * @property {{id: number, full_name: string}} registered_by
 * @property {{id: number, full_name: string}} processed_by
 * @property {'registered'|'edited'} status
 * @property {boolean} can_edit Solo sirve para mostrar el botón: el permiso lo
 *     revisa la API.
 * @property {string} created_at En UTC.
 * @property {string} updated_at En UTC.
 */

/**
 * Los datos que se mandan al registrar. Un campo sin llenar va en '' y la API
 * responde su mensaje.
 *
 * @typedef {object} ProductionData
 * @property {string} production_date En YYYY-MM-DD.
 * @property {number|''} product_id
 * @property {number|''} section_id Del mismo año que la fecha.
 * @property {string} quantity Con punto para los decimales.
 * @property {string} raw_materials
 * @property {number|''} processed_by
 */

/**
 * @typedef {object} Person
 * @property {number} id
 * @property {string} full_name
 * @property {boolean} is_active Si se puede elegir como quien procesó.
 */

/**
 * Da una página de producciones, de la fecha más nueva a la más vieja.
 *
 * @param {object} [filters] Los vacíos no se mandan.
 * @param {string} [filters.date_from] En YYYY-MM-DD, incluido.
 * @param {string} [filters.date_to] En YYYY-MM-DD, incluido.
 * @param {number|string} [filters.product_id]
 * @param {number|string} [filters.section_id]
 * @param {'registered'|'edited'|''} [filters.status]
 * @param {number|string} [filters.person_id] Quien la registró o la procesó.
 * @param {number|string} [filters.page] Desde 1.
 * @param {number|string} [filters.per_page] De 1 a 100; 50 si no se indica.
 * @returns {Promise<{data: Production[], meta: ListMeta}>}
 * @throws {import('./http.js').ApiError} validation_failed, con el mensaje de
 *     cada filtro en fields.
 */
export async function listProductions({
  date_from,
  date_to,
  product_id,
  section_id,
  status,
  person_id,
  page,
  per_page,
} = {}) {
  const filters = { date_from, date_to, product_id, section_id, status, person_id };
  return api.get(`/productions${buildQuery({ ...filters, page, per_page })}`);
}

/**
 * @param {number|string} id El del registro, no su código PM.
 * @returns {Promise<Production>}
 * @throws {import('./http.js').ApiError} not_found.
 */
export async function getProduction(id) {
  const { data } = await api.get(`/productions/${encodeURIComponent(id)}`);
  return data;
}

/**
 * Registra una producción. La unidad, el código y quién la registra los pone la API.
 *
 * @param {ProductionData} production
 * @returns {Promise<Production>}
 * @throws {import('./http.js').ApiError} bad_request, o validation_failed con el
 *     mensaje de cada campo en fields.
 */
export async function createProduction({
  production_date,
  product_id,
  section_id,
  quantity,
  raw_materials,
  processed_by,
}) {
  const { data } = await api.post('/productions', {
    production_date,
    product_id,
    section_id,
    quantity,
    raw_materials,
    processed_by,
  });
  return data;
}

/**
 * Edita una producción.
 *
 * @param {number|string} id
 * @param {Partial<ProductionData>} changes Solo los campos que cambian, al menos uno.
 * @returns {Promise<Production>} La producción ya cambiada.
 * @throws {import('./http.js').ApiError} not_found; forbidden si un profesor no la
 *     registró; bad_request si no hay nada que cambiar; o validation_failed, con el
 *     mensaje de cada campo en fields.
 */
export async function updateProduction(id, changes) {
  const { data } = await api.patch(`/productions/${encodeURIComponent(id)}`, changes);
  return data;
}

/**
 * Da una página de personas con una cuenta, ordenadas por nombre.
 *
 * @param {object} [filters] Los vacíos no se mandan.
 * @param {boolean|'true'|'false'|''} [filters.is_active]
 * @param {number|string} [filters.page] Desde 1.
 * @param {number|string} [filters.per_page] De 1 a 100; 50 si no se indica.
 * @returns {Promise<{data: Person[], meta: ListMeta}>}
 * @throws {import('./http.js').ApiError} validation_failed, con el mensaje de
 *     cada filtro en fields.
 */
export async function listPeople({ is_active, page, per_page } = {}) {
  return api.get(`/people${buildQuery({ is_active, page, per_page })}`);
}
