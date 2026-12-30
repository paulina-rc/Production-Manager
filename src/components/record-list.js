// Lista de una página, en tabla y en tarjetas: la carga, la muestra y hace las
// acciones de cada elemento. Cada página aporta su vista: los datos, los textos,
// las columnas y las acciones.
//
// Los elementos con id que empieza en list- están en el HTML de la página; los
// estilos, en src/css/record-list.css.
import { ApiError } from '../api/http.js';
import { createNode } from '../core/dom.js';
import { renderIcons } from '../core/icons.js';

// El máximo que da la API en un pedido. Es lo que se pide si la vista no tiene páginas.
const PER_PAGE = 100;

// Distingue el botón del nombre de los de las acciones.
const OPEN_KEY = 'open';

/**
 * Lo que muestra la lista. Una página puede tener varias y cambiar de una a otra.
 *
 * @template T
 * @typedef {object} ListView
 * @property {string} caption Qué contiene la lista, para el lector de pantalla.
 * @property {string[]} columns Encabezados: el del nombre, que va primero, y los de
 *     createCells. El de las acciones se agrega solo.
 * @property {string} loadingText
 * @property {string|(() => string)} emptyText Con una función, puede cambiar en cada
 *     carga, como cuando hay filtros.
 * @property {string} errorText Si no se pudo cargar y la API no respondió por qué.
 * @property {(shown: number, total: number) => string} [getNoticeText] Aviso de que
 *     hay más de las que se muestran. No lo usa una vista con perPage.
 * @property {number} [perPage] Cuántos pedir, hasta 100. Con él, la vista tiene páginas:
 *     no hay aviso de que faltan elementos, y si la carga falla se quita lo anterior,
 *     que ya no corresponde a lo que se pidió.
 * @property {(perPage: number) => Promise<{data: T[], meta: ListMeta}>} load
 * @property {(meta: ListMeta) => void} [onLoad] Recibe el meta de cada carga que se
 *     muestra.
 * @property {(error: unknown) => boolean} [onLoadError] Se llama si la carga falla. Da
 *     true si la página ya mostró el error, y la lista no lo repite.
 * @property {(item: T) => string} getName
 * @property {(item: T) => HTMLElement[]} createCells Celdas <td> que siguen al
 *     nombre.
 * @property {(item: T) => HTMLElement[]} createCardDetails Lo que sigue al nombre en
 *     la tarjeta.
 * @property {(item: T) => ListAction[]} [getActions] Sin ella no hay columna de
 *     acciones. Un elemento puede no tener ninguna.
 * @property {(item: T, button: HTMLButtonElement) => void} [onOpen] Con ella, el
 *     nombre es un botón y se puede tocar toda la fila o la tarjeta. Recibe también
 *     ese botón, por si abre un diálogo. La página dice cuál está abierto con
 *     setOpen().
 * @property {(item: T) => string} [getHref] Con ella, el nombre es un enlace a esa
 *     dirección y se puede tocar toda la fila o la tarjeta. No se combina con onOpen.
 * @property {(item: T) => Node[]} [createName] Lo que se ve en lugar del nombre
 *     solo. Puede quedar dentro de un botón o de un enlace: lleva <span>, no <p> ni <div>.
 */

/** @typedef {import('../api/catalogs.js').ListMeta} ListMeta */

/**
 * @typedef {object} ListAction
 * @property {string} key Distingue el botón de los otros del mismo elemento. Los
 *     estilos usan status para el de activar y desactivar.
 * @property {string} text
 * @property {string} label Los botones se repiten en cada fila: dice de quién es.
 * @property {string} errorText Si falla y la API no respondió por qué.
 * @property {(tools: ActionTools) => Promise<string|null>} run Da el resultado para
 *     el lector de pantalla, que puede ir vacío, o null si se canceló.
 */

/**
 * @typedef {object} ActionTools
 * @property {HTMLButtonElement} button El que se usó; recibe el foco si la acción
 *     abre un diálogo.
 * @property {(isBusy: boolean) => void} setBusy Con true, desactiva los botones y
 *     marca este. Al terminar la acción se activan solos.
 * @property {(message: string) => void} showError Muestra un mensaje propio de la
 *     página, si algo impide seguir. Después, run da null.
 */

/**
 * Crea la etiqueta de estado de un elemento.
 *
 * @param {object} status
 * @param {string} status.text
 * @param {string} status.className Una de las de table.css.
 * @param {string} status.icon Una de las de icons.js.
 * @returns {HTMLElement}
 */
export function createStatus({ text, className, icon }) {
  const placeholder = document.createElement('span');
  placeholder.dataset.icon = icon;
  return createNode('span', `status ${className}`, placeholder, text);
}

/**
 * @param {unknown} error
 * @returns {boolean} true si la sesión terminó: la guardia ya va hacia el ingreso,
 *     y no se muestra nada.
 */
export function isSessionOver(error) {
  return error instanceof ApiError && error.status === 401;
}

/**
 * @param {unknown} error
 * @param {string} fallback Mensaje si el error no viene de la API.
 * @returns {string}
 */
export function getErrorMessage(error, fallback) {
  if (error instanceof ApiError) return error.message;
  console.error(error);
  return fallback;
}

/**
 * La lista de la página. Hay una sola: para cambiar lo que muestra se llama a
 * show() con otra vista.
 */
export class RecordList {
  #title = document.querySelector('#list-title');
  // Falta en las listas que no tienen botón de crear.
  #createButton = document.querySelector('#list-create');
  #loading = document.querySelector('#list-loading');
  #errorBox = document.querySelector('#list-error');
  #errorMessage = document.querySelector('#list-error-message');
  #retryButton = document.querySelector('#list-retry');
  #actionError = document.querySelector('#list-action-error');
  #actionStatus = document.querySelector('#list-action-status');
  #results = document.querySelector('#list-results');
  #notice = document.querySelector('#list-notice');
  #empty = document.querySelector('#list-empty');
  #content = document.querySelector('#list-content');
  #caption = document.querySelector('#list-caption');
  #columns = document.querySelector('#list-columns');
  #rows = document.querySelector('#list-rows');
  #cards = document.querySelector('#list-cards');

  /** @type {ListView<*>|null} */
  #view = null;
  // El pedido más nuevo: la respuesta de uno anterior se descarta.
  #lastRequest = 0;
  // Los botones de la acción en curso, el de la tabla y el de la tarjeta:
  // { view, id, key }. null si no hay ninguna.
  #pending = null;
  #isCreating = false;
  // Con true, la página tiene un pedido propio en curso.
  #isPageBusy = false;
  /** @type {number|null} */
  #openId = null;

  constructor() {
    this.#retryButton.addEventListener('click', () => this.#retry());
  }

  /**
   * Cambia lo que muestra la lista y lo carga. Si todavía no llegaba la respuesta
   * de la vista anterior, se descarta.
   *
   * @param {ListView<*>} view
   * @returns {Promise<void>} Termina con la lista cargada, o con el error a la vista.
   */
  async show(view) {
    this.#view = view;
    // En otra vista, el mismo id es de otro elemento.
    this.#openId = null;
    this.#clearActionMessages();
    // Lo de la vista anterior no se debe ver mientras llega lo de esta.
    for (const node of [this.#content, this.#empty, this.#notice, this.#errorBox]) {
      node.hidden = true;
    }
    this.#caption.textContent = view.caption;
    this.#cards.setAttribute('aria-label', view.caption);
    this.#columns.replaceChildren(...this.#createHeaders());
    await this.reload();
  }

  /**
   * Vuelve a pedir la lista. Mientras llega, la anterior sigue a la vista.
   *
   * @returns {Promise<boolean>} false si no se pudo cargar.
   */
  async reload() {
    const view = this.#view;
    const request = ++this.#lastRequest;
    const isOld = () => request !== this.#lastRequest;
    if (this.#content.hidden) this.#loading.textContent = view.loadingText;
    this.#results.setAttribute('aria-busy', 'true');

    try {
      const { data, meta } = await view.load(view.perPage ?? PER_PAGE);
      if (isOld()) return true;
      this.#showItems(data, meta.total);
      view.onLoad?.(meta);
    } catch (error) {
      if (isOld()) return true;
      if (!isSessionOver(error)) this.#handleLoadError(error);
      return false;
    } finally {
      // Si hay un pedido más nuevo, la lista sigue cargando.
      if (!isOld()) {
        this.#loading.textContent = '';
        this.#results.setAttribute('aria-busy', 'false');
      }
    }

    return true;
  }

  /**
   * Abre el diálogo de crear cuando la página decide qué pasa después, como Cuentas
   * con la contraseña temporal: no recarga la lista ni anuncia nada. Si solo hay que
   * recargar y anunciar, se usa add().
   *
   * Mientras tanto desactiva los botones de la lista. El de crear no, porque su
   * diálogo le devuelve el foco.
   *
   * @template T
   * @param {() => Promise<T>} openDialog
   * @returns {Promise<T>} Lo que dio el diálogo.
   */
  async create(openDialog) {
    this.#clearActionMessages();
    this.#isCreating = true;
    this.#updateButtons();

    try {
      return await openDialog();
    } finally {
      this.#isCreating = false;
      this.#updateButtons();
    }
  }

  /**
   * Agrega un elemento cuando después solo hay que recargar la lista y anunciar el
   * resultado. Sigue las mismas reglas que las acciones de una fila, también con los
   * botones ocupados y los errores. Si la página decide qué pasa después, se usa
   * create().
   *
   * @param {Pick<ListAction, 'errorText'|'run'>} action
   * @returns {Promise<void>}
   */
  async add({ errorText, run }) {
    await this.#runAction(null, { key: 'create', errorText, run }, this.#createButton);
  }

  /**
   * Marca el elemento abierto. Se conserva al recargar la lista.
   *
   * @param {number|null} id null si no hay ninguno.
   */
  setOpen(id) {
    this.#openId = id;
    this.#updateOpenItem();
  }

  /**
   * Lleva el foco al nombre de un elemento, en lo que se ve: tabla o tarjetas. Si ya
   * no está en la lista, al título.
   *
   * @param {number} id
   */
  focusName(id) {
    this.#focusButton(id, OPEN_KEY);
  }

  /**
   * Desactiva los botones de la lista y el de crear mientras la página hace un pedido
   * que no salió de la lista.
   *
   * @param {boolean} isBusy
   */
  setBusy(isBusy) {
    this.#isPageBusy = isBusy;
    this.#updateButtons();
  }

  /**
   * Muestra un error arriba de la lista y le lleva el foco.
   *
   * @param {string} message
   */
  showActionError(message) {
    this.#actionError.textContent = message;
    this.#actionError.hidden = false;
    this.#actionError.focus();
  }

  /**
   * @returns {HTMLElement[]}
   */
  #createHeaders() {
    const headers = this.#view.columns.map((text) => createNode('th', '', text));
    if (this.#view.getActions) {
      headers.push(createNode('th', '', createNode('span', 'record-list__hidden', 'Acciones')));
    }
    for (const header of headers) header.scope = 'col';
    return headers;
  }

  /**
   * @param {object} item
   * @returns {HTMLElement}
   */
  #createRow(item) {
    const name = createNode('th', 'record-list__name', ...this.#createName(item));
    name.scope = 'row';
    const row = createNode('tr', '', name, ...this.#view.createCells(item));
    if (this.#view.getActions) row.append(createNode('td', '', ...this.#createActions(item)));
    this.#makeOpenable(row, item);
    this.#makeLinked(row);
    return row;
  }

  /**
   * @param {object} item
   * @returns {HTMLElement}
   */
  #createCard(item) {
    const card = createNode(
      'li',
      'record-list__card',
      createNode('p', 'record-list__card-name', ...this.#createName(item)),
      ...this.#view.createCardDetails(item),
      ...this.#createActions(item)
    );
    this.#makeOpenable(card, item);
    this.#makeLinked(card);
    return card;
  }

  /**
   * @param {object} item
   * @returns {(Node|string)[]} Dentro de un botón, si el elemento se puede abrir, o de
   *     un enlace, si tiene su propia página.
   */
  #createName(item) {
    const content = this.#view.createName?.(item) ?? [this.#view.getName(item)];
    if (this.#view.getHref) {
      const link = createNode('a', 'record-list__link', ...content);
      link.href = this.#view.getHref(item);
      return [link];
    }
    if (!this.#view.onOpen) return content;

    const button = createNode('button', 'record-list__open', ...content);
    button.type = 'button';
    button.dataset.id = item.id;
    button.dataset.action = OPEN_KEY;
    return [button];
  }

  /**
   * Abre el elemento al tocar cualquier parte de su fila o su tarjeta. El teclado usa
   * el botón del nombre, cuyo clic también llega aquí.
   *
   * @param {HTMLElement} node
   * @param {object} item
   */
  #makeOpenable(node, item) {
    const { onOpen } = this.#view;
    if (!onOpen) return;

    const openButton = node.querySelector('.record-list__open');
    node.classList.add('record-list__item');
    node.addEventListener('click', (event) => {
      const button = event.target.closest('button') ?? openButton;
      // Los botones de las acciones hacen lo suyo.
      if (button !== openButton || openButton.disabled) return;
      this.#clearActionMessages();
      onOpen(item, openButton);
    });
  }

  /**
   * Sigue el enlace del nombre al tocar cualquier parte de su fila o su tarjeta.
   *
   * @param {HTMLElement} node
   */
  #makeLinked(node) {
    if (!this.#view.getHref) return;

    const link = node.querySelector('.record-list__link');
    node.classList.add('record-list__item');
    node.addEventListener('click', (event) => {
      // El enlace y los botones hacen lo suyo; aquí llega también el clic de abajo.
      if (event.target.closest('a, button')) return;
      // Soltar el mouse después de seleccionar un texto también es un clic.
      if (!getSelection().isCollapsed) return;
      // Copia las teclas: con Ctrl, el navegador lo abre en otra pestaña.
      link.dispatchEvent(new MouseEvent('click', event));
    });
  }

  /**
   * @param {object} item
   * @returns {HTMLElement[]} Vacío si no tiene acciones.
   */
  #createActions(item) {
    const actions = this.#view.getActions?.(item) ?? [];
    if (actions.length === 0) return [];

    const buttons = actions.map((action) => this.#createActionButton(item.id, action));
    return [createNode('div', 'record-list__actions', ...buttons)];
  }

  /**
   * @param {number} id
   * @param {ListAction} action
   * @returns {HTMLButtonElement}
   */
  #createActionButton(id, action) {
    const button = createNode('button', 'button', action.text);
    button.type = 'button';
    button.dataset.id = id;
    button.dataset.action = action.key;
    button.setAttribute('aria-label', action.label);
    button.addEventListener('click', () => this.#runAction(id, action, button));
    return button;
  }

  /**
   * @param {object[]} items
   * @param {number} total Los que hay, aunque no hayan llegado todos.
   */
  #showItems(items, total) {
    const { perPage, getNoticeText, emptyText } = this.#view;
    const hasNotice = !perPage && total > PER_PAGE;
    this.#notice.textContent = hasNotice ? getNoticeText(items.length, total) : '';
    this.#notice.hidden = !hasNotice;
    this.#empty.textContent = typeof emptyText === 'function' ? emptyText() : emptyText;
    this.#empty.hidden = items.length > 0;
    this.#rows.replaceChildren(...items.map((item) => this.#createRow(item)));
    this.#cards.replaceChildren(...items.map((item) => this.#createCard(item)));
    // Pudo quedar de un intento anterior.
    this.#errorBox.hidden = true;
    renderIcons(this.#content);
    this.#updateButtons();
    this.#updateOpenItem();
    this.#content.hidden = items.length === 0;
  }

  /**
   * @param {unknown} error
   */
  #handleLoadError(error) {
    const { perPage, errorText, onLoadError } = this.#view;
    if (perPage) {
      this.#content.hidden = true;
      this.#empty.hidden = true;
    }

    const isShown = onLoadError?.(error) ?? false;
    this.#errorBox.hidden = isShown;
    this.#errorMessage.textContent = isShown ? '' : getErrorMessage(error, errorText);
  }

  async #retry() {
    // El botón se oculta: sin esto, el foco se perdería.
    this.#title.focus();
    this.#errorBox.hidden = true;
    this.#errorMessage.textContent = '';
    if (!(await this.reload())) this.#retryButton.focus();
  }

  /**
   * Hace la acción, vuelve a cargar la lista y anuncia el resultado. Los botones
   * siguen desactivados hasta que llega la lista: el de este elemento todavía
   * ofrece lo que ya se hizo.
   *
   * @param {number|null} id null si no es de un elemento.
   * @param {Pick<ListAction, 'key'|'errorText'|'run'>} action
   * @param {HTMLButtonElement} button
   */
  async #runAction(id, action, button) {
    const view = this.#view;
    const setBusy = (isBusy) => this.#setPending(isBusy ? { view, id, key: action.key } : null);
    const showError = (message) => this.showActionError(message);
    let result;
    this.#clearActionMessages();

    try {
      result = await action.run({ button, setBusy, showError });
      if (result === null) return;
      await this.reload();
    } catch (error) {
      await this.#handleActionError(error, action.errorText);
      return;
    } finally {
      setBusy(false);
    }

    // En otra vista, el mismo id es de otro elemento.
    if (view === this.#view) this.#restoreFocus(id, action.key);
    this.#actionStatus.textContent = result;
  }

  /**
   * @param {unknown} error
   * @param {string} fallback Mensaje si el error no viene de la API.
   */
  async #handleActionError(error, fallback) {
    if (isSessionOver(error)) return;
    this.showActionError(getErrorMessage(error, fallback));
    // El elemento ya no existe: la lista que se ve está desactualizada.
    if (error instanceof ApiError && error.status === 404) await this.reload();
  }

  /**
   * Quita el resultado de la acción anterior.
   */
  #clearActionMessages() {
    this.#actionError.hidden = true;
    this.#actionStatus.textContent = '';
  }

  /**
   * @param {{view: ListView<*>, id: number, key: string}|null} value
   */
  #setPending(value) {
    this.#pending = value;
    this.#updateButtons();
  }

  /**
   * Con una acción en curso desactiva todos los botones, no solo el de ese
   * elemento: se hace una sola a la vez.
   */
  #updateButtons() {
    const pending = this.#pending;
    const isBusy = pending !== null || this.#isPageBusy;
    if (this.#createButton) this.#createButton.disabled = isBusy;
    for (const button of this.#content.querySelectorAll('button')) {
      const { id, action } = button.dataset;
      const isPending =
        pending?.view === this.#view && id === String(pending.id) && action === pending.key;
      button.disabled = isBusy || this.#isCreating;
      button.setAttribute('aria-busy', String(isPending));
    }
  }

  #updateOpenItem() {
    for (const button of this.#content.querySelectorAll('.record-list__open')) {
      const isOpen = button.dataset.id === String(this.#openId);
      button.setAttribute('aria-expanded', String(isOpen));
      button.closest('.record-list__item').classList.toggle('record-list__item--open', isOpen);
    }
  }

  /**
   * Al actualizar, la lista nueva reemplaza el botón que tenía el foco. Lo lleva al
   * mismo botón de ese elemento. Si la persona ya pasó a otro control, no lo mueve.
   *
   * @param {number} id
   * @param {string} key
   */
  #restoreFocus(id, key) {
    if (document.activeElement === document.body) this.#focusButton(id, key);
  }

  /**
   * Lleva el foco a un botón de un elemento, en lo que se ve: tabla o tarjetas. Si el
   * elemento ya no está, al título.
   *
   * @param {number} id
   * @param {string} key
   */
  #focusButton(id, key) {
    const selector = `button[data-id="${id}"][data-action="${key}"]`;
    const buttons = [...this.#content.querySelectorAll(selector)];
    (buttons.find((button) => button.offsetParent !== null) ?? this.#title).focus();
  }
}
