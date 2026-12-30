// Página de producciones: las lista por páginas y con filtros, para los tres roles. Los
// filtros y la página van en la dirección, para conservarlos al recargar y al volver.
import { listProductions } from '../api/productions.js';
import { Pagination } from '../components/pagination.js';
import { FILTER_NAMES, ProductionFilters, readFilters } from '../components/production-filters.js';
import { createStatus, RecordList } from '../components/record-list.js';
import { formatShortDay } from '../core/dates.js';
import { createNode } from '../core/dom.js';
import { guardPage } from '../core/guard.js';
import { renderIcons } from '../core/icons.js';
import { initLogout } from '../core/logout.js';
import { initMobileMenu } from '../core/mobile-menu.js';
import { formatQuantity } from '../core/quantity.js';

const PER_PAGE = 20;

const STATUSES = {
  registered: { text: 'Registrado', className: 'status--registered', icon: 'status-registered' },
  edited: { text: 'Editado', className: 'status--edited', icon: 'status-edited' },
};

/** @typedef {import('../api/productions.js').Production} Production */

const title = document.querySelector('#list-title');
const totalText = document.querySelector('#productions-total');
const clearButton = document.querySelector('#productions-clear');

// --- Cada producción ---

/**
 * @param {Production} production
 * @returns {string}
 */
function getQuantityText({ quantity, unit }) {
  return `${formatQuantity(quantity)} ${unit.symbol}`;
}

/**
 * @param {Production} production
 * @returns {HTMLElement[]}
 */
function createName({ product, code }) {
  return [
    createNode('span', 'productions__product', product.name),
    // Se ve en otra línea; el espacio separa los dos textos al leerlos.
    ' ',
    createNode('span', 'productions__code', code),
  ];
}

/**
 * @param {Production} production
 * @returns {HTMLElement[]}
 */
function createCells(production) {
  const {
    production_date: day,
    section,
    registered_by: author,
    processed_by: processor,
  } = production;
  return [
    createNode('td', 'productions__date', formatShortDay(day)),
    createNode('td', 'productions__section', section.name),
    createNode('td', 'productions__quantity', getQuantityText(production)),
    createNode('td', 'productions__person', author.full_name),
    createNode('td', 'productions__person', processor.full_name),
    createNode('td', '', createStatus(STATUSES[production.status])),
  ];
}

/**
 * @param {Production} production
 * @returns {HTMLElement[]}
 */
function createCardDetails(production) {
  const { code, production_date: day, section, processed_by: processor, status } = production;
  return [
    createNode('p', 'productions__card-detail', `${code} · ${formatShortDay(day)}`),
    createNode('p', 'productions__card-detail', `Sección ${section.name}`),
    createNode('p', 'productions__card-detail', `Procesó ${processor.full_name}`),
    createNode(
      'div',
      'productions__card-footer',
      createNode('p', 'productions__card-quantity', getQuantityText(production)),
      createStatus(STATUSES[status])
    ),
  ];
}

// --- Dirección ---

/**
 * @param {URLSearchParams} params
 * @returns {number} 1 si falta o no es un número de página.
 */
function readPage(params) {
  const value = params.get('page') ?? '';
  return /^[1-9]\d{0,5}$/.test(value) ? Number(value) : 1;
}

/**
 * Reemplaza la dirección: el botón de atrás sale de la página en vez de recorrer los
 * filtros.
 */
function saveAddress() {
  const url = new URL(location.href);
  for (const name of [...FILTER_NAMES, 'page']) url.searchParams.delete(name);
  for (const [name, value] of Object.entries(filters.values)) {
    if (value !== '') url.searchParams.set(name, value);
  }
  if (page > 1) url.searchParams.set('page', page);
  history.replaceState(history.state, '', url);
}

// --- Lista ---

/**
 * Pide la página actual. Si ya no existe, porque la dirección es vieja o hay menos
 * registros, pide la última.
 *
 * @param {number} perPage
 * @returns {Promise<{data: Production[], meta: import('../api/catalogs.js').ListMeta}>}
 */
async function loadPage(perPage) {
  const query = { ...filters.values, per_page: perPage };
  const result = await listProductions({ ...query, page });
  const { total, page: loadedPage } = result.meta;
  const lastPage = Math.max(1, Math.ceil(total / perPage));
  return loadedPage > lastPage ? listProductions({ ...query, page: lastPage }) : result;
}

/**
 * @param {import('../api/catalogs.js').ListMeta} meta
 */
function showMeta(meta) {
  page = meta.page;
  saveAddress();
  totalText.textContent = `${meta.total} ${meta.total === 1 ? 'producción' : 'producciones'}`;
  clearButton.hidden = meta.total > 0 || filters.count === 0;
  pagination.update(meta);
}

/**
 * @param {unknown} error
 * @returns {boolean} true si el error quedó debajo de un filtro.
 */
function showLoadError(error) {
  // Lo que decían era de la carga anterior.
  totalText.textContent = '';
  clearButton.hidden = true;
  pagination.hide();
  return filters.showErrors(error);
}

/**
 * @param {number} newPage
 */
function goToPage(newPage) {
  page = newPage;
  saveAddress();
  title.focus();
  list.reload();
}

function clearFilters() {
  filters.clear();
  // El botón que se usó se desactiva o se oculta, y goToPage lleva el foco al título.
  goToPage(1);
}

await guardPage();

const params = new URLSearchParams(location.search);
let page = readPage(params);
const list = new RecordList();
const pagination = new Pagination({
  container: document.querySelector('#productions-pagination'),
  onChange: goToPage,
});
const filters = new ProductionFilters({
  container: document.querySelector('#productions-filters'),
  values: readFilters(params),
  onChange() {
    page = 1;
    saveAddress();
    list.reload();
  },
  onClear: clearFilters,
});

renderIcons();
initLogout();
initMobileMenu();
clearButton.addEventListener('click', clearFilters);
filters.loadOptions();
await list.show({
  caption: 'Producciones',
  columns: ['Producto', 'Fecha', 'Sección', 'Cantidad', 'Registró', 'Procesó', 'Estado'],
  loadingText: 'Cargando las producciones…',
  emptyText: () =>
    filters.count > 0
      ? 'Ninguna producción coincide con los filtros.'
      : 'Todavía no hay producciones.',
  errorText: 'No se pudieron cargar las producciones. Intente de nuevo.',
  perPage: PER_PAGE,
  load: loadPage,
  onLoad: showMeta,
  onLoadError: showLoadError,
  getName: ({ product }) => product.name,
  createName,
  createCells,
  createCardDetails,
});
