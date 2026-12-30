// Panel de una cuenta: su tarjeta, el formulario para editarla y las acciones de
// acceso. Se abre al lado de la lista o, si no caben juntos, en su lugar.
//
// No es un diálogo: no atrapa el foco, y la lista se puede seguir usando. Los
// elementos users-page, users-list y user-panel están en app/users.html; los estilos,
// en src/css/user-card.css y src/css/users.css.
import { ApiError } from '../api/http.js';
import { resetUserPassword, updateUser } from '../api/users.js';
import { createNode } from '../core/dom.js';
import { renderIcons } from '../core/icons.js';
import { paths } from '../core/paths.js';
import { getRole, ROLES } from '../core/roles.js';
import { openConfirmDialog } from './confirm-dialog.js';
import { confirmDeactivation } from './deactivate-user-dialog.js';
import { clearFieldError, createField, showFieldErrors } from './form-fields.js';
import { getErrorMessage, isSessionOver } from './record-list.js';
import { showTemporaryPassword } from './temporary-password-dialog.js';
import {
  createCardHeader,
  createUserData,
  createUserStatus,
  getLastLoginText,
} from './user-card.js';

const NAME_ID = 'user-panel-name';

// Los mismos textos que responde la API si falta el dato.
const REQUIRED_MESSAGES = {
  full_name: 'Escriba el nombre.',
  email: 'Escriba el correo.',
};

/**
 * Dónde se dice cómo salió una acción.
 *
 * @typedef {object} Notice
 * @property {HTMLElement} status Resultado; está en la página antes de recibir el
 *     texto, para que el lector de pantalla lo anuncie.
 * @property {HTMLElement} error
 */

/**
 * @returns {Notice}
 */
function createNotice() {
  const status = createNode('p', 'user-panel__status');
  status.setAttribute('role', 'status');
  const error = createNode('p', 'message message--error');
  error.setAttribute('role', 'alert');
  error.hidden = true;
  return { status, error };
}

/**
 * @param {string} className
 * @param {string} text
 * @returns {HTMLButtonElement}
 */
function createButton(className, text) {
  const button = createNode('button', className, text);
  button.type = 'button';
  return button;
}

/**
 * Arma el campo del rol, con la descripción del elegido debajo.
 *
 * @returns {import('./form-fields.js').FormField}
 */
function createRoleField() {
  const field = createField('Rol', 'select', { id: 'user-panel-role', name: 'role' });
  field.control.append(...ROLES.map(({ value, label }) => new Option(label, value)));

  const help = createNode('p', 'field__help');
  help.id = 'user-panel-role-help';
  help.setAttribute('aria-live', 'polite');
  field.control.setAttribute('aria-describedby', help.id);
  field.container.append(help);
  field.control.addEventListener('change', () => showRoleHelp(field));
  return field;
}

/**
 * @param {import('./form-fields.js').FormField} field El del rol.
 */
function showRoleHelp({ container, control }) {
  container.querySelector('.field__help').textContent = getRole(control.value).description;
}

/**
 * Arma los campos. En la cuenta propia no va el rol: al cambiarlo, la persona perdería
 * el acceso a esta página.
 *
 * @param {boolean} isOwn
 * @returns {import('./form-fields.js').FormField[]}
 */
function createFields(isOwn) {
  const name = createField('Nombre completo', 'input', {
    id: 'user-panel-full-name',
    name: 'full_name',
    maxLength: 100,
  });
  const email = createField('Correo', 'input', {
    id: 'user-panel-email',
    name: 'email',
    type: 'email',
    maxLength: 150,
    autocapitalize: 'none',
    spellcheck: false,
  });
  // Solo lo conoce Safari, y como atributo.
  email.control.setAttribute('autocorrect', 'off');
  return isOwn ? [name, email] : [name, email, createRoleField()];
}

/**
 * @param {import('../api/users.js').UserAccount} user
 * @param {boolean} isOwn
 */
function createForm(user, isOwn) {
  const fields = createFields(isOwn);
  const notice = createNotice();
  const submitButton = createNode('button', 'button button--primary', 'Guardar cambios');
  submitButton.type = 'submit';
  const cancelButton = createButton('button', 'Cancelar');

  const { label, description } = getRole(user.role);
  const role = createUserData([{ label: 'Rol', value: label, help: description }]);
  const form = createNode(
    'form',
    'user-panel__form',
    ...fields.map((field) => field.container),
    ...(isOwn ? [role] : []),
    notice.error,
    createNode('div', 'user-panel__buttons', submitButton, cancelButton),
    notice.status
  );
  // Los mensajes los pone este módulo, no el navegador.
  form.noValidate = true;
  return { form, fields, notice, submitButton, cancelButton };
}

/**
 * Arma una fila de «Acceso»: qué hace la acción y su botón.
 *
 * @param {HTMLButtonElement} button
 */
function createAccessRow(button) {
  const title = createNode('p', '');
  const help = createNode('p', 'user-card__help');
  const text = createNode('div', 'user-panel__access-text', title, help);
  return { row: createNode('div', 'user-panel__access', text, button), title, help, button };
}

function createAccess() {
  const notice = createNotice();
  const password = createAccessRow(createButton('button', 'Generar'));
  password.title.textContent = 'Contraseña temporal';
  password.help.textContent = 'Vence en 72 horas y se cambia al entrar.';
  password.button.setAttribute('aria-label', 'Generar contraseña temporal');

  const active = createAccessRow(createButton('button', ''));
  const section = createNode(
    'div',
    'user-card__section',
    createNode('h3', 'user-panel__title', 'Acceso'),
    notice.error,
    password.row,
    active.row,
    notice.status
  );
  return { section, notice, password, active };
}

/**
 * @returns {HTMLElement} Lo que va en lugar de «Acceso» en la cuenta propia.
 */
function createOwnAccess() {
  const link = createNode('a', '', 'Perfil');
  link.href = paths.profile();
  const text = createNode('p', '', 'Su contraseña se cambia en ', link, '.');
  return createNode('div', 'user-card__section', text);
}

/**
 * El panel de la página de cuentas. Hay uno solo: abrir otra persona reemplaza lo que
 * muestra.
 */
export class UserPanel {
  #page = document.querySelector('#users-page');
  #listBox = document.querySelector('#users-list');
  #root = document.querySelector('#user-panel');
  #closeButton = createButton('button button--icon user-panel__close', '');

  /** @type {import('./record-list.js').RecordList} */
  #list;
  /** @type {number} */
  #currentUserId;
  /** @type {import('../api/users.js').UserAccount|null} La cuenta abierta. */
  #user = null;
  /** @type {ReturnType<typeof createForm>|null} */
  #form = null;
  /** @type {ReturnType<typeof createAccess>|null} null en la cuenta propia. */
  #access = null;
  // Con un pedido en curso no se abre, no se cierra ni se edita.
  #isBusy = false;
  // Dónde estaba la página al abrir, para volver ahí si el panel tapó la lista.
  #scrollTop = 0;

  /**
   * @param {object} options
   * @param {import('./record-list.js').RecordList} options.list La de la página: se
   *     marca la cuenta abierta y se recarga después de cada cambio.
   * @param {number} options.currentUserId Quien usa la página.
   */
  constructor({ list, currentUserId }) {
    this.#list = list;
    this.#currentUserId = currentUserId;

    const icon = document.createElement('span');
    icon.dataset.icon = 'close';
    this.#closeButton.append(icon);
    this.#closeButton.setAttribute('aria-label', 'Cerrar');
    this.#closeButton.addEventListener('click', () => this.#close(this.#closeButton));
    // Se agrega al cargar, antes que el de cualquier diálogo: así, cuando un diálogo se
    // cierra con Escape, aquí todavía se ve abierto.
    document.addEventListener('keydown', (event) => this.#handleKeydown(event));
  }

  /**
   * Abre la cuenta. Si hay cambios sin guardar en otra, antes pregunta.
   *
   * @param {import('../api/users.js').UserAccount} user
   * @param {HTMLElement} opener Recibe el foco si la persona decide no abrirla.
   */
  async open(user, opener) {
    if (this.#isBusy) return;
    if (user.id === this.#user?.id) {
      this.#focusName();
      return;
    }
    if (!(await this.#confirmDiscard(opener))) return;

    this.#scrollTop = window.scrollY;
    this.#user = user;
    this.#build();
    this.#root.hidden = false;
    this.#page.classList.add('users--open');
    this.#list.setOpen(user.id);
    this.#root.scrollTop = 0;
    if (this.#isListHidden()) window.scrollTo(0, 0);
    this.#focusName();
  }

  /**
   * @param {HTMLElement} opener Recibe el foco si la persona decide no cerrarlo.
   */
  async #close(opener) {
    if (this.#isBusy || !(await this.#confirmDiscard(opener))) return;

    const { id } = this.#user;
    const wasListHidden = this.#isListHidden();
    this.#hide();
    if (wasListHidden) window.scrollTo(0, this.#scrollTop);
    this.#list.focusName(id);
  }

  #hide() {
    this.#user = null;
    this.#root.hidden = true;
    this.#root.replaceChildren();
    this.#page.classList.remove('users--open');
    this.#list.setOpen(null);
  }

  /**
   * @param {KeyboardEvent} event
   */
  #handleKeydown(event) {
    if (event.key !== 'Escape' || this.#user === null) return;
    // Con un diálogo abierto, Escape es para él.
    if (document.querySelector('[aria-modal="true"]')) return;

    const focused = document.activeElement;
    this.#close(this.#root.contains(focused) ? focused : this.#closeButton);
  }

  /**
   * @returns {boolean} true si el panel ocupa el lugar de la lista. El ancho desde el
   *     que caben juntos está en users.css.
   */
  #isListHidden() {
    return this.#listBox.offsetParent === null;
  }

  #focusName() {
    this.#root.querySelector(`#${NAME_ID}`).focus();
  }

  /**
   * Arma el contenido para la cuenta abierta.
   */
  #build() {
    const isOwn = this.#user.id === this.#currentUserId;
    this.#form = createForm(this.#user, isOwn);
    this.#access = isOwn ? null : createAccess();

    const { form, fields, cancelButton } = this.#form;
    form.addEventListener('submit', (event) => this.#save(event));
    for (const field of fields) {
      field.container.addEventListener('input', () => {
        clearFieldError(field);
        this.#form.notice.status.textContent = '';
      });
    }
    cancelButton.addEventListener('click', () => this.#restore());
    this.#access?.password.button.addEventListener('click', () => this.#resetPassword());
    this.#access?.active.button.addEventListener('click', () => this.#changeActive());

    this.#root.replaceChildren(
      // La tarjeta: la llena #showUser().
      createNode('div', ''),
      createNode('div', 'user-card__section', form),
      this.#access?.section ?? createOwnAccess()
    );
    this.#showUser();
  }

  /**
   * Pone los datos guardados en la tarjeta, el formulario y «Acceso». No los arma de
   * nuevo, para que el botón que se usó conserve el foco.
   */
  #showUser() {
    const header = createCardHeader(this.#user, NAME_ID);
    header.querySelector(`#${NAME_ID}`).tabIndex = -1;
    header.append(this.#closeButton);

    const lastLogin = createNode('span', 'user-card__help', getLastLoginText(this.#user));
    const status = createUserStatus(this.#user);
    const summary = createNode('div', 'user-panel__summary', status, lastLogin);
    this.#root.firstElementChild.replaceChildren(header, summary);
    renderIcons(this.#root);

    this.#fillFields();
    if (this.#access) this.#showActiveRow(this.#access.active);
  }

  /**
   * @param {ReturnType<typeof createAccessRow>} row La de activar o desactivar.
   */
  #showActiveRow({ title, help, button }) {
    const { is_active: isActive } = this.#user;
    const verb = isActive ? 'Desactivar' : 'Activar';
    title.textContent = `${verb} la cuenta`;
    help.textContent = isActive
      ? 'Pierde el acceso; sus registros se conservan.'
      : 'Podrá volver a entrar al sistema.';
    button.textContent = verb;
    button.setAttribute('aria-label', `${verb} la cuenta`);
    button.classList.toggle('user-panel__deactivate', isActive);
  }

  #fillFields() {
    for (const field of this.#form.fields) {
      field.control.value = this.#user[field.name];
      if (field.name === 'role') showRoleHelp(field);
    }
  }

  /**
   * Devuelve los valores guardados y quita los mensajes.
   */
  #restore() {
    this.#clearMessages();
    this.#fillFields();
  }

  #clearMessages() {
    this.#form.fields.forEach(clearFieldError);
    for (const { status, error } of this.#getNotices()) {
      status.textContent = '';
      error.hidden = true;
      error.textContent = '';
    }
  }

  /**
   * @returns {Notice[]}
   */
  #getNotices() {
    return [this.#form.notice, ...(this.#access ? [this.#access.notice] : [])];
  }

  /**
   * @returns {Record<string, string>} Solo los campos que cambiaron, con los nombres de
   *     la API.
   */
  #getChanges() {
    const values = this.#form.fields.map(({ name, control }) => [name, control.value.trim()]);
    return Object.fromEntries(values.filter(([name, value]) => value !== this.#user[name]));
  }

  /**
   * Si hay cambios sin guardar, pregunta si se descartan.
   *
   * @param {HTMLElement} opener Recibe el foco al cerrar el diálogo.
   * @returns {Promise<boolean>} true si se puede seguir.
   */
  async #confirmDiscard(opener) {
    if (this.#user === null || Object.keys(this.#getChanges()).length === 0) return true;

    const isDiscarded = await openConfirmDialog({
      title: 'Hay cambios sin guardar',
      warning: `Si continúa, se pierde lo que cambió en la cuenta de ${this.#user.full_name}.`,
      confirmText: 'Descartar',
      busyText: 'Descartar',
      opener,
      onConfirm: async () => true,
    });
    if (isDiscarded === null) return false;

    this.#restore();
    return true;
  }

  /**
   * @param {SubmitEvent} event
   */
  async #save(event) {
    event.preventDefault();
    this.#clearMessages();
    const { fields, notice, submitButton } = this.#form;
    const changes = this.#getChanges();
    if (Object.keys(changes).length === 0) {
      notice.status.textContent = 'No hay cambios para guardar.';
      return;
    }

    const missing = Object.entries(REQUIRED_MESSAGES).filter(([name]) => changes[name] === '');
    if (showFieldErrors(fields, Object.fromEntries(missing))) return;

    const submitText = submitButton.textContent;
    submitButton.textContent = 'Guardando…';
    try {
      await this.#update(submitButton, changes);
      notice.status.textContent = 'Cambios guardados.';
    } catch (error) {
      await this.#handleError(error, notice, 'No se pudo guardar la cuenta. Intente de nuevo.');
    } finally {
      submitButton.textContent = submitText;
    }
  }

  /**
   * Genera la contraseña y la muestra. No la guarda: pasa directo al diálogo, que la
   * borra al cerrarse. Tampoco espera la lista: si esa falla, la contraseña igual se ve.
   */
  async #resetPassword() {
    const { notice, password } = this.#access;
    if (!(await this.#confirmDiscard(password.button))) return;

    this.#clearMessages();
    try {
      const issued = await this.#request(password.button, () => resetUserPassword(this.#user.id));
      showTemporaryPassword({
        name: this.#user.full_name,
        password: issued.temporary_password,
        opener: password.button,
      });
      this.#user = {
        ...this.#user,
        must_change_password: true,
        temporary_password_expires_at: issued.temporary_password_expires_at,
      };
      this.#showUser();
      this.#list.reload();
    } catch (error) {
      const fallback = 'No se pudo generar la contraseña temporal. Intente de nuevo.';
      await this.#handleError(error, notice, fallback);
    }
  }

  /**
   * Activa la cuenta, o la desactiva si la persona lo confirma.
   */
  async #changeActive() {
    const { notice, active } = this.#access;
    if (!(await this.#confirmDiscard(active.button))) return;

    this.#clearMessages();
    const { full_name: name, is_active: wasActive } = this.#user;
    const save = async () => {
      await this.#update(active.button, { is_active: !wasActive });
      return true;
    };
    try {
      const isSaved = wasActive
        ? await confirmDeactivation({ name, opener: active.button, onConfirm: save })
        : await save();
      if (isSaved) notice.status.textContent = `Cuenta ${wasActive ? 'desactivada' : 'activada'}.`;
    } catch (error) {
      await this.#handleError(error, notice, 'No se pudo cambiar la cuenta. Intente de nuevo.');
    }
  }

  /**
   * Guarda los cambios y actualiza la tarjeta y la lista. Espera la lista: hasta que
   * llega, sus filas abrirían la cuenta con los datos de antes.
   *
   * @param {HTMLButtonElement} button
   * @param {object} changes
   */
  async #update(button, changes) {
    await this.#request(button, async () => {
      this.#user = await updateUser(this.#user.id, changes);
      this.#showUser();
      await this.#list.reload();
    });
  }

  /**
   * Hace un pedido con el panel y la lista desactivados. Al terminar devuelve el foco al
   * botón, que lo pierde al desactivarse.
   *
   * @template T
   * @param {HTMLButtonElement} button El que se usó.
   * @param {() => Promise<T>} send
   * @returns {Promise<T>}
   */
  async #request(button, send) {
    this.#setBusy(button, true);
    try {
      return await send();
    } finally {
      this.#setBusy(button, false);
      if (document.activeElement === document.body) button.focus();
    }
  }

  /**
   * @param {HTMLButtonElement} button
   * @param {boolean} isBusy
   */
  #setBusy(button, isBusy) {
    this.#isBusy = isBusy;
    this.#list.setBusy(isBusy);
    button.setAttribute('aria-busy', String(isBusy));
    for (const control of this.#root.querySelectorAll('button, input, select')) {
      control.disabled = isBusy;
    }
  }

  /**
   * @param {unknown} error
   * @param {Notice} notice Dónde se dice, si no es de un campo.
   * @param {string} fallback Mensaje si el error no viene de la API.
   */
  async #handleError(error, notice, fallback) {
    if (isSessionOver(error)) return;

    // La cuenta ya no existe: la lista que se ve está desactualizada.
    if (error instanceof ApiError && error.status === 404) {
      this.#hide();
      this.#list.showActionError(error.message);
      await this.#list.reload();
      return;
    }

    if (error instanceof ApiError && showFieldErrors(this.#form.fields, error.fields)) return;
    notice.error.textContent = getErrorMessage(error, fallback);
    notice.error.hidden = false;
  }
}
