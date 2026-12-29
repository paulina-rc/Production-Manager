// Diálogo para crear una cuenta: pide el nombre, el correo y el rol. La página
// decide qué pasa después.
import { createUser } from '../api/users.js';
import { createNode } from '../core/dom.js';
import { createField, openFormDialog } from './form-dialog.js';

// Lo que puede hacer cada rol está en docs/permisos.md.
const ROLES = [
  {
    value: 'professor',
    label: 'Profesor',
    description: 'Registra producciones y corrige las propias.',
  },
  {
    value: 'administration',
    label: 'Administración',
    description: 'Registra, corrige todos los registros y ve los reportes.',
  },
  { value: 'admin', label: 'Admin', description: 'Ve y administra todo.' },
];

// Los mismos textos que responde la API si falta el dato.
const REQUIRED_MESSAGES = {
  full_name: 'Escriba el nombre.',
  email: 'Escriba el correo.',
};

/**
 * Arma el grupo de roles, con el primero elegido. Son radios de verdad, para que
 * funcionen las flechas del teclado.
 *
 * @returns {import('./form-dialog.js').FormField}
 */
function createRoleField() {
  const description = createNode('p', 'create-user__role-description', ROLES[0].description);
  description.id = 'create-user-role-description';
  description.setAttribute('aria-live', 'polite');

  const options = ROLES.map((role, index) => {
    const radio = document.createElement('input');
    radio.type = 'radio';
    radio.name = 'role';
    radio.value = role.value;
    radio.defaultChecked = index === 0;
    radio.addEventListener('change', () => {
      description.textContent = role.description;
    });
    return createNode('label', 'create-user__role', radio, createNode('span', '', role.label));
  });

  const group = createNode(
    'fieldset',
    'create-user__roles',
    createNode('legend', '', 'Rol'),
    createNode('div', 'create-user__role-options', ...options),
    description
  );
  group.id = 'create-user-role';
  group.setAttribute('role', 'radiogroup');
  group.setAttribute('aria-describedby', description.id);
  return { name: 'role', container: group, control: group };
}

/**
 * @returns {import('./form-dialog.js').FormField[]}
 */
function createFields() {
  const name = createField('Nombre completo', 'input', { name: 'full_name', maxLength: 100 });
  const email = createField('Correo', 'input', {
    name: 'email',
    type: 'email',
    maxLength: 150,
    autocapitalize: 'none',
    spellcheck: false,
  });
  // Solo lo conoce Safari, y como atributo.
  email.control.setAttribute('autocorrect', 'off');
  return [name, email, createRoleField()];
}

/**
 * Abre el diálogo y crea la cuenta.
 *
 * Quien lo llama no debe guardar la contraseña.
 *
 * @param {object} options
 * @param {HTMLElement} options.opener Recibe el foco al cerrar.
 * @returns {Promise<(import('../api/users.js').UserAccount
 *     & import('../api/users.js').TemporaryPassword)|null>} La cuenta creada, o
 *     null si no se creó.
 */
export function showCreateUser({ opener }) {
  return openFormDialog({
    title: 'Crear cuenta',
    fields: createFields(),
    submitText: 'Crear cuenta',
    busyText: 'Creando…',
    errorText: 'No se pudo crear la cuenta. Intente de nuevo.',
    requiredMessages: REQUIRED_MESSAGES,
    readData: ({ full_name: name, email, role }) => ({
      full_name: name.value.trim(),
      email: email.value.trim(),
      role: role.value,
    }),
    save: createUser,
    opener,
  });
}
