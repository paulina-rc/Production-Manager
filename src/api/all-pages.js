// Trae una lista completa, página por página. Es para los select, que no pueden
// quedar incompletos: la API da como máximo 100 elementos en cada pedido.

const PER_PAGE = 100;

/**
 * @template T
 * @param {(filters: object) => Promise<{data: T[], meta: {total: number}}>} list Una
 *     función de lista, como listProducts.
 * @param {object} [filters] Los de esa función, sin page ni per_page.
 * @returns {Promise<T[]>}
 * @throws {import('./http.js').ApiError} El del primer pedido que falle.
 */
export async function listAllPages(list, filters = {}) {
  const items = [];
  for (let page = 1; ; page += 1) {
    const { data, meta } = await list({ ...filters, page, per_page: PER_PAGE });
    items.push(...data);
    // La página vacía evita pedir sin fin si la lista se acorta mientras tanto.
    if (items.length >= meta.total || data.length === 0) return items;
  }
}
