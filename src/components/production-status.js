// Etiqueta de estado de una producción. La usan la lista y el detalle.
import { createStatus } from './record-list.js';

const STATUSES = {
  registered: { text: 'Registrado', className: 'status--registered', icon: 'status-registered' },
  edited: { text: 'Editado', className: 'status--edited', icon: 'status-edited' },
};

/**
 * Crea la etiqueta. Quien la agrega a la página dibuja su ícono con renderIcons().
 *
 * @param {import('../api/productions.js').Production} production
 * @returns {HTMLElement}
 */
export function createProductionStatus({ status }) {
  return createStatus(STATUSES[status]);
}
