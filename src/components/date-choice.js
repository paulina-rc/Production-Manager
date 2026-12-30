// Campo para elegir el día de una producción: un botón por cada uno de los dos
// últimos días hábiles y «Otra fecha», que muestra un campo de fecha.
import { FIRST_YEAR, formatDay, getLastWeekdays, getToday } from '../core/dates.js';
import { createNode } from '../core/dom.js';

const OTHER_TEXT = 'Otra fecha';

/**
 * Un campo de form-fields.js que además da el día elegido.
 *
 * @typedef {import('./form-fields.js').FormField & {getValue: () => string}} DateChoice
 */

/**
 * @param {string} id
 * @returns {HTMLInputElement}
 */
function createDateInput(id) {
  const input = Object.assign(document.createElement('input'), {
    id: `${id}-other`,
    type: 'date',
    min: `${FIRST_YEAR}-01-01`,
    max: getToday(),
    autocomplete: 'off',
  });
  input.setAttribute('aria-label', OTHER_TEXT);
  return input;
}

/**
 * @param {string} text
 * @returns {HTMLButtonElement}
 */
function createOption(text) {
  const button = createNode('button', 'segmented__option date-choice__option', text);
  button.type = 'button';
  return button;
}

/**
 * Arma el campo. Empieza en el día hábil más nuevo.
 *
 * @param {object} options
 * @param {string} options.label
 * @param {string} options.name El que usa la API en los errores.
 * @param {string} options.id
 * @param {string} [options.value] Día inicial, en YYYY-MM-DD. Si no es uno de los
 *     botones, se ve en «Otra fecha».
 * @param {() => void} options.onChange Se llama cuando la persona cambia el día.
 * @returns {DateChoice} getValue da el día en YYYY-MM-DD, o '' si falta.
 */
export function createDateChoice({ label, name, id, value, onChange }) {
  const days = getLastWeekdays();
  const dayButtons = days.map((day) => createOption(formatDay(day)));
  const otherButton = createOption(OTHER_TEXT);
  const buttons = [...dayButtons, otherButton];
  const input = createDateInput(id);

  const labelNode = createNode('p', 'date-choice__label', label);
  labelNode.id = `${id}-label`;
  const control = createNode(
    'div',
    'date-choice',
    createNode('div', 'segmented date-choice__options', ...buttons),
    input
  );
  control.id = id;
  control.setAttribute('role', 'group');
  control.setAttribute('aria-labelledby', labelNode.id);

  let selected = otherButton;

  function select(button) {
    selected = button;
    for (const option of buttons) {
      option.setAttribute('aria-pressed', String(option === button));
    }
    input.hidden = button !== otherButton;
  }

  for (const button of buttons) {
    button.addEventListener('click', () => {
      select(button);
      onChange();
    });
  }
  input.addEventListener('input', onChange);

  // Un grupo no recibe el foco. Con un error, form-fields.js se lo da al campo: va a
  // lo que la persona puede corregir.
  control.focus = () => (selected === otherButton ? input : selected).focus();

  const initialDay = value ?? days[0];
  const initialButton = dayButtons[days.indexOf(initialDay)] ?? otherButton;
  if (initialButton === otherButton) input.value = initialDay;
  select(initialButton);

  return {
    name,
    container: createNode('div', 'field', labelNode, control),
    control,
    getValue: () => days[dayButtons.indexOf(selected)] ?? input.value,
  };
}
