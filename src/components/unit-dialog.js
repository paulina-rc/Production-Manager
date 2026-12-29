// Diálogo para agregar o editar una unidad: pide el nombre, la abreviatura y si
// acepta decimales. La página decide qué pasa después.
import { createUnit, updateUnit } from '../api/catalogs.js';
import { createNode } from '../core/dom.js';
import { createField, openFormDialog } from './form-dialog.js';

const RENAME_HELP = 'El cambio también se ve en los registros anteriores.';
const DECIMALS_HELP = 'Marque esta opción si se puede registrar, por ejemplo, 2,5.';

// Los mismos textos que responde la API si falta el dato.
const REQUIRED_MESSAGES = {
  name: 'Escriba el nombre.',
  symbol: 'Escriba la abreviatura.',
};

/**
 * Agrega una ayuda debajo del campo, que el lector de pantalla lee con él.
 *
 * @param {import('./form-dialog.js').FormField} field
 * @param {string} text
 */
function addHelp({ container, control }, text) {
  const help = createNode('p', 'field__help', text);
  help.id = `${control.id}-help`;
  container.append(help);
  control.setAttribute('aria-describedby', help.id);
}

/**
 * @param {boolean} isChecked
 * @returns {import('./form-dialog.js').FormField}
 */
function createDecimalsField(isChecked) {
  const control = Object.assign(document.createElement('input'), {
    id: 'unit-dialog-decimals',
    type: 'checkbox',
    name: 'allows_decimals',
    checked: isChecked,
  });
  const label = createNode('label', 'checkbox__label', control, 'Acepta decimales');
  return { name: 'allows_decimals', container: createNode('div', 'checkbox', label), control };
}

/**
 * @param {import('../api/catalogs.js').Unit|null} unit
 * @returns {import('./form-dialog.js').FormField[]}
 */
function createFields(unit) {
  const name = createField('Nombre', 'input', {
    name: 'name',
    maxLength: 50,
    value: unit?.name ?? '',
  });
  if (unit !== null) addHelp(name, RENAME_HELP);

  const symbol = createField('Abreviatura', 'input', {
    name: 'symbol',
    maxLength: 10,
    placeholder: 'Ej.: kg',
    // Sin esto, un celular escribiría «Kg».
    autocapitalize: 'none',
    value: unit?.symbol ?? '',
  });

  const decimals = createDecimalsField(unit?.allows_decimals ?? false);
  addHelp(decimals, DECIMALS_HELP);
  return [name, symbol, decimals];
}

/**
 * Guarda la unidad. Al editar manda solo lo que cambió.
 *
 * @param {import('../api/catalogs.js').Unit|null} unit
 * @param {{name: string, symbol: string, allows_decimals: boolean}} data
 * @returns {Promise<import('../api/catalogs.js').Unit|null>} null si no cambió
 *     nada: no se hace el pedido.
 */
async function saveUnit(unit, data) {
  if (unit === null) return createUnit(data);

  const changes = Object.entries(data).filter(([name, value]) => value !== unit[name]);
  return changes.length > 0 ? updateUnit(unit.id, Object.fromEntries(changes)) : null;
}

/**
 * Abre el diálogo y guarda la unidad.
 *
 * @param {object} options
 * @param {import('../api/catalogs.js').Unit} [options.unit] La que se edita; sin
 *     ella, se agrega una.
 * @param {HTMLElement} options.opener Recibe el foco al cerrar.
 * @returns {Promise<import('../api/catalogs.js').Unit|null>} La unidad guardada, o
 *     null si se canceló o no cambió nada.
 */
export function showUnitDialog({ unit = null, opener }) {
  return openFormDialog({
    title: unit === null ? 'Agregar unidad' : 'Editar unidad',
    fields: createFields(unit),
    submitText: 'Guardar',
    busyText: 'Guardando…',
    errorText: 'No se pudo guardar la unidad. Intente de nuevo.',
    requiredMessages: REQUIRED_MESSAGES,
    readData: ({ name, symbol, allows_decimals: decimals }) => ({
      name: name.value.trim(),
      symbol: symbol.value.trim(),
      allows_decimals: decimals.checked,
    }),
    save: (data) => saveUnit(unit, data),
    opener,
  });
}
