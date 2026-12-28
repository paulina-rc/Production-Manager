// Diálogo con un formulario, para crear o editar: muestra los errores y espera a
// que se guarde. Cada diálogo pone su título, sus campos y cómo se guarda.
import { ApiError } from '../api/http.js';
import { createNode } from '../core/dom.js';
import { openModal } from './modal.js';

/**
 * Un campo del formulario. createField() arma los de texto y los select; una
 * casilla o un grupo de radios los arma cada diálogo con esta misma forma.
 *
 * @typedef {object} FormField
 * @property {string} name El que usa la API en los errores.
 * @property {HTMLElement} container Recibe el mensaje de error.
 * @property {HTMLElement} control Anuncia el error; lleva id. En un grupo de
 *     radios es el fieldset.
 */

/**
 * Arma un campo obligatorio con su etiqueta. A un select se le agregan después
 * las opciones, en control.
 *
 * @param {string} label
 * @param {'input'|'select'} tag
 * @param {object} properties Propiedades del control; name es obligatoria. Para
 *     editar, value lleva el valor actual.
 * @returns {FormField}
 */
export function createField(label, tag, properties) {
  const control = Object.assign(document.createElement(tag), {
    id: `form-dialog-${properties.name}`,
    required: true,
    autocomplete: 'off',
    ...properties,
  });
  const labelNode = createNode('label', '', label);
  labelNode.htmlFor = control.id;
  const container = createNode('div', 'field', labelNode, control);
  return { name: properties.name, container, control };
}

/**
 * Arma el diálogo sin mostrarlo.
 *
 * @param {string} titleText
 * @param {FormField[]} fields
 * @param {string} submitText
 */
function createDialog(titleText, fields, submitText) {
  const title = createNode('h2', 'dialog__title', titleText);
  title.id = 'form-dialog-title';

  const formError = createNode('p', 'message message--error');
  formError.setAttribute('role', 'alert');
  formError.hidden = true;

  const submitButton = createNode('button', 'button button--primary', submitText);
  submitButton.type = 'submit';
  const cancelButton = createNode('button', 'button', 'Cancelar');
  cancelButton.type = 'button';

  const containers = fields.map((field) => field.container);
  const form = createNode(
    'form',
    '',
    createNode('div', 'dialog__body dialog__fields', ...containers, formError),
    createNode('div', 'dialog__actions', submitButton, cancelButton)
  );
  // Los mensajes los pone este módulo, no el navegador.
  form.noValidate = true;

  const dialog = createNode('div', 'dialog', title, form);
  dialog.setAttribute('aria-labelledby', title.id);
  return { dialog, form, fields, formError, submitButton, cancelButton };
}

/**
 * Un grupo de radios no recibe el foco: lo recibe el elegido.
 *
 * @param {FormField} field
 */
function focusField({ control }) {
  const target = control.matches('fieldset') ? control.querySelector(':checked') : control;
  target.focus();
}

/**
 * @param {FormField} field
 */
function clearFieldError({ container, control }) {
  const error = document.getElementById(`${control.id}-error`);
  if (!error) return;

  error.remove();
  container.classList.remove('field--error');
  control.removeAttribute('aria-invalid');
  // Un campo puede tener además su propia descripción, que se conserva.
  const rest = control.getAttribute('aria-describedby').replace(error.id, '').trim();
  if (rest) control.setAttribute('aria-describedby', rest);
  else control.removeAttribute('aria-describedby');
}

/**
 * @param {FormField} field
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
 * @param {FormField[]} fields
 * @param {Record<string, string>} messages Mensaje por nombre de campo.
 * @returns {boolean} false si ninguno es de este formulario.
 */
function showFieldErrors(fields, messages) {
  const invalid = fields.filter(({ name }) => messages[name]);
  for (const field of invalid) showFieldError(field, messages[field.name]);
  if (invalid.length === 0) return false;

  focusField(invalid[0]);
  return true;
}

/**
 * @param {ReturnType<typeof createDialog>} parts
 */
function clearErrors({ fields, formError }) {
  formError.hidden = true;
  formError.textContent = '';
  fields.forEach(clearFieldError);
}

/**
 * @param {ReturnType<typeof createDialog>} parts
 * @param {boolean} isBusy
 * @param {string} text El del botón que guarda.
 */
function setBusy({ submitButton, cancelButton }, isBusy, text) {
  submitButton.disabled = isBusy;
  submitButton.setAttribute('aria-busy', String(isBusy));
  submitButton.textContent = text;
  // Con disabled perdería el foco si lo tiene; no cerrar lo asegura canClose.
  cancelButton.setAttribute('aria-disabled', String(isBusy));
}

/**
 * @param {ReturnType<typeof createDialog>} parts
 * @param {unknown} error
 * @param {string} fallback Mensaje si el error no viene de la API.
 */
function handleError({ fields, formError, submitButton }, error, fallback) {
  if (!(error instanceof ApiError)) console.error(error);
  else if (showFieldErrors(fields, error.fields)) return;

  formError.hidden = false;
  formError.textContent = error instanceof ApiError ? error.message : fallback;
  // Al desactivarlo perdió el foco.
  submitButton.focus();
}

/**
 * Abre el diálogo y guarda lo escrito. Se cierra con «Cancelar» o con Escape; un
 * clic fuera no lo cierra, para no perder lo escrito.
 *
 * Con el pedido en camino no se puede cerrar: se perdería el aviso si falla, o la
 * respuesta si se guarda.
 *
 * @template T
 * @param {object} options
 * @param {string} options.title
 * @param {FormField[]} options.fields En el orden en que se ven. El primero recibe
 *     el foco al abrir.
 * @param {string} options.submitText Botón que guarda, como «Guardar».
 * @param {string} options.busyText El mismo botón mientras responde la API.
 * @param {string} options.errorText Mensaje si algo falla sin respuesta de la API.
 * @param {Record<string, string>} options.requiredMessages Mensaje de cada campo
 *     que no puede ir vacío. Lo demás lo revisa solo la API.
 * @param {(elements: HTMLFormControlsCollection) => object} options.readData Lee
 *     los datos, con los nombres de la API. Uno sin llenar queda en ''.
 * @param {(data: object) => Promise<T>} options.save Hace el pedido.
 * @param {HTMLElement} options.opener Recibe el foco al cerrar.
 * @returns {Promise<T|null>} Lo que dio save, o null si se canceló.
 */
export function openFormDialog({
  title,
  fields,
  submitText,
  busyText,
  errorText,
  requiredMessages,
  readData,
  save,
  opener,
}) {
  const parts = createDialog(title, fields, submitText);
  const { dialog, form, submitButton, cancelButton } = parts;

  return new Promise((resolve) => {
    let saved = null;
    const close = openModal({
      dialog,
      initialFocus: fields[0].control,
      opener,
      onClose() {
        resolve(saved);
      },
      canClose: () => !submitButton.disabled,
    });

    async function handleSubmit(event) {
      event.preventDefault();
      if (submitButton.disabled) return;

      clearErrors(parts);
      const data = readData(form.elements);
      const missing = Object.entries(requiredMessages).filter(([name]) => data[name] === '');
      if (showFieldErrors(fields, Object.fromEntries(missing))) return;

      setBusy(parts, true, busyText);
      try {
        saved = await save(data);
      } catch (error) {
        setBusy(parts, false, submitText);
        handleError(parts, error, errorText);
        return;
      }

      setBusy(parts, false, submitText);
      close();
    }

    form.addEventListener('submit', handleSubmit);
    for (const field of fields) {
      field.container.addEventListener('input', () => clearFieldError(field));
    }
    cancelButton.addEventListener('click', close);
  });
}
