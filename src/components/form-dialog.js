// Diálogo con un formulario, para crear o editar: muestra los errores y espera a
// que se guarde. Cada diálogo pone su título, sus campos y cómo se guarda.
import { ApiError } from '../api/http.js';
import { createNode } from '../core/dom.js';
import { clearFieldError, createField, showFieldErrors } from './form-fields.js';
import { openModal } from './modal.js';

// Los diálogos importan de aquí todo lo que necesitan para armar su formulario.
export { createField };

/** @typedef {import('./form-fields.js').FormField} FormField */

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
