// Página de productos, con dos vistas: los productos y las unidades en que se
// miden. Todos las ven; Admin además agrega, edita, activa y desactiva.
import { listProducts, listUnits, updateProduct, updateUnit } from '../api/catalogs.js';
import { showProductDialog } from '../components/product-dialog.js';
import { createStatus, RecordList } from '../components/record-list.js';
import { showUnitDialog } from '../components/unit-dialog.js';
import { createNode } from '../core/dom.js';
import { guardPage } from '../core/guard.js';
import { renderIcons } from '../core/icons.js';
import { initLogout } from '../core/logout.js';

// El máximo que da la API en un pedido.
const MAX_UNITS = 100;

const UNITS_ERROR = 'No se pudieron cargar las unidades. Intente de nuevo.';

const viewButtons = document.querySelectorAll('.segmented__option');

// Cuántas veces se cambió de vista. Si sube mientras llega una respuesta, lo que se
// iba a abrir ya no corresponde a lo que se ve.
let viewChanges = 0;

/**
 * @param {boolean} isActive
 * @param {string} text
 * @returns {HTMLElement}
 */
function createActiveStatus(isActive, text) {
  return createStatus({
    text,
    className: isActive ? 'status--registered' : 'status--voided',
    icon: isActive ? 'status-active' : 'status-inactive',
  });
}

/**
 * Las acciones de una fila, iguales en las dos vistas. Cambiar el estado no pide
 * confirmar: se revierte con un clic y no afecta los registros.
 *
 * @param {import('../api/catalogs.js').Product|import('../api/catalogs.js').Unit} item
 * @param {object} options
 * @param {Pick<import('../components/record-list.js').ListAction, 'errorText'|'run'>}
 *     options.edit
 * @param {Pick<import('../components/record-list.js').ListAction, 'errorText'|'run'>}
 *     options.changeStatus
 * @returns {import('../components/record-list.js').ListAction[]}
 */
function createActions(item, { edit, changeStatus }) {
  const verb = item.is_active ? 'Desactivar' : 'Activar';
  return [
    { key: 'edit', text: 'Editar', label: `Editar ${item.name}`, ...edit },
    { key: 'status', text: verb, label: `${verb} ${item.name}`, ...changeStatus },
  ];
}

// --- Productos ---

/**
 * @param {import('../api/catalogs.js').Product} product
 * @returns {HTMLElement}
 */
function createProductStatus({ is_active: isActive }) {
  return createActiveStatus(isActive, isActive ? 'Activo' : 'Inactivo');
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
 * Pide las unidades activas y abre el diálogo.
 *
 * @param {import('../api/catalogs.js').Product|null} product null para agregar.
 * @param {import('../components/record-list.js').ActionTools} tools
 * @returns {Promise<import('../api/catalogs.js').Product|null>} null si no se guardó
 *     nada.
 */
async function openProductDialog(product, { button, setBusy, showError }) {
  const changesBefore = viewChanges;
  let units;
  setBusy(true);

  try {
    ({ data: units } = await listUnits({ is_active: true, per_page: MAX_UNITS }));
  } catch (error) {
    if (changesBefore !== viewChanges) return null;
    throw error;
  } finally {
    // Antes de abrir el diálogo, que al cerrarse le devuelve el foco al botón.
    setBusy(false);
  }

  if (changesBefore !== viewChanges) return null;
  if (product === null && units.length === 0) {
    showError('Primero agregue o active una unidad.');
    return null;
  }
  return showProductDialog({ product, units, opener: button });
}

/**
 * @param {import('../api/catalogs.js').Product} product
 * @returns {import('../components/record-list.js').ListAction[]}
 */
function getProductActions(product) {
  return createActions(product, {
    edit: {
      // El diálogo muestra sus propios errores: aquí solo pueden fallar las unidades.
      errorText: UNITS_ERROR,
      async run(tools) {
        const saved = await openProductDialog(product, tools);
        return saved && `Producto ${saved.name} guardado.`;
      },
    },
    changeStatus: {
      errorText: 'No se pudo cambiar el producto. Intente de nuevo.',
      async run({ setBusy }) {
        setBusy(true);
        await updateProduct(product.id, { is_active: !product.is_active });
        return `Producto ${product.name} ${product.is_active ? 'desactivado' : 'activado'}.`;
      },
    },
  });
}

const productsView = {
  subtitle: 'Lo que se puede elegir al registrar. Un producto inactivo conserva sus registros.',
  createText: 'Agregar producto',
  add: {
    errorText: UNITS_ERROR,
    async run(tools) {
      const saved = await openProductDialog(null, tools);
      return saved && `Producto ${saved.name} agregado.`;
    },
  },
  list: {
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
    getActions: getProductActions,
  },
};

// --- Unidades ---

/**
 * @param {import('../api/catalogs.js').Unit} unit
 * @returns {HTMLElement}
 */
function createUnitStatus({ is_active: isActive }) {
  return createActiveStatus(isActive, isActive ? 'Activa' : 'Inactiva');
}

/**
 * Resume la unidad para la tarjeta, como «kg, acepta decimales, 3 productos».
 *
 * @param {import('../api/catalogs.js').Unit} unit
 * @returns {string}
 */
function getUnitSummary({ symbol, allows_decimals: allowsDecimals, product_count: count }) {
  const decimals = allowsDecimals ? 'acepta decimales' : 'no acepta decimales';
  return `${symbol}, ${decimals}, ${count} ${count === 1 ? 'producto' : 'productos'}`;
}

/**
 * @param {import('../api/catalogs.js').Unit} unit
 * @returns {import('../components/record-list.js').ListAction[]}
 */
function getUnitActions(unit) {
  return createActions(unit, {
    edit: {
      errorText: 'No se pudo editar la unidad. Intente de nuevo.',
      async run({ button }) {
        const saved = await showUnitDialog({ unit, opener: button });
        return saved && `Unidad ${saved.name} guardada.`;
      },
    },
    changeStatus: {
      errorText: 'No se pudo cambiar la unidad. Intente de nuevo.',
      async run({ setBusy }) {
        setBusy(true);
        await updateUnit(unit.id, { is_active: !unit.is_active });
        return `Unidad ${unit.name} ${unit.is_active ? 'desactivada' : 'activada'}.`;
      },
    },
  });
}

const unitsView = {
  subtitle: 'En qué se mide lo que se produce. Una unidad inactiva conserva sus registros.',
  createText: 'Agregar unidad',
  add: {
    errorText: 'No se pudo agregar la unidad. Intente de nuevo.',
    async run({ button }) {
      const saved = await showUnitDialog({ opener: button });
      return saved && `Unidad ${saved.name} agregada.`;
    },
  },
  list: {
    caption: 'Unidades',
    columns: ['Nombre', 'Abreviatura', 'Decimales', 'Productos', 'Estado'],
    loadingText: 'Cargando las unidades…',
    emptyText: 'Todavía no hay unidades.',
    errorText: UNITS_ERROR,
    getNoticeText: (shown, total) => `Se muestran las primeras ${shown} unidades de ${total}.`,
    load: (perPage) => listUnits({ per_page: perPage }),
    getName: (unit) => unit.name,
    createCells: (unit) => [
      createNode('td', '', unit.symbol),
      createNode('td', '', unit.allows_decimals ? 'Sí' : 'No'),
      createNode('td', 'products__count', String(unit.product_count)),
      createNode('td', '', createUnitStatus(unit)),
    ],
    createCardDetails: (unit) => [
      createNode('p', 'record-list__card-detail', getUnitSummary(unit)),
      createUnitStatus(unit),
    ],
    getActions: getUnitActions,
  },
};

// --- Página ---

/**
 * La vista elegida va en la dirección, para conservarla al recargar.
 *
 * @returns {'products'|'units'} products si la dirección trae un valor desconocido.
 */
function readViewName() {
  return new URLSearchParams(location.search).get('view') === 'units' ? 'units' : 'products';
}

/**
 * @param {'products'|'units'} name
 */
function saveViewName(name) {
  const url = new URL(location.href);
  if (name === 'products') url.searchParams.delete('view');
  else url.searchParams.set('view', name);
  // Reemplaza la dirección: el botón de atrás sale de la página en vez de recorrer
  // las vistas.
  history.replaceState(history.state, '', url);
}

const isAdmin = (await guardPage()).role === 'admin';
// Después de la guardia, que quita el botón de crear si la persona no es Admin.
const createButton = document.querySelector('#list-create');
const list = new RecordList();
let currentView = productsView;

/**
 * @param {'products'|'units'} name
 * @returns {Promise<void>} Termina con la lista cargada, o con el error a la vista.
 */
async function showView(name) {
  currentView = name === 'units' ? unitsView : productsView;
  for (const button of viewButtons) {
    button.setAttribute('aria-pressed', String(button.dataset.view === name));
  }
  document.querySelector('#products-subtitle').textContent = currentView.subtitle;
  if (createButton) {
    document.querySelector('#products-create-text').textContent = currentView.createText;
  }
  // Los estilos lo usan: cada vista pasa a tarjetas en un ancho distinto.
  document.querySelector('#list-results').dataset.view = name;
  await list.show(isAdmin ? currentView.list : { ...currentView.list, getActions: undefined });
}

/**
 * @param {'products'|'units'} name
 */
function changeView(name) {
  if (name === readViewName()) return;
  viewChanges += 1;
  saveViewName(name);
  showView(name);
}

renderIcons();
initLogout();
createButton?.addEventListener('click', () => list.add(currentView.add));
for (const button of viewButtons) {
  button.addEventListener('click', () => changeView(button.dataset.view));
}
await showView(readViewName());
