// Página de cuentas: muestra quién entra al sistema, con su rol, su estado y su último
// ingreso, y crea cuentas. Al tocar una persona se abre su tarjeta, donde se edita.
import { listUsers } from '../api/users.js';
import { showCreateUser } from '../components/create-user-dialog.js';
import { RecordList } from '../components/record-list.js';
import { showTemporaryPassword } from '../components/temporary-password-dialog.js';
import {
  createInitials,
  createUserStatus,
  getLastLogin,
  getLastLoginText,
} from '../components/user-card.js';
import { UserPanel } from '../components/user-panel.js';
import { createNode } from '../core/dom.js';
import { guardPage } from '../core/guard.js';
import { renderIcons } from '../core/icons.js';
import { initLogout } from '../core/logout.js';
import { initMobileMenu } from '../core/mobile-menu.js';
import { getRole } from '../core/roles.js';

const createButton = document.querySelector('#list-create');
const list = new RecordList();

/**
 * @param {import('../api/users.js').UserAccount} user
 * @returns {HTMLElement[]}
 */
function createName(user) {
  const name = createNode('span', 'users__name', user.full_name);
  const email = createNode('span', 'users__email', user.email);
  return [createInitials(user.full_name), createNode('span', 'users__person', name, email)];
}

/**
 * @param {import('../api/users.js').UserAccount} user
 * @returns {HTMLElement[]}
 */
function createCells(user) {
  return [
    createNode('td', '', getRole(user.role).label),
    createNode('td', '', createUserStatus(user)),
    createNode('td', 'users__last-login', getLastLogin(user)),
  ];
}

/**
 * @param {import('../api/users.js').UserAccount} user
 * @returns {HTMLElement[]}
 */
function createCardDetails(user) {
  const role = createNode('p', 'users__card-detail', getRole(user.role).label);
  const lastLogin = createNode('p', 'users__card-detail', getLastLoginText(user));
  return [role, lastLogin, createUserStatus(user)];
}

/**
 * Crea una cuenta y muestra su contraseña, sin esperar la lista: si esa falla,
 * la contraseña igual se ve.
 */
async function createAccount() {
  const user = await list.create(() => showCreateUser({ opener: createButton }));
  if (user === null) return;

  list.reload();
  showTemporaryPassword({
    name: user.full_name,
    password: user.temporary_password,
    opener: createButton,
  });
}

const currentUser = await guardPage();
// Solo evita mostrar un botón que no serviría: el permiso lo revisa la API.
if (currentUser.role !== 'admin') createButton.remove();

renderIcons();
initLogout();
initMobileMenu();
const panel = new UserPanel({ list, currentUserId: currentUser.id });
createButton.addEventListener('click', createAccount);
await list.show({
  caption: 'Cuentas del sistema',
  columns: ['Persona', 'Rol', 'Estado', 'Último ingreso'],
  loadingText: 'Cargando las cuentas…',
  emptyText: 'No hay cuentas para mostrar.',
  errorText: 'No se pudieron cargar las cuentas. Intente de nuevo.',
  getNoticeText: (shown, total) => `Se muestran las primeras ${shown} cuentas de ${total}.`,
  load: (perPage) => listUsers({ per_page: perPage }),
  getName: (user) => user.full_name,
  createName,
  createCells,
  createCardDetails,
  onOpen: (user, button) => panel.open(user, button),
});
