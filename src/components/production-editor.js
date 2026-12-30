// Edición de una producción: pide lo que ofrece el formulario, lo muestra con los datos
// del registro y guarda solo lo que cambió. La página decide qué se ve antes y después.
import { listAllPages } from '../api/all-pages.js';
import { listProducts } from '../api/catalogs.js';
import { listPeople, updateProduction } from '../api/productions.js';
import { isSameQuantity } from '../core/quantity.js';
import { ProductionForm } from './production-form.js';

/** @typedef {import('../api/productions.js').Production} Production */
/** @typedef {import('../api/productions.js').ProductionData} ProductionData */

/**
 * @param {Production} production
 * @returns {ProductionData} Los mismos datos, con la forma en que los da el formulario.
 */
function toFormData(production) {
  return {
    production_date: production.production_date,
    product_id: production.product.id,
    section_id: production.section.id,
    quantity: production.quantity,
    // El textarea cambia así los saltos de línea: sin esto, parecería un cambio.
    raw_materials: production.raw_materials.replace(/\r\n?/g, '\n').trim(),
    processed_by: production.processed_by.id,
  };
}

/**
 * @param {Production} production
 * @param {ProductionData} data Lo que dice el formulario.
 * @returns {Partial<ProductionData>} Solo los campos que cambiaron.
 */
function getChanges(production, data) {
  const saved = toFormData(production);
  const isSame = (name) =>
    name === 'quantity' ? isSameQuantity(data[name], saved[name]) : data[name] === saved[name];
  return Object.fromEntries(Object.entries(data).filter(([name]) => !isSame(name)));
}

/**
 * El editor. Su contenedor queda vacío mientras no hay una edición abierta.
 */
export class ProductionEditor {
  #container;
  #user;
  #onSaved;
  #onClose;

  /**
   * @param {object} options
   * @param {HTMLElement} options.container Donde va el formulario.
   * @param {import('../api/auth.js').User} options.user Quien tiene la sesión.
   * @param {(production: Production) => void} options.onSaved Recibe la producción ya
   *     cambiada.
   * @param {() => void} options.onClose Se llama si se canceló o no cambió nada.
   */
  constructor({ container, user, onSaved, onClose }) {
    this.#container = container;
    this.#user = user;
    this.#onSaved = onSaved;
    this.#onClose = onClose;
  }

  /**
   * Pide los productos y las personas activas, y arma el formulario. Las secciones las
   * pide el formulario, según la fecha.
   *
   * @param {Production} production
   * @returns {Promise<ProductionForm>} Ya agregado al contenedor.
   * @throws {import('../api/http.js').ApiError} Si algo no se pudo cargar.
   */
  async open(production) {
    const [products, people] = await Promise.all([
      listAllPages(listProducts, { is_active: true }),
      listAllPages(listPeople, { is_active: true }),
    ]);
    const form = this.#createForm(production, products, people);
    this.#container.replaceChildren(form.element);
    return form;
  }

  /**
   * @param {Production} production
   * @param {import('../api/catalogs.js').Product[]} products
   * @param {import('../api/productions.js').Person[]} people
   * @returns {ProductionForm}
   */
  #createForm(production, products, people) {
    return new ProductionForm({
      user: this.#user,
      products,
      people,
      production,
      submitText: 'Guardar cambios',
      busyText: 'Guardando…',
      errorText: 'No se pudieron guardar los cambios. Intente de nuevo.',
      async save(data) {
        const changes = getChanges(production, data);
        const hasChanges = Object.keys(changes).length > 0;
        return hasChanges ? updateProduction(production.id, changes) : null;
      },
      onSaved: (saved) => {
        this.#container.replaceChildren();
        if (saved === null) this.#onClose();
        else this.#onSaved(saved);
      },
      onCancel: () => {
        this.#container.replaceChildren();
        this.#onClose();
      },
    });
  }
}
