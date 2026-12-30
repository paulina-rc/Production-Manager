// Campos de un formulario: los arma y les pone o les quita el mensaje de error. Los
// usan los diálogos con formulario y el panel de una cuenta.
import { createNode } from '../core/dom.js';

/**
 * Un campo del formulario. createField() arma los de texto y los select; una
 * casilla o un grupo de radios los arma cada formulario con esta misma forma.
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
 * @param {'input'|'select'|'textarea'} tag
 * @param {object} properties Propiedades del control; name es obligatoria. Para
 *     editar, value lleva el valor actual. Fuera de un diálogo lleva su propio id,
 *     para no repetir el de un diálogo que se abra encima.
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
export function clearFieldError({ container, control }) {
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
 * @param {boolean} isAnnounced Con true, el lector de pantalla lo lee al aparecer.
 */
function showFieldError({ container, control }, message, isAnnounced) {
  const error = createNode('p', 'field__error', message);
  error.id = `${control.id}-error`;
  if (isAnnounced) error.setAttribute('role', 'alert');
  container.classList.add('field--error');
  container.append(error);
  control.setAttribute('aria-invalid', 'true');
  const description = control.getAttribute('aria-describedby') ?? '';
  control.setAttribute('aria-describedby', `${description} ${error.id}`.trim());
}

/**
 * Marca los campos con error y lleva el foco al primero. Si el foco no se mueve, los
 * mensajes se anuncian solos.
 *
 * @param {FormField[]} fields
 * @param {Record<string, string>} messages Mensaje por nombre de campo.
 * @param {object} [options]
 * @param {boolean} [options.moveFocus] Con false, el foco queda donde está.
 * @returns {boolean} false si ninguno es de este formulario.
 */
export function showFieldErrors(fields, messages, { moveFocus = true } = {}) {
  const invalid = fields.filter(({ name }) => messages[name]);
  for (const field of invalid) showFieldError(field, messages[field.name], !moveFocus);
  if (invalid.length === 0) return false;

  if (moveFocus) focusField(invalid[0]);
  return true;
}
