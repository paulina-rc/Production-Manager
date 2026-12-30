// Página de una producción: muestra sus datos y, si la persona puede, los edita ahí mismo.
import { ApiError } from '../api/http.js';
import { getProduction } from '../api/productions.js';
import { ProductionEditor } from '../components/production-editor.js';
import { createProductionStatus } from '../components/production-status.js';
import { getErrorMessage, isSessionOver } from '../components/record-list.js';
import { formatDateTime, formatLongDay } from '../core/dates.js';
import { createNode } from '../core/dom.js';
import { guardPage } from '../core/guard.js';
import { renderIcons } from '../core/icons.js';
import { initLogout } from '../core/logout.js';
import { initMobileMenu } from '../core/mobile-menu.js';
import { paths } from '../core/paths.js';
import { formatAmount } from '../core/quantity.js';

const LOAD_ERROR = 'No se pudo cargar la producción. Intente de nuevo.';
const EDIT_ERROR = 'No se pudo abrir la edición. Intente de nuevo.';
const MISSING_TEXT = 'Esta producción no existe.';
const SAVED_TEXT = 'Cambios guardados.';

const title = document.querySelector('#production-title');
const summary = document.querySelector('#production-summary');
const loading = document.querySelector('#production-loading');
const missing = document.querySelector('#production-missing');
const errorBox = document.querySelector('#production-error');
const errorMessage = document.querySelector('#production-error-message');
const retryButton = document.querySelector('#production-retry');
const notice = document.querySelector('#production-notice');
const editButton = document.querySelector('#production-edit');
const editError = document.querySelector('#production-edit-error');
const details = document.querySelector('#production-details');
const dataList = document.querySelector('#production-data');
const editing = document.querySelector('#production-editing');

/** @typedef {import('../api/productions.js').Production} Production */

/** @type {Production} La que se ve. */
let production;
let isOpening = false;

// --- Dirección ---

/**
 * @returns {string|null} null si falta o no es un id.
 */
function readId() {
  const value = new URLSearchParams(location.search).get('id') ?? '';
  return /^[1-9]\d{0,8}$/.test(value) ? value : null;
}

/**
 * @returns {string} La lista. Si se llegó desde ella, con sus filtros y su página, que
 *     van en su dirección.
 */
function getListHref() {
  if (!document.referrer) return paths.productions();
  const { origin, pathname, search } = new URL(document.referrer);
  const isList = origin === location.origin && pathname === paths.productions();
  return isList ? `${pathname}${search}` : paths.productions();
}

// --- Detalle ---

/**
 * @param {string} label
 * @param {string} value
 * @param {string} [note] Va debajo, con menos peso.
 * @returns {HTMLElement}
 */
function createItem(label, value, note) {
  const item = createNode('div', '', createNode('dt', '', label), createNode('dd', '', value));
  if (note) item.append(createNode('dd', 'production__note', note));
  return item;
}

/**
 * @returns {HTMLElement[]}
 */
function createItems() {
  const { section, registered_by: author, processed_by: processor } = production;
  const items = [
    createItem('Cantidad', formatAmount(production)),
    createItem('Sección', `${section.name} (${section.school_year})`),
    createItem('Fecha', formatLongDay(production.production_date)),
    createItem('Registró', author.full_name, formatDateTime(production.created_at)),
    createItem('Procesó', processor.full_name),
  ];
  if (production.status === 'edited') {
    items.push(createItem('Última edición', formatDateTime(production.updated_at)));
  }

  const rawMaterials = createItem('Materia prima', production.raw_materials);
  rawMaterials.className = 'production__raw-materials';
  return [...items, rawMaterials];
}

/**
 * Muestra los datos de la producción, sin el formulario.
 */
function showDetails() {
  document.title = `${production.code} — Control de Producciones`;
  title.textContent = production.product.name;
  summary.replaceChildren(
    createProductionStatus(production),
    createNode('span', 'production__code', production.code)
  );
  renderIcons(summary);
  dataList.replaceChildren(...createItems());
  editButton.hidden = !production.can_edit;
  details.hidden = false;
  editing.hidden = true;
}

function showMissing() {
  missing.hidden = false;
  missing.textContent = MISSING_TEXT;
}

/**
 * Pide la producción y la muestra.
 *
 * @param {string} id
 * @returns {Promise<boolean>} false si no se pudo cargar: el error queda a la vista.
 */
async function load(id) {
  errorBox.hidden = true;
  errorMessage.textContent = '';
  loading.hidden = false;

  try {
    production = await getProduction(id);
    showDetails();
    return true;
  } catch (error) {
    if (isSessionOver(error)) return false;
    if (error instanceof ApiError && error.status === 404) {
      showMissing();
      return true;
    }
    errorBox.hidden = false;
    errorMessage.textContent = getErrorMessage(error, LOAD_ERROR);
    return false;
  } finally {
    loading.hidden = true;
  }
}

// --- Edición ---

/**
 * El botón no se desactiva con disabled: perdería el foco.
 *
 * @param {boolean} isBusy
 */
function setOpening(isBusy) {
  isOpening = isBusy;
  editButton.setAttribute('aria-disabled', String(isBusy));
  editButton.setAttribute('aria-busy', String(isBusy));
}

/**
 * Quita lo que dejó el intento anterior.
 */
function clearMessages() {
  for (const node of [notice, editError]) {
    node.hidden = true;
    node.textContent = '';
  }
}

/**
 * Abre la edición. Si no se pueden cargar sus datos, el detalle sigue como estaba.
 */
async function openEditor() {
  if (isOpening) return;
  clearMessages();
  setOpening(true);

  try {
    const form = await editor.open(production);
    editButton.hidden = true;
    details.hidden = true;
    editing.hidden = false;
    form.focusFirst();
  } catch (error) {
    if (isSessionOver(error)) return;
    editError.hidden = false;
    editError.textContent = getErrorMessage(error, EDIT_ERROR);
  } finally {
    setOpening(false);
  }
}

/**
 * Lleva el foco al aviso: queda a la vista aunque el formulario sea largo.
 */
function showSaved() {
  notice.hidden = false;
  notice.textContent = SAVED_TEXT;
  notice.focus();
}

const user = await guardPage();
document.querySelector('#production-back').href = getListHref();
renderIcons();
initLogout();
initMobileMenu();

const editor = new ProductionEditor({
  container: document.querySelector('#production-form'),
  user,
  onSaved(saved) {
    production = saved;
    showDetails();
    showSaved();
  },
  onClose() {
    showDetails();
    editButton.focus();
  },
});
editButton.addEventListener('click', openEditor);

const id = readId();
if (id === null) {
  loading.hidden = true;
  showMissing();
} else {
  retryButton.addEventListener('click', async () => {
    // El botón se oculta: sin esto, el foco se perdería.
    title.focus();
    if (!(await load(id))) retryButton.focus();
  });
  await load(id);
}
