// Página de cuentas: muestra quién entra al sistema, con su rol y su estado, crea
// cuentas, las activa o desactiva y genera contraseñas temporales.
import { ApiError } from '../api/http.js';
import { listUsers, resetUserPassword, updateUser } from '../api/users.js';
import { showCreateUser } from '../components/create-user-dialog.js';
import { confirmDeactivation } from '../components/deactivate-user-dialog.js';
import { showTemporaryPassword } from '../components/temporary-password-dialog.js';
import { guardPage } from '../core/guard.js';
import { renderIcons } from '../core/icons.js';
import { initLogout } from '../core/logout.js';

// El máximo que da la API en un pedido.
const PER_PAGE = 100;

const LOADING_MESSAGE = 'Cargando las cuentas…';
const UNEXPECTED_MESSAGE = 'No se pudieron cargar las cuentas. Intente de nuevo.';
const RESET_ERROR_MESSAGE = 'No se pudo generar la contraseña temporal. Intente de nuevo.';
const UPDATE_ERROR_MESSAGE = 'No se pudo cambiar la cuenta. Intente de nuevo.';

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
const createButton = document.querySelector('#users-create');
const loading = document.querySelector('#users-loading');
const errorBox = document.querySelector('#users-error');
const errorMessage = document.querySelector('#users-error-message');
const retryButton = document.querySelector('#users-retry');
const actionError = document.querySelector('#users-action-error');
const actionStatus = document.querySelector('#users-action-status');
const results = document.querySelector('#users-results');
const notice = document.querySelector('#users-notice');
const empty = document.querySelector('#users-empty');
const list = document.querySelector('#users-list');
const rows = document.querySelector('#users-rows');
const cards = document.querySelector('#users-cards');

let currentUserId = null;
// El botón cuyo pedido está en curso: { userId, action }. null si no hay ninguno.
let pending = null;
let isCreating = false;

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
 * @param {'password'|'status'} action
 * @param {string} text
 * @param {string} label Los botones se repiten en cada fila: dice de quién es.
 * @returns {HTMLButtonElement}
 */
function createActionButton(user, action, text, label) {
  const button = createNode('button', `button users__${action}-button`, text);
  button.type = 'button';
  button.dataset.userId = user.id;
  button.dataset.action = action;
  button.setAttribute('aria-label', label);
  return button;
}

/**
 * La cuenta propia no tiene acciones: su contraseña se cambia en el perfil, y
 * desactivarla cerraría la sesión en uso.
 *
 * @param {import('../api/users.js').UserAccount} user
 * @returns {HTMLElement[]}
 */
function createActions(user) {
  if (user.id === currentUserId) return [];

  const passwordLabel = `Contraseña temporal de ${user.full_name}`;
  const password = createActionButton(user, 'password', 'Contraseña temporal', passwordLabel);
  password.addEventListener('click', () => resetPassword(user, password));

  const verb = user.is_active ? 'Desactivar' : 'Activar';
  const status = createActionButton(user, 'status', verb, `${verb} a ${user.full_name}`);
  status.addEventListener('click', () => changeStatus(user, status));

  return [createNode('div', 'users__actions', password, status)];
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
    createNode('td', '', createStatus(user)),
    createNode('td', '', ...createActions(user))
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
    createStatus(user),
    ...createActions(user)
  );
}

/**
 * Mientras hay un pedido en curso o se crea una cuenta desactiva todos los
 * botones, no solo el de esa cuenta: se hace una sola acción a la vez. El de crear no se desactiva mientras se crea, porque su diálogo le
 * devuelve el foco.
 */
function updateActions() {
  createButton.disabled = pending !== null;
  for (const button of list.querySelectorAll('button')) {
    const { userId, action } = button.dataset;
    const isPending = userId === String(pending?.userId) && action === pending?.action;
    button.disabled = pending !== null || isCreating;
    button.setAttribute('aria-busy', String(isPending));
  }
}

/**
 * @param {{userId: number, action: 'password'|'status'}|null} value
 */
function setPending(value) {
  pending = value;
  updateActions();
}

/**
 * Quita el resultado de la acción anterior.
 */
function clearActionMessages() {
  actionError.hidden = true;
  actionStatus.textContent = '';
}

/**
 * Al actualizar, la lista nueva reemplaza el botón que tenía el foco. Lo lleva al
 * mismo botón de esa cuenta, en la vista que se ve: tabla o tarjetas. Si la cuenta
 * ya no está, al título. Si la persona ya pasó a otro control, no lo mueve.
 *
 * @param {number} id
 * @param {'password'|'status'} action
 */
function restoreFocus(id, action) {
  if (document.activeElement !== document.body) return;

  const selector = `button[data-user-id="${id}"][data-action="${action}"]`;
  const buttons = [...list.querySelectorAll(selector)];
  (buttons.find((button) => button.offsetParent !== null) ?? title).focus();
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
  // Pudo quedar de un intento anterior.
  errorBox.hidden = true;
  renderIcons(list);
  updateActions();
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
  // Al actualizar, la lista anterior sigue a la vista.
  if (list.hidden) loading.textContent = LOADING_MESSAGE;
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

/**
 * @param {unknown} error
 * @param {string} fallback Mensaje si el error no viene de la API.
 */
async function handleActionError(error, fallback) {
  // Con un 401 la guardia ya va hacia el ingreso.
  if (error instanceof ApiError && error.status === 401) return;
  if (!(error instanceof ApiError)) console.error(error);
  actionError.textContent = error instanceof ApiError ? error.message : fallback;
  actionError.hidden = false;
  actionError.focus();
  // La cuenta ya no existe: la lista que se ve está desactualizada.
  if (error instanceof ApiError && error.status === 404) await loadUsers();
}

/**
 * Genera la contraseña, con los botones desactivados mientras responde la API.
 *
 * @param {number} id
 * @returns {Promise<string>}
 */
async function requestPassword(id) {
  setPending({ userId: id, action: 'password' });

  try {
    return (await resetUserPassword(id)).temporary_password;
  } finally {
    setPending(null);
  }
}

/**
 * Genera la contraseña y la muestra. No la deja en una variable: pasa directo al
 * diálogo, que la borra al cerrarse.
 *
 * @param {import('../api/users.js').UserAccount} user
 * @param {HTMLButtonElement} button
 */
async function resetPassword(user, button) {
  clearActionMessages();

  try {
    await showTemporaryPassword({
      name: user.full_name,
      password: await requestPassword(user.id),
      opener: button,
    });
  } catch (error) {
    await handleActionError(error, RESET_ERROR_MESSAGE);
    return;
  }

  await loadUsers();
  restoreFocus(user.id, 'password');
}

/**
 * Activa la cuenta, o la desactiva si la persona lo confirma.
 *
 * @param {import('../api/users.js').UserAccount} user
 * @param {HTMLButtonElement} button
 */
async function changeStatus(user, button) {
  clearActionMessages();
  const save = () => {
    setPending({ userId: user.id, action: 'status' });
    return updateUser(user.id, { is_active: !user.is_active });
  };

  try {
    const saved = user.is_active
      ? await confirmDeactivation({ name: user.full_name, opener: button, onConfirm: save })
      : await save();
    if (saved === null) return;
    // Los botones siguen desactivados: hasta que llegue la lista, el de esta
    // cuenta todavía ofrece la acción que ya se hizo.
    await loadUsers();
  } catch (error) {
    await handleActionError(error, UPDATE_ERROR_MESSAGE);
    return;
  } finally {
    setPending(null);
  }

  restoreFocus(user.id, 'status');
  const result = user.is_active ? 'desactivada' : 'activada';
  actionStatus.textContent = `Cuenta de ${user.full_name} ${result}.`;
}

/**
 * Crea una cuenta y muestra su contraseña, sin esperar la lista: si esa falla,
 * la contraseña igual se ve.
 */
async function createAccount() {
  clearActionMessages();
  isCreating = true;
  updateActions();
  const user = await showCreateUser({ opener: createButton });
  isCreating = false;
  updateActions();
  if (user === null) return;

  loadUsers();
  showTemporaryPassword({
    name: user.full_name,
    password: user.temporary_password,
    opener: createButton,
  });
}

const currentUser = await guardPage();
currentUserId = currentUser.id;
// Solo evita mostrar un botón que no serviría: el permiso lo revisa la API.
if (currentUser.role !== 'admin') createButton.remove();

renderIcons();
initLogout();
retryButton.addEventListener('click', retry);
createButton.addEventListener('click', createAccount);
await loadUsers();
