// Edición de una producción: pide lo que ofrece el formulario, lo muestra con los datos
// del registro y guarda solo lo que cambió. Si la persona se va con cambios sin guardar,
// antes pregunta. La página decide qué se ve antes y después.
import { listAllPages } from '../api/all-pages.js';
import { listProducts } from '../api/catalogs.js';
import { listPeople, updateProduction } from '../api/productions.js';
import { isSameQuantity } from '../core/quantity.js';
import { openConfirmDialog } from './confirm-dialog.js';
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
 * @param {MouseEvent} event
 * @returns {HTMLAnchorElement|HTMLButtonElement|null} El enlace o el botón de cerrar
 *     sesión que saca de la página. null si el clic no sale, o si abre otra pestaña: ahí
 *     la edición sigue abierta.
 */
function findExit({ target, button, ctrlKey, metaKey, shiftKey }) {
  if (button !== 0 || ctrlKey || metaKey || shiftKey) return null;
  return target.closest('a[href], button[data-logout]');
}

/**
 * Cierra el panel «Más», si la salida está en él: taparía el diálogo.
 *
 * @param {HTMLElement} exit
 * @returns {HTMLElement} Lo que recibe el foco si la persona se queda.
 */
function closeMobileSheet(exit) {
  if (!exit.closest('#mobile-sheet')) return exit;
  const moreButton = document.querySelector('[aria-controls="mobile-sheet"]');
  moreButton.click();
  return moreButton;
}

/**
 * Hace que el navegador pregunte antes de recargar, cerrar la pestaña o volver atrás.
 *
 * @param {BeforeUnloadEvent} event
 */
function warnBeforeUnload(event) {
  event.preventDefault();
}

/**
 * El editor. Su contenedor queda vacío mientras no hay una edición abierta.
 */
export class ProductionEditor {
  #container;
  #user;
  #onSaved;
  #onClose;
  /** @type {Production|null} La que se edita; null si no hay una edición abierta. */
  #production = null;
  /** @type {ProductionForm|null} */
  #form = null;
  #isSaving = false;
  // Con true, la página ya se va y nada la debe detener.
  #isLeaving = false;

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

    // En la captura: antes que el enlace, que logout.js y que la guardia de la página.
    document.addEventListener('click', (event) => this.#handleClick(event), true);
    window.addEventListener('api:unauthorized', () => this.#leave(), true);
    // Si se vuelve a esta página, la guardia la recarga sin preguntar.
    window.addEventListener('pagehide', () => this.#leave());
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
    this.#production = production;
    this.#form = form;
    // El clic es por los botones del día, que no son campos.
    for (const type of ['input', 'change', 'click']) {
      form.element.addEventListener(type, () => this.#updateWarning());
    }
    this.#container.replaceChildren(form.element);
    return form;
  }

  #close() {
    this.#production = null;
    this.#form = null;
    this.#container.replaceChildren();
    this.#updateWarning();
  }

  /**
   * @returns {boolean}
   */
  #hasChanges() {
    if (this.#form === null) return false;
    return Object.keys(getChanges(this.#production, this.#form.readData())).length > 0;
  }

  /**
   * Activa el aviso del navegador solo mientras haya cambios.
   */
  #updateWarning() {
    if (this.#hasChanges() && !this.#isLeaving) {
      window.addEventListener('beforeunload', warnBeforeUnload);
    } else {
      window.removeEventListener('beforeunload', warnBeforeUnload);
    }
  }

  #leave() {
    this.#isLeaving = true;
    this.#updateWarning();
  }

  /**
   * Si hay cambios sin guardar, pregunta si se descartan.
   *
   * @param {HTMLElement} opener Recibe el foco al cerrar el diálogo.
   * @returns {Promise<boolean>} true si se puede seguir.
   */
  async #confirmDiscard(opener) {
    if (!this.#hasChanges()) return true;

    const isDiscarded = await openConfirmDialog({
      title: 'Hay cambios sin guardar',
      warning: `Si continúa, se pierde lo que cambió en la producción ${this.#production.code}.`,
      confirmText: 'Descartar',
      busyText: 'Descartar',
      opener,
      onConfirm: async () => true,
    });
    return isDiscarded !== null;
  }

  /**
   * @param {HTMLElement} opener
   * @returns {Promise<boolean>} false si la persona decidió seguir editando.
   */
  async #cancel(opener) {
    if (!(await this.#confirmDiscard(opener))) return false;
    this.#close();
    this.#onClose();
    return true;
  }

  /**
   * Detiene un clic que sale de la página con cambios sin guardar. Si la persona los
   * descarta, sigue a donde iba.
   *
   * @param {MouseEvent} event
   */
  async #handleClick(event) {
    const exit = findExit(event);
    if (exit === null || !this.#hasChanges()) return;

    event.preventDefault();
    event.stopImmediatePropagation();
    // Con el pedido en camino, descartar no evitaría que se guarde.
    if (this.#isSaving) return;

    if (!(await this.#cancel(closeMobileSheet(exit)))) return;
    if (exit.matches('a')) location.assign(exit.href);
    else exit.click();
  }

  /**
   * @param {Production} production
   * @param {ProductionData} data
   * @returns {Promise<Production|null>} null si no cambió nada: no hace el pedido.
   */
  async #save(production, data) {
    const changes = getChanges(production, data);
    if (Object.keys(changes).length === 0) return null;

    this.#isSaving = true;
    try {
      return await updateProduction(production.id, changes);
    } finally {
      this.#isSaving = false;
    }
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
      save: (data) => this.#save(production, data),
      onSaved: (saved) => {
        this.#close();
        if (saved === null) this.#onClose();
        else this.#onSaved(saved);
      },
      onCancel: (button) => this.#cancel(button),
    });
  }
}
