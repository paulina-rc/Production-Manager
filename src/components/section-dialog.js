// Diálogo para agregar o editar una sección: pide el nivel y el número. La página
// decide qué pasa después.
import { createSection, updateSection } from '../api/catalogs.js';
import { createNode } from '../core/dom.js';
import { createField, openFormDialog } from './form-dialog.js';

const RENAME_HELP = 'El cambio también se ve en los registros anteriores.';

// El mismo texto que responde la API si falta el dato.
const REQUIRED_MESSAGES = { name: 'Escriba el nivel y el número, como 10-3.' };

/**
 * @param {import('../api/catalogs.js').Section|null} section
 * @returns {import('./form-dialog.js').FormField}
 */
function createNameField(section) {
  const field = createField('Sección', 'input', {
    name: 'name',
    placeholder: 'Ej.: 10-3',
    value: section?.name ?? '',
  });
  if (section === null) return field;

  const help = createNode('p', 'field__help', RENAME_HELP);
  help.id = `${field.control.id}-help`;
  field.container.append(help);
  field.control.setAttribute('aria-describedby', help.id);
  return field;
}

/**
 * @param {import('../api/catalogs.js').Section|null} section
 * @param {number} schoolYear
 * @param {string} name
 * @returns {Promise<import('../api/catalogs.js').Section|null>} null si no cambió
 *     nada: no se hace el pedido.
 */
async function saveSection(section, schoolYear, name) {
  if (section === null) return createSection({ name, school_year: schoolYear });
  return name === section.name ? null : updateSection(section.id, { name });
}

/**
 * Abre el diálogo y guarda la sección. El título dice el curso lectivo, porque
 * después no se puede cambiar.
 *
 * @param {object} options
 * @param {import('../api/catalogs.js').Section} [options.section] La que se edita;
 *     sin ella, se agrega una.
 * @param {number} options.schoolYear Curso lectivo de la sección.
 * @param {HTMLElement} options.opener Recibe el foco al cerrar.
 * @returns {Promise<import('../api/catalogs.js').Section|null>} La sección guardada,
 *     o null si se canceló o no cambió nada.
 */
export function showSectionDialog({ section = null, schoolYear, opener }) {
  const action = section === null ? 'Agregar sección' : `Editar sección ${section.name}`;
  return openFormDialog({
    title: `${action} de ${schoolYear}`,
    fields: [createNameField(section)],
    submitText: 'Guardar',
    busyText: 'Guardando…',
    errorText: 'No se pudo guardar la sección. Intente de nuevo.',
    requiredMessages: REQUIRED_MESSAGES,
    readData: ({ name }) => ({ name: name.value.trim() }),
    save: ({ name }) => saveSection(section, schoolYear, name),
    opener,
  });
}
