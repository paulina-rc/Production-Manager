// Página de cuentas: muestra quién entra al sistema, con su rol y su estado, crea
// cuentas, las activa o desactiva y genera contraseñas temporales.
import { listUsers, resetUserPassword, updateUser } from '../api/users.js';
import { showCreateUser } from '../components/create-user-dialog.js';
import { confirmDeactivation } from '../components/deactivate-user-dialog.js';
import { createStatus, RecordList } from '../components/record-list.js';
import { showTemporaryPassword } from '../components/temporary-password-dialog.js';
import { createNode } from '../core/dom.js';
import { guardPage } from '../core/guard.js';
import { renderIcons } from '../core/icons.js';
import { initLogout } from '../core/logout.js';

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

const createButton = document.querySelector('#list-create');
const list = new RecordList();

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
 * @returns {HTMLElement[]}
 */
function createCells(user) {
  return [
    createNode('td', 'users__email', user.email),
    createNode('td', '', ROLE_LABELS[user.role]),
    createNode('td', '', createStatus(getStatus(user))),
  ];
}

/**
 * @param {import('../api/users.js').UserAccount} user
 * @returns {HTMLElement[]}
 */
function createCardDetails(user) {
  const detail = `${ROLE_LABELS[user.role]}, ${user.email}`;
  return [createNode('p', 'record-list__card-detail', detail), createStatus(getStatus(user))];
}

/**
 * Genera la contraseña, con los botones desactivados mientras responde la API.
 *
 * @param {number} id
 * @param {(isBusy: boolean) => void} setBusy
 * @returns {Promise<string>}
 */
async function requestPassword(id, setBusy) {
  setBusy(true);

  try {
    return (await resetUserPassword(id)).temporary_password;
  } finally {
    // Antes de abrir el diálogo, que al cerrarse le devuelve el foco al botón.
    setBusy(false);
  }
}

/**
 * Genera la contraseña y la muestra. No la deja en una variable: pasa directo al
 * diálogo, que la borra al cerrarse.
 *
 * @param {import('../api/users.js').UserAccount} user
 * @param {import('../components/record-list.js').ActionTools} tools
 * @returns {Promise<string>} Vacío: el resultado ya se vio en el diálogo.
 */
async function resetPassword(user, { button, setBusy }) {
  await showTemporaryPassword({
    name: user.full_name,
    password: await requestPassword(user.id, setBusy),
    opener: button,
  });
  return '';
}

/**
 * Activa la cuenta, o la desactiva si la persona lo confirma.
 *
 * @param {import('../api/users.js').UserAccount} user
 * @param {import('../components/record-list.js').ActionTools} tools
 * @returns {Promise<string|null>}
 */
async function changeStatus(user, { button, setBusy }) {
  const save = () => {
    setBusy(true);
    return updateUser(user.id, { is_active: !user.is_active });
  };

  const saved = user.is_active
    ? await confirmDeactivation({ name: user.full_name, opener: button, onConfirm: save })
    : await save();
  if (saved === null) return null;
  return `Cuenta de ${user.full_name} ${user.is_active ? 'desactivada' : 'activada'}.`;
}

/**
 * La cuenta propia no tiene acciones: su contraseña se cambia en el perfil, y
 * desactivarla cerraría la sesión en uso.
 *
 * @param {import('../api/users.js').UserAccount} user
 * @param {number} currentUserId
 * @returns {import('../components/record-list.js').ListAction[]}
 */
function getActions(user, currentUserId) {
  if (user.id === currentUserId) return [];

  const verb = user.is_active ? 'Desactivar' : 'Activar';
  return [
    {
      key: 'password',
      text: 'Contraseña temporal',
      label: `Contraseña temporal de ${user.full_name}`,
      errorText: 'No se pudo generar la contraseña temporal. Intente de nuevo.',
      run: (tools) => resetPassword(user, tools),
    },
    {
      key: 'status',
      text: verb,
      label: `${verb} a ${user.full_name}`,
      errorText: 'No se pudo cambiar la cuenta. Intente de nuevo.',
      run: (tools) => changeStatus(user, tools),
    },
  ];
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
createButton.addEventListener('click', createAccount);
await list.show({
  caption: 'Cuentas del sistema',
  columns: ['Nombre', 'Correo', 'Rol', 'Estado'],
  loadingText: 'Cargando las cuentas…',
  emptyText: 'No hay cuentas para mostrar.',
  errorText: 'No se pudieron cargar las cuentas. Intente de nuevo.',
  getNoticeText: (shown, total) => `Se muestran las primeras ${shown} cuentas de ${total}.`,
  load: (perPage) => listUsers({ per_page: perPage }),
  getName: (user) => user.full_name,
  createCells,
  createCardDetails,
  getActions: (user) => getActions(user, currentUser.id),
});
