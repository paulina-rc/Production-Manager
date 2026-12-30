// Tarjeta de una persona: el encabezado con sus iniciales, su nombre y su rol, la
// etiqueta de estado y los datos de solo lectura. La usan Cuentas y Perfil; los
// estilos están en src/css/user-card.css.
import { formatDateTime } from '../core/dates.js';
import { createNode } from '../core/dom.js';
import { getRole } from '../core/roles.js';
import { createStatus } from './record-list.js';

const STATUSES = {
  active: { text: 'Activa', className: 'status--registered', icon: 'status-active' },
  temporary: { text: 'Clave temporal', className: 'status--edited', icon: 'status-temporary' },
  inactive: { text: 'Inactiva', className: 'status--voided', icon: 'status-inactive' },
};

/**
 * @param {string} name
 * @returns {string} La primera letra de las dos primeras palabras, o de la única.
 */
function getInitials(name) {
  const words = name.trim().split(/\s+/).slice(0, 2);
  // Por carácter: con word[0], un emoji quedaría partido.
  return words.map((word) => [...word][0].toLocaleUpperCase('es')).join('');
}

/**
 * Crea el círculo con las iniciales. Es decorativo: el nombre siempre va al lado.
 *
 * @param {string} name
 * @returns {HTMLElement}
 */
export function createInitials(name) {
  const initials = createNode('span', 'user-initials', getInitials(name));
  initials.setAttribute('aria-hidden', 'true');
  return initials;
}

/**
 * Crea el encabezado de la tarjeta.
 *
 * @param {{full_name: string, role: string}} user
 * @param {string} nameId Id del nombre, que le da título a la tarjeta.
 * @returns {HTMLElement}
 */
export function createCardHeader({ full_name: fullName, role }, nameId) {
  const name = createNode('h2', 'user-card__name', fullName);
  name.id = nameId;
  const roleText = createNode('p', 'user-card__role', getRole(role).label);
  return createNode(
    'div',
    'user-card__header',
    createInitials(fullName),
    createNode('div', 'user-card__identity', name, roleText)
  );
}

/**
 * Crea la etiqueta de estado. Una cuenta inactiva se muestra así aunque también tenga
 * una contraseña temporal: mientras siga inactiva, no puede entrar con ninguna.
 *
 * @param {import('../api/users.js').UserAccount} user
 * @returns {HTMLElement}
 */
export function createUserStatus(user) {
  if (!user.is_active) return createStatus(STATUSES.inactive);
  return createStatus(user.must_change_password ? STATUSES.temporary : STATUSES.active);
}

/**
 * @param {import('../api/users.js').UserAccount} user
 * @returns {string}
 */
export function getLastLogin({ last_login_at: lastLogin }) {
  return lastLogin === null ? 'Nunca' : formatDateTime(lastLogin);
}

/**
 * @param {import('../api/users.js').UserAccount} user
 * @returns {string} Como «Último ingreso: hoy, 7:58 a. m.».
 */
export function getLastLoginText(user) {
  const text = getLastLogin(user);
  // Después de los dos puntos va en minúscula.
  return `Último ingreso: ${text[0].toLowerCase()}${text.slice(1)}`;
}

/**
 * Crea la lista de datos que solo se leen.
 *
 * @param {{label: string, value: string, help?: string}[]} items
 * @returns {HTMLElement}
 */
export function createUserData(items) {
  const groups = items.map(({ label, value, help }) => {
    const group = createNode('div', '', createNode('dt', '', label), createNode('dd', '', value));
    if (help) group.append(createNode('dd', 'user-card__help', help));
    return group;
  });
  return createNode('dl', 'user-card__data', ...groups);
}
