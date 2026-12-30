// Las últimas producciones de la persona, para repetir una: cada una es un botón. La
// página decide qué hacer con la elegida.
import { ApiError } from '../api/http.js';
import { listProductions } from '../api/productions.js';
import { createNode } from '../core/dom.js';
import { formatQuantity } from './production-form.js';

const SHOWN = 4;

/** @typedef {import('../api/productions.js').Production} Production */

/**
 * La sección de la página con las producciones recientes. Empieza oculta y solo
 * aparece si hay alguna.
 */
export class RecentProductions {
  #section;
  #list;
  #personId;
  #onSelect;
  // El pedido más nuevo: la respuesta de uno anterior se descarta.
  #lastRequest = 0;

  /**
   * @param {object} options
   * @param {HTMLElement} options.section Lleva hidden.
   * @param {HTMLElement} options.list La lista de adentro, un <ul>.
   * @param {number} options.personId
   * @param {(production: Production) => void} options.onSelect
   */
  constructor({ section, list, personId, onSelect }) {
    this.#section = section;
    this.#list = list;
    this.#personId = personId;
    this.#onSelect = onSelect;
  }

  /**
   * Pide las últimas y las muestra. Si falla, queda lo que había: es solo un atajo, y
   * el formulario sirve sin él.
   *
   * @returns {Promise<void>}
   */
  async load() {
    const request = ++this.#lastRequest;
    try {
      const { data } = await listProductions({ person_id: this.#personId, per_page: SHOWN });
      if (request !== this.#lastRequest) return;
      this.#list.replaceChildren(...data.map((production) => this.#createItem(production)));
      this.#section.hidden = data.length === 0;
    } catch (error) {
      if (!(error instanceof ApiError)) console.error(error);
    }
  }

  /**
   * Desactiva los botones mientras se guarda: cambiarían lo que se acaba de enviar.
   *
   * @param {boolean} isBusy
   */
  setBusy(isBusy) {
    for (const button of this.#list.querySelectorAll('button')) button.disabled = isBusy;
  }

  /**
   * @param {Production} production
   * @returns {HTMLElement}
   */
  #createItem(production) {
    const { product, section, quantity, unit } = production;
    const detail = `Sección ${section.name} · ${formatQuantity(quantity)} ${unit.symbol}`;
    const button = createNode(
      'button',
      'recent-productions__button',
      createNode('span', 'recent-productions__product', product.name),
      ' ',
      createNode('span', 'recent-productions__detail', detail)
    );
    button.type = 'button';
    button.addEventListener('click', () => this.#onSelect(production));
    return createNode('li', '', button);
  }
}
