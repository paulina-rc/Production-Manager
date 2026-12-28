// Página de cuentas: muestra quién entra al sistema, con su rol y su estado.
import { ApiError } from '../api/http.js';
import { listUsers } from '../api/users.js';
import { guardPage } from '../core/guard.js';
import { renderIcons } from '../core/icons.js';
import { initLogout } from '../core/logout.js';

// El máximo que da la API en un pedido.
const PER_PAGE = 100;

const LOADING_MESSAGE = 'Cargando las cuentas…';
const UNEXPECTED_MESSAGE = 'No se pudieron cargar las cuentas. Intente de nuevo.';

const ROLE_LABELS = {
  admin: 'Admin',
  administration: 'Administración',
  professor: 'Profesor',
};

const STATUSES = {
  active: { text: 'Activa', className: 'status--registered', icon: 'status-active' },
  temporary: { text: 'Clave temporal', className: 'status--edited', icon: 'status-temporary' },
  inactive: { text: 'Inactiva', className: 'status--voided', icon: 'status-inactive' },
};

const title = document.querySelector('#users-title');
const loading = document.querySelector('#users-loading');
const errorBox = document.querySelector('#users-error');
const errorMessage = document.querySelector('#users-error-message');
const retryButton = document.querySelector('#users-retry');
const results = document.querySelector('#users-results');
const notice = document.querySelector('#users-notice');
const empty = document.querySelector('#users-empty');
const list = document.querySelector('#users-list');
const rows = document.querySelector('#users-rows');
const cards = document.querySelector('#users-cards');

/**
 * @param {string} tag
 * @param {string} className Vacía si no lleva clases.
 * @param {...(Node|string)} children Un texto entra como texto, nunca como HTML.
 * @returns {HTMLElement}
 */
function createNode(tag, className, ...children) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  node.append(...children);
  return node;
}

/**
 * Una cuenta inactiva se muestra así aunque también tenga una contraseña
 * temporal: mientras siga inactiva, no puede entrar con ninguna.
 *
 * @param {import('../api/users.js').UserAccount} user
 */
function getStatus(user) {
  if (!user.is_active) return STATUSES.inactive;
  return user.must_change_password ? STATUSES.temporary : STATUSES.active;
}

/**
 * @param {import('../api/users.js').UserAccount} user
 * @returns {HTMLElement}
 */
function createStatus(user) {
  const { text, className, icon } = getStatus(user);
  const placeholder = document.createElement('span');
  placeholder.dataset.icon = icon;
  return createNode('span', `status ${className}`, placeholder, text);
}

/**
 * @param {import('../api/users.js').UserAccount} user
 * @returns {HTMLElement}
 */
function createRow(user) {
  const name = createNode('th', 'users__name', user.full_name);
  name.scope = 'row';
  return createNode(
    'tr',
    '',
    name,
    createNode('td', 'users__email', user.email),
    createNode('td', '', ROLE_LABELS[user.role]),
    createNode('td', '', createStatus(user))
  );
}

/**
 * @param {import('../api/users.js').UserAccount} user
 * @returns {HTMLElement}
 */
function createCard(user) {
  return createNode(
    'li',
    'users__card',
    createNode('p', 'users__card-name', user.full_name),
    createNode('p', 'users__card-detail', `${ROLE_LABELS[user.role]}, ${user.email}`),
    createStatus(user)
  );
}

/**
 * @param {import('../api/users.js').UserAccount[]} users
 * @param {number} total Las que hay, aunque no hayan llegado todas.
 */
function showUsers(users, total) {
  notice.textContent = `Se muestran las primeras ${users.length} cuentas de ${total}.`;
  notice.hidden = total <= PER_PAGE;
  empty.hidden = users.length > 0;
  rows.replaceChildren(...users.map(createRow));
  cards.replaceChildren(...users.map(createCard));
  renderIcons(list);
  list.hidden = users.length === 0;
}

/**
 * @param {string} message
 */
function showError(message) {
  errorBox.hidden = false;
  errorMessage.textContent = message;
}

/**
 * @returns {Promise<boolean>} false si no se pudieron cargar.
 */
async function loadUsers() {
  loading.textContent = LOADING_MESSAGE;
  results.setAttribute('aria-busy', 'true');

  try {
    const { data, meta } = await listUsers({ per_page: PER_PAGE });
    showUsers(data, meta.total);
  } catch (error) {
    // Con un 401 la guardia ya va hacia el ingreso.
    if (error instanceof ApiError && error.status === 401) return false;
    if (!(error instanceof ApiError)) console.error(error);
    showError(error instanceof ApiError ? error.message : UNEXPECTED_MESSAGE);
    return false;
  } finally {
    loading.textContent = '';
    results.setAttribute('aria-busy', 'false');
  }

  return true;
}

async function retry() {
  // El botón se oculta: sin esto, el foco se perdería.
  title.focus();
  errorBox.hidden = true;
  errorMessage.textContent = '';
  if (!(await loadUsers())) retryButton.focus();
}

await guardPage();

renderIcons();
initLogout();
retryButton.addEventListener('click', retry);
await loadUsers();
