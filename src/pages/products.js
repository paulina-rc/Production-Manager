// Página de productos: muestra los que hay, con su unidad y su estado, y a Admin
// le permite activarlos y desactivarlos.
import { listProducts, updateProduct } from '../api/catalogs.js';
import { createStatus, RecordList } from '../components/record-list.js';
import { createNode } from '../core/dom.js';
import { guardPage } from '../core/guard.js';
import { renderIcons } from '../core/icons.js';
import { initLogout } from '../core/logout.js';

const STATUSES = {
  active: { text: 'Activo', className: 'status--registered', icon: 'status-active' },
  inactive: { text: 'Inactivo', className: 'status--voided', icon: 'status-inactive' },
};

/**
 * @param {import('../api/catalogs.js').Product} product
 * @returns {HTMLElement}
 */
function createProductStatus(product) {
  return createStatus(product.is_active ? STATUSES.active : STATUSES.inactive);
}

/**
 * Da la unidad con su abreviatura, como «Kilogramo (kg)». Si son iguales, aunque
 * cambien las mayúsculas, la abreviatura no agrega nada.
 *
 * @param {import('../api/catalogs.js').Product} product
 * @returns {string}
 */
function getUnitText({ unit: { name, symbol } }) {
  return name.toLowerCase() === symbol.toLowerCase() ? name : `${name} (${symbol})`;
}

/**
 * No pide confirmar: se revierte con un clic y no afecta los registros.
 *
 * @param {import('../api/catalogs.js').Product} product
 * @param {import('../components/record-list.js').ActionTools} tools
 * @returns {Promise<string>}
 */
async function changeStatus(product, { setBusy }) {
  setBusy(true);
  await updateProduct(product.id, { is_active: !product.is_active });
  return `Producto ${product.name} ${product.is_active ? 'desactivado' : 'activado'}.`;
}

/**
 * @param {import('../api/catalogs.js').Product} product
 * @returns {import('../components/record-list.js').ListAction[]}
 */
function getActions(product) {
  const verb = product.is_active ? 'Desactivar' : 'Activar';
  return [
    {
      key: 'status',
      text: verb,
      label: `${verb} ${product.name}`,
      errorText: 'No se pudo cambiar el producto. Intente de nuevo.',
      run: (tools) => changeStatus(product, tools),
    },
  ];
}

const currentUser = await guardPage();
const isAdmin = currentUser.role === 'admin';
// Solo evita mostrar lo que no serviría: el permiso lo revisa la API.
if (!isAdmin) {
  for (const link of document.querySelectorAll('[data-admin-only]')) link.remove();
}

renderIcons();
initLogout();
await new RecordList().show({
  caption: 'Productos',
  columns: ['Nombre', 'Unidad', 'Estado'],
  loadingText: 'Cargando los productos…',
  emptyText: 'Todavía no hay productos.',
  errorText: 'No se pudieron cargar los productos. Intente de nuevo.',
  getNoticeText: (shown, total) => `Se muestran los primeros ${shown} productos de ${total}.`,
  load: (perPage) => listProducts({ per_page: perPage }),
  getName: (product) => product.name,
  createCells: (product) => [
    createNode('td', 'products__unit', getUnitText(product)),
    createNode('td', '', createProductStatus(product)),
  ],
  createCardDetails: (product) => [
    createNode('p', 'record-list__card-detail', getUnitText(product)),
    createProductStatus(product),
  ],
  getActions: isAdmin ? getActions : undefined,
});
