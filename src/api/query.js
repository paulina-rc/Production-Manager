// Arma la consulta de las listas de la API: ?role=admin&page=2.

/**
 * Arma la consulta sin los filtros vacíos. Un false sí es un valor: en
 * is_active, pide lo inactivo.
 *
 * @param {Record<string, string|number|boolean|null|undefined>} filters
 * @returns {string} Con el ? inicial, o vacía si no hay filtros.
 */
export function buildQuery(filters) {
  const used = Object.entries(filters).filter(([, value]) => (value ?? '') !== '');
  return used.length > 0 ? `?${new URLSearchParams(used)}` : '';
}
