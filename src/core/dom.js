// Ayuda para crear elementos de la página desde JavaScript.

/**
 * @param {string} tag
 * @param {string} className Vacía si no lleva clases.
 * @param {...(Node|string)} children Un texto entra como texto, nunca como HTML.
 * @returns {HTMLElement}
 */
export function createNode(tag, className, ...children) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  node.append(...children);
  return node;
}
