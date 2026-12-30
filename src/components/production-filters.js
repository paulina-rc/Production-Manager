// Filtros de la lista de producciones: los campos, sus valores y las opciones que
// ofrecen. La página decide qué hacer con ellos. Los estilos están en
// src/css/productions.css.
import { listAllPages } from '../api/all-pages.js';
import { listProducts, listSections } from '../api/catalogs.js';
import { ApiError } from '../api/http.js';
import { listPeople } from '../api/productions.js';
import { isCompleteDay } from '../core/dates.js';
import { createNode } from '../core/dom.js';
import { renderIcons } from '../core/icons.js';
import { clearFieldError, createField, showFieldErrors } from './form-fields.js';
import { getErrorMessage, isSessionOver } from './record-list.js';

const OPTIONS_ERROR =
  'No se pudieron cargar todas las opciones de los filtros. La lista sigue funcionando.';

const STATUSES = [
  { value: 'registered', text: 'Registrado' },
  { value: 'edited', text: 'Editado' },
];

const isId = (text) => /^[1-9]\d{0,8}$/.test(text);

// Qué valores sirven en cada filtro, con el nombre que usa la API.
const VALIDATORS = {
  date_from: isCompleteDay,
  date_to: isCompleteDay,
  product_id: isId,
  section_id: isId,
  status: (text) => STATUSES.some(({ value }) => value === text),
  person_id: isId,
};

/** Los nombres de los filtros, que son también los de la dirección. */
export const FILTER_NAMES = Object.keys(VALIDATORS);

/**
 * @typedef {Record<'date_from'|'date_to'|'product_id'|'section_id'|'status'|'person_id', string>}
 *     FilterValues Cada valor como texto; '' si ese filtro no se usa.
 */

/**
 * Lee los filtros de la dirección. Uno inválido queda vacío.
 *
 * @param {URLSearchParams} params
 * @returns {FilterValues}
 */
export function readFilters(params) {
  const entries = FILTER_NAMES.map((name) => {
    const value = params.get(name) ?? '';
    return [name, VALIDATORS[name](value) ? value : ''];
  });
  return Object.fromEntries(entries);
}

/**
 * @param {{is_active: boolean}} item
 * @param {string} text
 * @returns {string}
 */
function markInactive({ is_active: isActive }, text) {
  return isActive ? text : `${text} (inactivo)`;
}

/**
 * @param {import('../api/catalogs.js').Section[]} sections
 * @returns {HTMLOptionElement[]} Con el año, si hay secciones de más de uno.
 */
function createSectionOptions(sections) {
  const hasManyYears = new Set(sections.map((section) => section.school_year)).size > 1;
  return sections.map((section) => {
    const text = hasManyYears ? `${section.name} (${section.school_year})` : section.name;
    return new Option(markInactive(section, text), section.id);
  });
}

// Los select que se llenan con datos de la API.
const SOURCES = [
  {
    name: 'product_id',
    list: listProducts,
    createOptions: (products) =>
      products.map((product) => new Option(markInactive(product, product.name), product.id)),
  },
  { name: 'section_id', list: listSections, createOptions: createSectionOptions },
  {
    name: 'person_id',
    list: listPeople,
    createOptions: (people) =>
      people.map((person) => new Option(markInactive(person, person.full_name), person.id)),
  },
];

/**
 * @param {string} label
 * @param {'input'|'select'} tag
 * @param {object} properties
 * @returns {import('./form-fields.js').FormField}
 */
function createFilter(label, tag, properties) {
  const id = `filters-${properties.name}`;
  return createField(label, tag, { id, required: false, ...properties });
}

/**
 * @param {string} label
 * @param {string} name
 * @returns {import('./form-fields.js').FormField}
 */
function createDateFilter(label, name) {
  // Sin el máximo, el navegador deja escribir años de más de cuatro cifras.
  return createFilter(label, 'input', { name, type: 'date', max: '9999-12-31' });
}

/**
 * @param {string} label
 * @param {string} name
 * @param {string} allText La opción que no filtra.
 * @returns {import('./form-fields.js').FormField}
 */
function createSelectFilter(label, name, allText) {
  const field = createFilter(label, 'select', { name });
  field.control.append(new Option(allText, ''));
  return field;
}

/**
 * @returns {import('./form-fields.js').FormField}
 */
function createStatusFilter() {
  const field = createSelectFilter('Estado', 'status', 'Todos');
  field.control.append(...STATUSES.map(({ value, text }) => new Option(text, value)));
  return field;
}

/**
 * @returns {import('./form-fields.js').FormField}
 */
function createPersonFilter() {
  const field = createSelectFilter('Persona', 'person_id', 'Todas');
  const help = createNode('p', 'field__help', 'Quien registró o procesó');
  help.id = `${field.control.id}-help`;
  field.control.setAttribute('aria-describedby', help.id);
  field.container.append(help);
  return field;
}

/**
 * Cambia las opciones de un select sin perder la elegida. La primera, la que no filtra,
 * se conserva.
 *
 * @param {HTMLSelectElement} select
 * @param {HTMLOptionElement[]} options
 */
function replaceOptions(select, options) {
  const { value } = select;
  select.replaceChildren(select.options[0], ...options);
  select.value = value;
  // El valor de la dirección puede ser de algo que no existe.
  if (select.selectedIndex === -1) select.value = '';
}

/**
 * Los filtros de la lista. Cada cambio se aplica solo.
 */
export class ProductionFilters {
  #fields = [
    createDateFilter('Desde', 'date_from'),
    createDateFilter('Hasta', 'date_to'),
    createSelectFilter('Producto', 'product_id', 'Todos'),
    createSelectFilter('Sección', 'section_id', 'Todas'),
    createStatusFilter(),
    createPersonFilter(),
  ];
  #toggleText = createNode('span', '');
  #toggle;
  #panel;
  #clearButton;
  #optionsError;
  #optionsMessage;
  #retryButton;
  #onChange;
  /** @type {FilterValues} Los aplicados: una fecha a medio escribir no está aquí. */
  #values;
  // Los que faltan por cargar.
  #pendingSources = SOURCES;
  #isLoading = false;

  /**
   * @param {object} options
   * @param {HTMLElement} options.container
   * @param {FilterValues} options.values Los iniciales.
   * @param {(values: FilterValues) => void} options.onChange Se llama con cada cambio,
   *     menos con clear().
   * @param {() => void} options.onClear Se llama al usar «Limpiar».
   */
  constructor({ container, values, onChange, onClear }) {
    this.#values = values;
    this.#onChange = onChange;
    this.#createPanel(onClear);
    this.#createToggle();
    this.#createOptionsError();
    container.append(this.#toggle, this.#optionsError, this.#panel);
    renderIcons(container);

    for (const { control, name } of this.#fields) {
      // Mientras llegan las opciones, el select ya dice que hay algo elegido.
      if (SOURCES.some((source) => source.name === name) && values[name] !== '') {
        control.append(new Option('Cargando…', values[name]));
      }
    }
    this.#writeControls();
    this.#updateCount();
  }

  /** @returns {FilterValues} */
  get values() {
    return this.#values;
  }

  /** @returns {number} Cuántos filtros hay aplicados. */
  get count() {
    return Object.values(this.#values).filter((value) => value !== '').length;
  }

  /**
   * Quita todos los filtros, sin llamar a onChange.
   */
  clear() {
    this.#values = readFilters(new URLSearchParams());
    this.#writeControls();
    this.#fields.forEach(clearFieldError);
    this.#updateCount();
  }

  /**
   * Muestra los errores de validación de la API debajo de cada campo, sin mover el foco:
   * la persona puede seguir escribiendo.
   *
   * @param {unknown} error
   * @returns {boolean} false si el error no es de estos campos.
   */
  showErrors(error) {
    if (!(error instanceof ApiError)) return false;
    this.#fields.forEach(clearFieldError);
    if (!showFieldErrors(this.#fields, error.fields, { moveFocus: false })) return false;
    // Con los filtros plegados, el mensaje no se vería.
    this.#setOpen(true);
    return true;
  }

  /**
   * Pide las opciones que falten. Si algo falla, los demás filtros sirven igual y un
   * aviso ofrece reintentar.
   *
   * @returns {Promise<void>}
   */
  async loadOptions() {
    if (this.#isLoading) return;
    this.#setLoading(true);
    const sources = this.#pendingSources;
    const results = await Promise.allSettled(sources.map(({ list }) => listAllPages(list)));
    this.#setLoading(false);

    this.#pendingSources = sources.filter((source, index) => {
      const { status, value } = results[index];
      if (status === 'fulfilled') {
        replaceOptions(this.#getControl(source.name), source.createOptions(value));
      }
      return status === 'rejected';
    });
    this.#showOptionsError(results.find(({ status }) => status === 'rejected')?.reason);
    // Quita un filtro de algo que no existe.
    this.#apply();
  }

  /**
   * @param {() => void} onClear
   */
  #createPanel(onClear) {
    this.#clearButton = createNode('button', 'button', 'Limpiar');
    this.#clearButton.type = 'button';
    this.#clearButton.addEventListener('click', onClear);

    const containers = this.#fields.map(({ container }) => container);
    const fields = createNode('div', 'production-filters__fields', ...containers);
    fields.addEventListener('input', () => this.#apply());
    fields.addEventListener('focusout', (event) => this.#finishEditing(event.target));

    this.#panel = createNode('div', 'production-filters__panel', fields, this.#clearButton);
    this.#panel.id = 'filters-panel';
    this.#panel.setAttribute('role', 'group');
    this.#panel.setAttribute('aria-label', 'Filtros');
  }

  #createToggle() {
    const icon = document.createElement('span');
    icon.dataset.icon = 'filters';
    this.#toggle = createNode('button', 'button production-filters__toggle', icon);
    this.#toggle.append(this.#toggleText);
    this.#toggle.type = 'button';
    this.#toggle.setAttribute('aria-controls', this.#panel.id);
    this.#toggle.addEventListener('click', () => {
      this.#setOpen(this.#toggle.getAttribute('aria-expanded') !== 'true');
    });
    this.#setOpen(false);
  }

  #createOptionsError() {
    this.#optionsMessage = createNode('p', 'message message--error');
    this.#optionsMessage.setAttribute('role', 'alert');
    this.#retryButton = createNode('button', 'button', 'Reintentar');
    this.#retryButton.type = 'button';
    this.#retryButton.addEventListener('click', () => this.loadOptions());
    this.#optionsError = createNode(
      'div',
      'production-filters__error',
      this.#optionsMessage,
      this.#retryButton
    );
    this.#optionsError.hidden = true;
  }

  /**
   * Solo cambia algo en celular: en pantallas más anchas los filtros siempre se ven.
   *
   * @param {boolean} isOpen
   */
  #setOpen(isOpen) {
    this.#toggle.setAttribute('aria-expanded', String(isOpen));
    this.#panel.classList.toggle('production-filters__panel--open', isOpen);
  }

  /**
   * @param {string} name
   * @returns {HTMLInputElement|HTMLSelectElement}
   */
  #getControl(name) {
    return this.#fields.find((field) => field.name === name).control;
  }

  #writeControls() {
    for (const { name, control } of this.#fields) control.value = this.#values[name];
  }

  /**
   * @param {HTMLInputElement|HTMLSelectElement} control
   * @returns {string|null} null si es una fecha a medio escribir.
   */
  #readControl({ type, value, validity }) {
    if (type !== 'date') return value;
    // Si falta una parte, el valor llega vacío, igual que si no hubiera nada escrito.
    if (validity.badInput) return null;
    return value === '' || isCompleteDay(value) ? value : null;
  }

  /**
   * Aplica lo que dicen los campos, si cambió algo.
   */
  #apply() {
    const entries = this.#fields.map(({ name, control }) => [
      name,
      this.#readControl(control) ?? this.#values[name],
    ]);
    const values = Object.fromEntries(entries);
    if (FILTER_NAMES.every((name) => values[name] === this.#values[name])) return;

    this.#values = values;
    this.#fields.forEach(clearFieldError);
    this.#updateCount();
    this.#onChange(values);
  }

  /**
   * Al salir de un campo, una fecha a medio escribir vuelve a la aplicada: así el campo
   * dice siempre lo que muestra la lista.
   *
   * @param {HTMLInputElement|HTMLSelectElement} control
   */
  #finishEditing(control) {
    // El navegador no avisa si se borra lo que quedaba de una fecha incompleta.
    this.#apply();
    if (this.#readControl(control) === null) control.value = this.#values[control.name];
  }

  #updateCount() {
    const { count } = this;
    this.#toggleText.textContent = count === 0 ? 'Filtros' : `Filtros (${count})`;
    this.#clearButton.disabled = count === 0;
  }

  /**
   * El botón de reintentar no se desactiva: perdería el foco.
   *
   * @param {boolean} isLoading
   */
  #setLoading(isLoading) {
    this.#isLoading = isLoading;
    this.#retryButton.setAttribute('aria-disabled', String(isLoading));
    this.#retryButton.setAttribute('aria-busy', String(isLoading));
  }

  /**
   * @param {unknown} error undefined si cargó todo.
   */
  #showOptionsError(error) {
    if (error === undefined) {
      const hadFocus = document.activeElement === this.#retryButton;
      this.#optionsError.hidden = true;
      if (hadFocus) this.#focusFirst();
      return;
    }
    if (isSessionOver(error)) return;

    // Deja en la consola un error que no sea de la API.
    getErrorMessage(error, OPTIONS_ERROR);
    this.#optionsMessage.textContent = OPTIONS_ERROR;
    this.#optionsError.hidden = false;
    for (const { name } of this.#pendingSources) {
      const pending = this.#getControl(name).options[1];
      if (pending) pending.textContent = 'No se pudo cargar';
    }
  }

  /**
   * El aviso se quitó con el foco adentro: pasa a lo que sigue a la vista.
   */
  #focusFirst() {
    const isFolded = this.#toggle.offsetParent !== null;
    (isFolded ? this.#toggle : this.#fields[0].control).focus();
  }
}
