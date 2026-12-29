// Diálogo para agregar o editar un producto: pide el nombre y la unidad. La página
// decide qué pasa después.
import { createProduct, updateProduct } from '../api/catalogs.js';
import { createNode } from '../core/dom.js';
import { createField, openFormDialog } from './form-dialog.js';

const RENAME_HELP = 'El cambio también se ve en los registros anteriores.';

// Los mismos textos que responde la API si falta el dato.
const REQUIRED_MESSAGES = {
  name: 'Escriba el nombre.',
  default_unit_id: 'Elija una unidad.',
};

/**
 * @param {import('../api/catalogs.js').Product|null} product
 * @returns {import('./form-dialog.js').FormField}
 */
function createNameField(product) {
  const field = createField('Nombre', 'input', {
    name: 'name',
    maxLength: 150,
    value: product?.name ?? '',
  });
  if (product === null) return field;

  const help = createNode('p', 'field__help', RENAME_HELP);
  help.id = `${field.control.id}-help`;
  field.container.append(help);
  field.control.setAttribute('aria-describedby', help.id);
  return field;
}

/**
 * Al editar, la unidad actual aparece aunque esté inactiva: sin ella, el select
 * mostraría otra y el producto cambiaría de unidad sin querer.
 *
 * @param {import('../api/catalogs.js').Product|null} product
 * @param {import('../api/catalogs.js').Unit[]} units Las activas.
 * @returns {import('./form-dialog.js').FormField}
 */
function createUnitField(product, units) {
  const field = createField('Unidad', 'select', { name: 'default_unit_id' });
  const options = units.map((unit) => new Option(unit.name, unit.id));
  if (product === null) {
    options.unshift(new Option('Elija una unidad', ''));
  } else if (!units.some((unit) => unit.id === product.default_unit_id)) {
    options.push(new Option(`${product.unit.name} (inactiva)`, product.default_unit_id));
  }

  field.control.append(...options);
  field.control.value = product?.default_unit_id ?? '';
  return field;
}

/**
 * Guarda el producto. Al editar manda solo lo que cambió.
 *
 * @param {import('../api/catalogs.js').Product|null} product
 * @param {{name: string, default_unit_id: number}} data
 * @returns {Promise<import('../api/catalogs.js').Product|null>} null si no cambió
 *     nada: no se hace el pedido.
 */
async function saveProduct(product, data) {
  if (product === null) return createProduct(data);

  const changes = Object.entries(data).filter(([name, value]) => value !== product[name]);
  return changes.length > 0 ? updateProduct(product.id, Object.fromEntries(changes)) : null;
}

/**
 * Abre el diálogo y guarda el producto.
 *
 * @param {object} options
 * @param {import('../api/catalogs.js').Product} [options.product] El que se edita;
 *     sin él, se agrega uno.
 * @param {import('../api/catalogs.js').Unit[]} options.units Las activas.
 * @param {HTMLElement} options.opener Recibe el foco al cerrar.
 * @returns {Promise<import('../api/catalogs.js').Product|null>} El producto
 *     guardado, o null si se canceló o no cambió nada.
 */
export function showProductDialog({ product = null, units, opener }) {
  return openFormDialog({
    title: product === null ? 'Agregar producto' : 'Editar producto',
    fields: [createNameField(product), createUnitField(product, units)],
    submitText: 'Guardar',
    busyText: 'Guardando…',
    errorText: 'No se pudo guardar el producto. Intente de nuevo.',
    requiredMessages: REQUIRED_MESSAGES,
    readData: ({ name, default_unit_id: unit }) => ({
      name: name.value.trim(),
      default_unit_id: unit.value === '' ? '' : Number(unit.value),
    }),
    save: (data) => saveProduct(product, data),
    opener,
  });
}
