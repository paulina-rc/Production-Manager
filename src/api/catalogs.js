// Catálogos: listar, crear y editar unidades, productos y secciones. Los tres
// roles los listan; crear y editar es solo para Admin. El contrato está en
// docs/api/catalogos.md.
//
// Además de los errores que dice cada función, todas pueden dar unauthenticated,
// temporary_password_expired y password_change_required; las que cambian datos,
// también forbidden y csrf_invalid.
import { api } from './http.js';
import { buildQuery } from './query.js';

/**
 * @typedef {object} Unit
 * @property {number} id
 * @property {string} name
 * @property {string} symbol Abreviatura que acompaña a la cantidad.
 * @property {boolean} allows_decimals Si la cantidad puede llevar decimales.
 * @property {boolean} is_active Si se puede elegir.
 * @property {number} product_count Productos que la tienen como unidad habitual,
 *     activos e inactivos.
 * @property {string} created_at En UTC.
 */

/**
 * @typedef {object} Product
 * @property {number} id
 * @property {string} name
 * @property {number} default_unit_id Id de su unidad habitual.
 * @property {Pick<Unit, 'id'|'name'|'symbol'|'allows_decimals'>} unit Esa unidad.
 * @property {boolean} is_active Si se puede elegir en un registro nuevo.
 * @property {number} production_count Producciones que lo usan.
 * @property {string} created_at En UTC.
 */

/**
 * @typedef {object} Section
 * @property {number} id
 * @property {string} name Nombre libre, como 10-3 o 7-A.
 * @property {number} school_year Curso lectivo.
 * @property {boolean} is_active Si se puede elegir en un registro nuevo.
 * @property {number} production_count Producciones que la usan.
 * @property {string} created_at En UTC.
 */

/**
 * @typedef {object} ListMeta
 * @property {number} page
 * @property {number} per_page
 * @property {number} total
 */

/**
 * Da una página de unidades, activas e inactivas, ordenadas por nombre.
 *
 * @param {object} [filters] Los vacíos no se mandan.
 * @param {boolean|'true'|'false'|''} [filters.is_active]
 * @param {number|string} [filters.page] Desde 1.
 * @param {number|string} [filters.per_page] De 1 a 100; 50 si no se indica.
 * @returns {Promise<{data: Unit[], meta: ListMeta}>}
 * @throws {import('./http.js').ApiError} validation_failed, con el mensaje de
 *     cada filtro en fields.
 */
export async function listUnits({ is_active, page, per_page } = {}) {
  return api.get(`/units${buildQuery({ is_active, page, per_page })}`);
}

/**
 * Crea una unidad activa.
 *
 * @param {object} unit
 * @param {string} unit.name
 * @param {string} unit.symbol
 * @param {boolean} unit.allows_decimals
 * @returns {Promise<Unit>}
 * @throws {import('./http.js').ApiError} bad_request, o validation_failed con el
 *     mensaje de cada campo en fields, también si el nombre o la abreviatura ya
 *     se usan.
 */
export async function createUnit({ name, symbol, allows_decimals }) {
  const { data } = await api.post('/units', { name, symbol, allows_decimals });
  return data;
}

/**
 * Edita una unidad, la activa o la desactiva.
 *
 * @param {number|string} id
 * @param {object} changes Solo los campos que cambian, al menos uno.
 * @param {string} [changes.name]
 * @param {string} [changes.symbol]
 * @param {boolean} [changes.allows_decimals]
 * @param {boolean} [changes.is_active]
 * @returns {Promise<Unit>} La unidad ya cambiada.
 * @throws {import('./http.js').ApiError} not_found; bad_request si no hay nada
 *     que cambiar; validation_failed, con el mensaje de cada campo en fields;
 *     unit_in_use (409) si se desactiva y algún producto activo la usa; o
 *     unit_has_decimals (409) si se le quitan los decimales y ya tiene cantidades
 *     con decimales.
 */
export async function updateUnit(id, changes) {
  const { data } = await api.patch(`/units/${encodeURIComponent(id)}`, changes);
  return data;
}

/**
 * Da una página de productos, activos e inactivos, ordenados por nombre.
 *
 * @param {object} [filters] Los vacíos no se mandan.
 * @param {boolean|'true'|'false'|''} [filters.is_active]
 * @param {string} [filters.q] Texto que se busca en el nombre.
 * @param {number|string} [filters.page] Desde 1.
 * @param {number|string} [filters.per_page] De 1 a 100; 50 si no se indica.
 * @returns {Promise<{data: Product[], meta: ListMeta}>}
 * @throws {import('./http.js').ApiError} validation_failed, con el mensaje de
 *     cada filtro en fields.
 */
export async function listProducts({ is_active, q, page, per_page } = {}) {
  return api.get(`/products${buildQuery({ is_active, q, page, per_page })}`);
}

/**
 * Crea un producto activo.
 *
 * @param {object} product
 * @param {string} product.name
 * @param {number} product.default_unit_id Id de una unidad activa.
 * @returns {Promise<Product>}
 * @throws {import('./http.js').ApiError} bad_request, o validation_failed con el
 *     mensaje de cada campo en fields, también si el nombre ya se usa o la unidad
 *     está inactiva.
 */
export async function createProduct({ name, default_unit_id }) {
  const { data } = await api.post('/products', { name, default_unit_id });
  return data;
}

/**
 * Edita un producto, lo activa o lo desactiva.
 *
 * @param {number|string} id
 * @param {object} changes Solo los campos que cambian, al menos uno.
 * @param {string} [changes.name]
 * @param {number} [changes.default_unit_id]
 * @param {boolean} [changes.is_active]
 * @returns {Promise<Product>} El producto ya cambiado.
 * @throws {import('./http.js').ApiError} not_found; bad_request si no hay nada
 *     que cambiar; validation_failed, con el mensaje de cada campo en fields; o
 *     unit_inactive (409) si se activa y su unidad está inactiva.
 */
export async function updateProduct(id, changes) {
  const { data } = await api.patch(`/products/${encodeURIComponent(id)}`, changes);
  return data;
}

/**
 * Da una página de secciones, activas e inactivas: primero el curso lectivo más
 * nuevo. En cada uno van antes las que empiezan con número, por ese número y luego
 * por el que sigue al guion; después las demás, por nombre.
 *
 * @param {object} [filters] Los vacíos no se mandan.
 * @param {number|string} [filters.school_year]
 * @param {boolean|'true'|'false'|''} [filters.is_active]
 * @param {number|string} [filters.page] Desde 1.
 * @param {number|string} [filters.per_page] De 1 a 100; 50 si no se indica.
 * @returns {Promise<{data: Section[], meta: ListMeta}>}
 * @throws {import('./http.js').ApiError} validation_failed, con el mensaje de
 *     cada filtro en fields.
 */
export async function listSections({ school_year, is_active, page, per_page } = {}) {
  return api.get(`/sections${buildQuery({ school_year, is_active, page, per_page })}`);
}

/**
 * Crea una sección activa.
 *
 * @param {object} section
 * @param {string} section.name
 * @param {number} section.school_year Después no se puede cambiar.
 * @returns {Promise<Section>}
 * @throws {import('./http.js').ApiError} bad_request, o validation_failed con el
 *     mensaje de cada campo en fields, también si ya existe en ese curso lectivo.
 */
export async function createSection({ name, school_year }) {
  const { data } = await api.post('/sections', { name, school_year });
  return data;
}

/**
 * Corrige el nombre de una sección, la activa o la desactiva.
 *
 * @param {number|string} id
 * @param {object} changes Solo los campos que cambian, al menos uno.
 * @param {string} [changes.name]
 * @param {boolean} [changes.is_active]
 * @returns {Promise<Section>} La sección ya cambiada.
 * @throws {import('./http.js').ApiError} not_found; bad_request si no hay nada
 *     que cambiar; o validation_failed, con el mensaje de cada campo en fields.
 */
export async function updateSection(id, changes) {
  const { data } = await api.patch(`/sections/${encodeURIComponent(id)}`, changes);
  return data;
}
