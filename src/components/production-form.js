// Formulario de una producción, para registrar y para editar: arma los campos, pide
// las secciones del año de la fecha y muestra los errores. La página dice cómo se
// guarda y qué pasa después.
import { listAllPages } from '../api/all-pages.js';
import { listSections } from '../api/catalogs.js';
import { ApiError } from '../api/http.js';
import { FIRST_YEAR } from '../core/dates.js';
import { createNode } from '../core/dom.js';
import { paths } from '../core/paths.js';
import { formatQuantity } from '../core/quantity.js';
import { createDateChoice } from './date-choice.js';
import { clearFieldError, createField, showFieldErrors } from './form-fields.js';
import { getErrorMessage, isSessionOver } from './record-list.js';

const RAW_MATERIALS_HELP = 'No escriba nombres de estudiantes ni de otras personas.';
const SECTIONS_ERROR = 'No se pudieron cargar las secciones. Intente de nuevo.';
const OLD_YEAR_HELP = `No hay secciones anteriores a ${FIRST_YEAR}. Elija otra fecha.`;

/** @typedef {import('../api/productions.js').Production} Production */
/** @typedef {import('../api/productions.js').ProductionData} ProductionData */
/** @typedef {import('./form-fields.js').FormField} FormField */

/**
 * Cambia la coma de los decimales por el punto que usa la API. Lo que no es un número
 * con una sola coma queda como está: así la API responde el error, en vez de guardar
 * otra cantidad.
 *
 * @param {string} text
 * @returns {string}
 */
function normalizeQuantity(text) {
  return text.trim().replace(/^(-?\d+),(\d+)$/, '$1.$2');
}

/**
 * El id va con su propio inicio, para no repetir el de un diálogo que se abra encima.
 *
 * @param {string} label
 * @param {'input'|'select'|'textarea'} tag
 * @param {{name: string}} properties
 * @returns {FormField}
 */
function createFormField(label, tag, properties) {
  return createField(label, tag, { id: `production-${properties.name}`, ...properties });
}

/**
 * Agrega un texto debajo del campo y lo une a él para el lector de pantalla.
 *
 * @param {FormField} field
 * @param {...(Node|string)} content
 * @returns {HTMLElement}
 */
function addHelp({ container, control }, ...content) {
  const help = createNode('p', 'field__help', ...content);
  help.id = `${control.id}-help`;
  control.setAttribute('aria-describedby', help.id);
  container.append(help);
  return help;
}

/**
 * Elige una opción por su id.
 *
 * @param {HTMLSelectElement} select
 * @param {number|string} id
 * @returns {boolean} false si no está entre las opciones: queda la vacía.
 */
function selectOption(select, id) {
  const value = String(id);
  const isOption = [...select.options].some((option) => option.value === value);
  select.value = isOption ? value : '';
  return isOption;
}

/**
 * @param {HTMLSelectElement} select
 * @returns {number|''} '' si no se eligió nada; la API responde su mensaje.
 */
function readId(select) {
  return select.value === '' ? '' : Number(select.value);
}

/**
 * Dice que no hay nada que elegir y qué puede hacer la persona.
 *
 * @param {object} options
 * @param {string} options.text
 * @param {string} options.linkText Página donde Admin lo agrega.
 * @param {string} options.href
 * @param {boolean} options.isAdmin
 * @returns {(Node|string)[]}
 */
function createEmptyHelp({ text, linkText, href, isAdmin }) {
  if (!isAdmin) return [`${text} Hable con un administrador para que lo resuelva.`];

  const link = createNode('a', '', linkText);
  link.href = href;
  return [`${text} Puede resolverlo en `, link, '.'];
}

/**
 * El campo de la sección. Ofrece las activas de un año y las pide cada vez que cambia.
 */
class SectionField {
  /** @type {FormField} */
  field = createFormField('Sección', 'select', { name: 'section_id' });
  #isAdmin;
  /** @type {Production['section']|undefined} */
  #initial;
  #year = '';
  // La que se elige al llegar la lista, si está en ella.
  #wantedId = '';
  // El pedido más nuevo: la respuesta de uno anterior se descarta.
  #lastRequest = 0;
  #loading = Promise.resolve();
  #help = addHelp(this.field);
  #retryButton = createNode('button', 'button production-form__retry', 'Reintentar');

  /**
   * @param {object} options
   * @param {boolean} options.isAdmin
   * @param {Production['section']} [options.initial] La que ya tiene el registro: se
   *     ofrece aunque esté inactiva.
   */
  constructor({ isAdmin, initial }) {
    this.#isAdmin = isAdmin;
    this.#initial = initial;
    this.#wantedId = initial?.id ?? '';
    this.#help.setAttribute('role', 'status');
    this.#retryButton.type = 'button';
    this.#retryButton.hidden = true;
    this.field.container.append(this.#retryButton);

    this.field.control.addEventListener('change', () => {
      this.#wantedId = this.field.control.value;
    });
    this.#retryButton.addEventListener('click', () => {
      // El botón se oculta: sin esto, el foco se perdería.
      this.field.control.focus();
      this.#loading = this.#load();
    });
  }

  /**
   * Cambia el año de las secciones. Con el mismo no hace nada.
   *
   * @param {string} year
   */
  setYear(year) {
    if (year === this.#year) return;
    this.#year = year;
    this.#loading = this.#load();
  }

  /**
   * Elige una sección, después de esperar la lista si todavía no llega.
   *
   * @param {number} id
   * @returns {Promise<boolean>} false si no se puede elegir: el campo queda vacío.
   */
  async select(id) {
    let loading;
    // Mientras se espera, la fecha puede cambiar y empezar otro pedido.
    do {
      loading = this.#loading;
      await loading;
    } while (loading !== this.#loading);

    const isSelected = selectOption(this.field.control, id);
    this.#wantedId = this.field.control.value;
    return isSelected;
  }

  /**
   * @returns {Promise<void>} No falla: el error queda a la vista, con «Reintentar».
   */
  async #load() {
    const request = ++this.#lastRequest;
    const isOld = () => request !== this.#lastRequest;
    const year = this.#year;
    // El error que tenía era de la lista anterior.
    clearFieldError(this.field);
    this.#help.replaceChildren();
    this.#retryButton.hidden = true;
    if (Number(year) < FIRST_YEAR) {
      this.#showOptions('Elija una sección', []);
      this.#help.textContent = OLD_YEAR_HELP;
      return;
    }
    // La que ya tiene el registro se puede conservar sin esperar la lista, o sin ella.
    const kept = this.#hasInitialYear() ? [this.#initial] : [];
    this.#showSelectable('Cargando las secciones…', kept);

    try {
      const sections = await listAllPages(listSections, { school_year: year, is_active: true });
      if (!isOld()) this.#showSections(sections);
    } catch (error) {
      if (isOld() || isSessionOver(error)) return;
      this.#showSelectable('Elija una sección', kept);
      this.#help.textContent = getErrorMessage(error, SECTIONS_ERROR);
      this.#retryButton.hidden = false;
    }
  }

  /**
   * @returns {boolean} true si la sección que ya tiene el registro es del año elegido.
   */
  #hasInitialYear() {
    return String(this.#initial?.school_year) === this.#year;
  }

  /**
   * @param {string} emptyText
   * @param {{id: number, name: string}[]} sections
   */
  #showSelectable(emptyText, sections) {
    this.#showOptions(
      emptyText,
      sections.map(({ id, name }) => new Option(name, id))
    );
    selectOption(this.field.control, this.#wantedId);
  }

  /**
   * @param {import('../api/catalogs.js').Section[]} sections
   */
  #showSections(sections) {
    const options = sections.map(({ id, name }) => new Option(name, id));
    const initial = this.#initial;
    const isMissing = this.#hasInitialYear() && !sections.some(({ id }) => id === initial.id);
    if (isMissing) options.push(new Option(`${initial.name} (inactiva)`, initial.id));

    this.#showOptions('Elija una sección', options);
    selectOption(this.field.control, this.#wantedId);
    if (options.length > 0) return;

    const help = createEmptyHelp({
      text: `No hay secciones activas de ${this.#year}.`,
      linkText: 'Secciones',
      href: `${paths.sections()}?year=${this.#year}`,
      isAdmin: this.#isAdmin,
    });
    this.#help.replaceChildren(...help);
  }

  /**
   * @param {string} emptyText Texto de la opción vacía.
   * @param {HTMLOptionElement[]} options
   */
  #showOptions(emptyText, options) {
    this.field.control.replaceChildren(new Option(emptyText, ''), ...options);
  }
}

/**
 * El formulario. La página agrega element donde va.
 */
export class ProductionForm {
  /** @type {HTMLFormElement} */
  element;
  #products;
  #initial;
  #submitText;
  #busyText;
  #errorText;
  #save;
  #onSaved;
  #onCancel;

  #product;
  #quantity;
  #unit = createNode('span', 'production-form__unit');
  #date;
  #section;
  #person;
  #rawMaterials;
  /** @type {FormField[]} En el orden en que se ven. */
  #fields;
  #formError = createNode('p', 'message message--error');
  #submitButton;
  /** @type {HTMLButtonElement|null} */
  #cancelButton = null;

  /**
   * @param {object} options
   * @param {import('../api/auth.js').User} options.user Quien tiene la sesión.
   * @param {import('../api/catalogs.js').Product[]} options.products Los activos.
   * @param {import('../api/productions.js').Person[]} options.people Las activas.
   * @param {Production} [options.production] Valores iniciales, al editar. Conserva su
   *     producto, su sección y su persona aunque estén inactivos.
   * @param {string} options.submitText Botón que guarda, como «Guardar».
   * @param {string} options.busyText El mismo botón mientras responde la API.
   * @param {string} options.errorText Mensaje si algo falla sin respuesta de la API.
   * @param {(data: ProductionData) => Promise<Production|null>} options.save Hace el
   *     pedido. Puede dar null si no había nada que guardar.
   * @param {(production: Production|null) => void} options.onSaved Recibe lo que dio
   *     save.
   * @param {(button: HTMLButtonElement) => void} [options.onCancel] Con ella hay un
   *     botón «Cancelar», que la llama. Recibe ese botón, por si abre un diálogo.
   */
  constructor({
    user,
    products,
    people,
    production,
    submitText,
    busyText,
    errorText,
    save,
    onSaved,
    onCancel,
  }) {
    this.#products = products;
    this.#initial = production;
    this.#submitText = submitText;
    this.#busyText = busyText;
    this.#errorText = errorText;
    this.#save = save;
    this.#onSaved = onSaved;
    this.#onCancel = onCancel;

    const isAdmin = user.role === 'admin';
    this.#product = this.#createProductField(isAdmin);
    this.#quantity = this.#createQuantityField();
    this.#date = createDateChoice({
      label: 'Fecha',
      name: 'production_date',
      id: 'production-production_date',
      value: production?.production_date,
      onChange: () => this.#handleDateChange(),
    });
    this.#section = new SectionField({ isAdmin, initial: production?.section });
    this.#person = this.#createPersonField(user, people);
    this.#rawMaterials = this.#createRawMaterialsField();
    this.#fields = [
      this.#product,
      this.#quantity,
      this.#date,
      this.#section.field,
      this.#person,
      this.#rawMaterials,
    ];

    this.element = this.#createForm();
    this.#updateUnit();
    this.#handleDateChange();
  }

  /**
   * Copia los datos de otra producción, menos la fecha. Lo que ya no se puede elegir
   * queda vacío, y también la cantidad si el producto cambió de unidad: el mismo
   * número diría otra cosa.
   *
   * @param {Production} production
   * @returns {Promise<string[]>} Etiquetas de los campos que quedaron vacíos.
   */
  async fill(production) {
    this.#clearErrors();
    const hasProduct = selectOption(this.#product.control, production.product.id);
    this.#updateUnit();
    const hasQuantity = !hasProduct || this.#getUnit().id === production.unit.id;
    this.#quantity.control.value = hasQuantity ? formatQuantity(production.quantity) : '';
    const hasPerson = selectOption(this.#person.control, production.processed_by.id);
    this.#rawMaterials.control.value = production.raw_materials;
    const hasSection = await this.#section.select(production.section.id);

    return [
      [this.#product, hasProduct],
      [this.#quantity, hasQuantity],
      [this.#section.field, hasSection],
      [this.#person, hasPerson],
    ]
      .filter(([, isFilled]) => !isFilled)
      .map(([field]) => field.container.querySelector('label').textContent);
  }

  /**
   * Prepara el formulario para registrar otra: borra lo que cambia cada vez y conserva
   * lo demás.
   */
  clearForNext() {
    this.#quantity.control.value = '';
    this.#rawMaterials.control.value = '';
  }

  /**
   * Lleva el foco al primer campo. El formulario ya debe estar a la vista.
   */
  focusFirst() {
    this.#fields[0].control.focus();
  }

  focusQuantity() {
    this.#quantity.control.focus();
  }

  /**
   * @param {boolean} isAdmin
   * @returns {FormField}
   */
  #createProductField(isAdmin) {
    const field = createFormField('Producto', 'select', { name: 'product_id' });
    const options = this.#products.map(({ id, name }) => new Option(name, id));
    const initial = this.#initial?.product;
    if (initial && !this.#products.some(({ id }) => id === initial.id)) {
      options.push(new Option(`${initial.name} (inactivo)`, initial.id));
    }
    field.control.append(new Option('Elija un producto', ''), ...options);
    selectOption(field.control, initial?.id ?? '');
    field.control.addEventListener('change', () => this.#updateUnit());

    if (options.length === 0) {
      const text = 'No hay productos activos.';
      const href = paths.products();
      addHelp(field, ...createEmptyHelp({ text, linkText: 'Productos', href, isAdmin }));
    }
    return field;
  }

  /**
   * @returns {FormField}
   */
  #createQuantityField() {
    const field = createFormField('Cantidad', 'input', {
      name: 'quantity',
      type: 'text',
      value: formatQuantity(this.#initial?.quantity ?? ''),
    });
    this.#unit.id = `${field.control.id}-unit`;
    field.control.setAttribute('aria-describedby', this.#unit.id);
    const box = createNode('div', 'production-form__quantity');
    field.control.replaceWith(box);
    box.append(field.control, this.#unit);
    return field;
  }

  /**
   * @param {import('../api/auth.js').User} user
   * @param {import('../api/productions.js').Person[]} people
   * @returns {FormField}
   */
  #createPersonField(user, people) {
    const field = createFormField('Quién la procesó', 'select', { name: 'processed_by' });
    const options = people.map((person) => new Option(person.full_name, person.id));
    const initial = this.#initial?.processed_by;
    if (initial && !people.some(({ id }) => id === initial.id)) {
      options.push(new Option(`${initial.full_name} (cuenta inactiva)`, initial.id));
    }
    field.control.append(new Option('Elija una persona', ''), ...options);
    selectOption(field.control, initial?.id ?? user.id);
    return field;
  }

  /**
   * @returns {FormField}
   */
  #createRawMaterialsField() {
    const field = createFormField('Materia prima utilizada', 'textarea', {
      name: 'raw_materials',
      value: this.#initial?.raw_materials ?? '',
    });
    addHelp(field, RAW_MATERIALS_HELP);
    return field;
  }

  /**
   * @returns {HTMLFormElement}
   */
  #createForm() {
    this.#formError.setAttribute('role', 'alert');
    this.#formError.hidden = true;
    const containers = this.#fields.map((field) => field.container);
    const form = createNode(
      'form',
      'production-form',
      ...containers,
      this.#formError,
      this.#createButtons()
    );
    // Los mensajes los da la API, no el navegador.
    form.noValidate = true;
    form.addEventListener('submit', (event) => this.#handleSubmit(event));
    for (const field of this.#fields) {
      field.container.addEventListener('input', () => clearFieldError(field));
    }
    return form;
  }

  /**
   * @returns {HTMLElement}
   */
  #createButtons() {
    this.#submitButton = createNode('button', 'button button--primary', this.#submitText);
    this.#submitButton.type = 'submit';
    const buttons = createNode('div', 'production-form__buttons', this.#submitButton);
    if (!this.#onCancel) return buttons;

    this.#cancelButton = createNode('button', 'button', 'Cancelar');
    this.#cancelButton.type = 'button';
    this.#cancelButton.addEventListener('click', () => this.#onCancel(this.#cancelButton));
    buttons.append(this.#cancelButton);
    return buttons;
  }

  /**
   * Al editar, el producto que ya tenía el registro conserva la unidad con la que se
   * registró, aunque ahora use otra.
   *
   * @returns {Production['unit']|undefined} undefined si no hay un producto elegido.
   */
  #getUnit() {
    const productId = readId(this.#product.control);
    if (this.#initial?.product.id === productId) return this.#initial.unit;
    return this.#products.find(({ id }) => id === productId)?.unit;
  }

  #updateUnit() {
    const unit = this.#getUnit();
    this.#unit.textContent = unit?.symbol ?? '';
    this.#quantity.control.inputMode = unit?.allows_decimals === false ? 'numeric' : 'decimal';
    // Un error como el de los decimales era por la unidad anterior.
    clearFieldError(this.#quantity);
  }

  #handleDateChange() {
    clearFieldError(this.#date);
    const year = this.#date.getValue().slice(0, 4);
    // Mientras se escribe el año, el campo da 0002, 0020 y 0202 antes de 2026.
    if (/^[1-9]/.test(year)) this.#section.setYear(year);
  }

  /**
   * @returns {ProductionData} Lo que dice el formulario en este momento.
   */
  readData() {
    return {
      production_date: this.#date.getValue(),
      product_id: readId(this.#product.control),
      section_id: readId(this.#section.field.control),
      quantity: normalizeQuantity(this.#quantity.control.value),
      raw_materials: this.#rawMaterials.control.value.trim(),
      processed_by: readId(this.#person.control),
    };
  }

  /**
   * @param {SubmitEvent} event
   */
  async #handleSubmit(event) {
    event.preventDefault();
    if (this.#submitButton.disabled) return;

    this.#clearErrors();
    this.#setBusy(true);
    let saved;
    try {
      saved = await this.#save(this.readData());
    } catch (error) {
      this.#setBusy(false);
      if (!isSessionOver(error)) this.#showError(error);
      return;
    }

    this.#setBusy(false);
    this.#onSaved(saved);
  }

  #clearErrors() {
    this.#formError.hidden = true;
    this.#formError.textContent = '';
    this.#fields.forEach(clearFieldError);
  }

  /**
   * @param {boolean} isBusy
   */
  #setBusy(isBusy) {
    this.#submitButton.disabled = isBusy;
    this.#submitButton.setAttribute('aria-busy', String(isBusy));
    this.#submitButton.textContent = isBusy ? this.#busyText : this.#submitText;
    // Con el pedido en camino, cancelar no evitaría que se guarde.
    if (this.#cancelButton) this.#cancelButton.disabled = isBusy;
  }

  /**
   * @param {unknown} error
   */
  #showError(error) {
    if (error instanceof ApiError && showFieldErrors(this.#fields, error.fields)) return;

    this.#formError.hidden = false;
    this.#formError.textContent = getErrorMessage(error, this.#errorText);
    // Al desactivarlo perdió el foco.
    this.#submitButton.focus();
  }
}
