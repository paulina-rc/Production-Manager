// Diálogo para crear una cuenta: pide el nombre, el correo y el rol, y muestra
// los errores. La página decide qué pasa después.
import { ApiError } from '../api/http.js';
import { createUser } from '../api/users.js';
import { openModal } from './modal.js';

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

// Los mismos textos que responde la API si falta el dato. Lo demás lo revisa
// solo ella.
const REQUIRED_MESSAGES = {
  full_name: 'Escriba el nombre.',
  email: 'Escriba el correo.',
};
const UNEXPECTED_MESSAGE = 'No se pudo crear la cuenta. Intente de nuevo.';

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
 * @param {string} label
 * @param {object} attributes Propiedades del campo; id es obligatoria.
 * @returns {{field: HTMLElement, input: HTMLInputElement}}
 */
function createTextField(label, attributes) {
  const input = Object.assign(document.createElement('input'), {
    required: true,
    autocomplete: 'off',
    ...attributes,
  });
  const labelNode = createNode('label', '', label);
  labelNode.htmlFor = input.id;
  return { field: createNode('div', 'field', labelNode, input), input };
}

/**
 * Arma el grupo de roles, con el primero elegido. Son radios de verdad, para que
 * funcionen las flechas del teclado.
 *
 * @returns {HTMLElement}
 */
function createRoleGroup() {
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
  return group;
}

/**
 * Arma el diálogo sin mostrarlo.
 */
function createDialog() {
  const title = createNode('h2', 'dialog__title', 'Crear cuenta');
  title.id = 'create-user-title';

  const name = createTextField('Nombre completo', {
    id: 'create-user-name',
    name: 'full_name',
    type: 'text',
    maxLength: 100,
  });
  const email = createTextField('Correo', {
    id: 'create-user-email',
    name: 'email',
    type: 'email',
    maxLength: 150,
    autocapitalize: 'none',
    spellcheck: false,
  });
  // Solo lo conoce Safari, y como atributo.
  email.input.setAttribute('autocorrect', 'off');
  const roles = createRoleGroup();

  const formError = createNode('p', 'message message--error');
  formError.setAttribute('role', 'alert');
  formError.hidden = true;

  const submitButton = createNode('button', 'button button--primary', 'Crear cuenta');
  submitButton.type = 'submit';
  const cancelButton = createNode('button', 'button', 'Cancelar');
  cancelButton.type = 'button';

  const form = createNode(
    'form',
    '',
    createNode(
      'div',
      'dialog__body create-user__fields',
      name.field,
      email.field,
      roles,
      formError
    ),
    createNode('div', 'dialog__actions', submitButton, cancelButton)
  );
  // Los mensajes los pone este módulo, no el navegador.
  form.noValidate = true;

  const dialog = createNode('div', 'dialog', title, form);
  dialog.setAttribute('aria-labelledby', title.id);

  // container recibe el mensaje; control lo anuncia. En el rol son el grupo.
  const fields = {
    full_name: { container: name.field, control: name.input },
    email: { container: email.field, control: email.input },
    role: { container: roles, control: roles },
  };
  return { dialog, form, fields, formError, submitButton, cancelButton };
}

/**
 * @param {{container: HTMLElement, control: HTMLElement}} field
 */
function clearFieldError({ container, control }) {
  const error = document.getElementById(`${control.id}-error`);
  if (!error) return;

  error.remove();
  container.classList.remove('field--error');
  control.removeAttribute('aria-invalid');
  // El rol tiene además su propia descripción, que se conserva.
  const rest = control.getAttribute('aria-describedby').replace(error.id, '').trim();
  if (rest) control.setAttribute('aria-describedby', rest);
  else control.removeAttribute('aria-describedby');
}

/**
 * @param {{container: HTMLElement, control: HTMLElement}} field
 * @param {string} message
 */
function showFieldError({ container, control }, message) {
  const error = createNode('p', 'field__error', message);
  error.id = `${control.id}-error`;
  container.classList.add('field--error');
  container.append(error);
  control.setAttribute('aria-invalid', 'true');
  const description = control.getAttribute('aria-describedby') ?? '';
  control.setAttribute('aria-describedby', `${description} ${error.id}`.trim());
}

/**
 * Marca los campos con error y lleva el foco al primero.
 *
 * @param {ReturnType<typeof createDialog>} parts
 * @param {Record<string, string>} messages Mensaje por nombre de campo.
 * @returns {boolean} false si ninguno es de este formulario.
 */
function showFieldErrors({ form, fields }, messages) {
  const names = Object.keys(fields).filter((name) => messages[name]);
  for (const name of names) showFieldError(fields[name], messages[name]);
  if (names.length === 0) return false;

  const target = names[0] === 'role' ? form.querySelector(':checked') : fields[names[0]].control;
  target.focus();
  return true;
}

/**
 * @param {ReturnType<typeof createDialog>} parts
 */
function clearErrors({ fields, formError }) {
  formError.hidden = true;
  formError.textContent = '';
  Object.values(fields).forEach(clearFieldError);
}

/**
 * @param {ReturnType<typeof createDialog>} parts
 * @param {boolean} isBusy
 */
function setBusy({ submitButton, cancelButton }, isBusy) {
  submitButton.disabled = isBusy;
  submitButton.setAttribute('aria-busy', String(isBusy));
  submitButton.textContent = isBusy ? 'Creando…' : 'Crear cuenta';
  // Con disabled perdería el foco si lo tiene; no cerrar lo asegura canClose.
  cancelButton.setAttribute('aria-disabled', String(isBusy));
}

/**
 * @param {ReturnType<typeof createDialog>} parts
 * @param {unknown} error
 */
function handleError(parts, error) {
  if (!(error instanceof ApiError)) console.error(error);
  else if (showFieldErrors(parts, error.fields)) return;

  parts.formError.hidden = false;
  parts.formError.textContent = error instanceof ApiError ? error.message : UNEXPECTED_MESSAGE;
  // Al desactivarlo perdió el foco.
  parts.submitButton.focus();
}

/**
 * Abre el diálogo y crea la cuenta. Se cierra con «Cancelar» o con Escape; un
 * clic fuera no lo cierra, para no perder lo escrito.
 *
 * Con el pedido en camino no se puede cerrar: se perdería el aviso si falla, o la
 * contraseña temporal si la cuenta se crea.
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
  const parts = createDialog();
  const { dialog, form, fields, submitButton, cancelButton } = parts;

  return new Promise((resolve) => {
    let user = null;
    const close = openModal({
      dialog,
      initialFocus: fields.full_name.control,
      opener,
      onClose() {
        resolve(user);
      },
      canClose: () => !submitButton.disabled,
    });

    async function handleSubmit(event) {
      event.preventDefault();
      if (submitButton.disabled) return;

      clearErrors(parts);
      const { full_name: name, email, role } = form.elements;
      const data = { full_name: name.value.trim(), email: email.value.trim(), role: role.value };
      const missing = Object.keys(REQUIRED_MESSAGES).filter((key) => data[key] === '');
      const messages = missing.map((key) => [key, REQUIRED_MESSAGES[key]]);
      if (showFieldErrors(parts, Object.fromEntries(messages))) return;

      setBusy(parts, true);
      try {
        user = await createUser(data);
      } catch (error) {
        setBusy(parts, false);
        handleError(parts, error);
        return;
      }

      setBusy(parts, false);
      close();
    }

    form.addEventListener('submit', handleSubmit);
    for (const field of Object.values(fields)) {
      field.container.addEventListener('input', () => clearFieldError(field));
    }
    cancelButton.addEventListener('click', close);
  });
}
