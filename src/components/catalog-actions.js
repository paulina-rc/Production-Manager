// Lo que las listas de productos, unidades y secciones tienen igual: el estado y las
// acciones de cada fila.
import { createStatus } from './record-list.js';

/**
 * @param {boolean} isActive
 * @param {string} text
 * @returns {HTMLElement}
 */
export function createActiveStatus(isActive, text) {
  return createStatus({
    text,
    className: isActive ? 'status--registered' : 'status--voided',
    icon: isActive ? 'status-active' : 'status-inactive',
  });
}

/**
 * Las acciones de una fila, iguales en todos los catálogos. Cambiar el estado no pide
 * confirmar: se revierte con un clic y no afecta los registros.
 *
 * @param {{name: string, is_active: boolean}} item
 * @param {object} options
 * @param {Pick<import('./record-list.js').ListAction, 'errorText'|'run'>}
 *     options.edit
 * @param {Pick<import('./record-list.js').ListAction, 'errorText'|'run'>}
 *     options.changeStatus
 * @returns {import('./record-list.js').ListAction[]}
 */
export function createActions(item, { edit, changeStatus }) {
  const verb = item.is_active ? 'Desactivar' : 'Activar';
  return [
    { key: 'edit', text: 'Editar', label: `Editar ${item.name}`, ...edit },
    { key: 'status', text: verb, label: `${verb} ${item.name}`, ...changeStatus },
  ];
}
