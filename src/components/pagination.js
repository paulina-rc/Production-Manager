// Botones para pasar de una página a otra en una lista larga. Los estilos están en
// src/css/pagination.css.
import { createNode } from '../core/dom.js';
import { renderIcons } from '../core/icons.js';

/**
 * @param {string} icon Uno de los de icons.js.
 * @returns {HTMLElement}
 */
function createPlaceholder(icon) {
  const placeholder = document.createElement('span');
  placeholder.dataset.icon = icon;
  return placeholder;
}

/**
 * @param {...(Node|string)} children
 * @returns {HTMLButtonElement}
 */
function createButton(...children) {
  const button = createNode('button', 'button', ...children);
  button.type = 'button';
  return button;
}

/**
 * Los botones «Anterior» y «Siguiente», con el texto «Página 2 de 5».
 */
export class Pagination {
  #container;
  #text = createNode('p', 'pagination__text');
  #previous = createButton(createPlaceholder('previous'), 'Anterior');
  #next = createButton('Siguiente', createPlaceholder('next'));
  #page = 1;

  /**
   * @param {object} options
   * @param {HTMLElement} options.container Un <nav class="pagination"> vacío, con
   *     aria-label y hidden.
   * @param {(page: number) => void} options.onChange Recibe la página que se pidió. El
   *     foco lo mueve quien la usa.
   */
  constructor({ container, onChange }) {
    this.#container = container;
    this.#previous.addEventListener('click', () => onChange(this.#page - 1));
    this.#next.addEventListener('click', () => onChange(this.#page + 1));
    container.append(this.#previous, this.#text, this.#next);
    renderIcons(container);
  }

  /**
   * Muestra en qué página está la lista. Con una sola, no se ve.
   *
   * @param {import('../api/catalogs.js').ListMeta} meta
   */
  update({ page, per_page: perPage, total }) {
    const pages = Math.ceil(total / perPage);
    this.#page = page;
    this.#text.textContent = `Página ${page} de ${pages}`;
    this.#previous.disabled = page <= 1;
    this.#next.disabled = page >= pages;
    this.#container.hidden = pages <= 1;
  }

  hide() {
    this.#container.hidden = true;
  }
}
