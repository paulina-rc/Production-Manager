// Formulario para cambiar la contraseña propia: requisitos en vivo, errores y
// envío. La página pone el HTML y decide qué pasa después.
import { changePassword } from '../api/auth.js';
import { ApiError } from '../api/http.js';
import { renderIcons } from '../core/icons.js';
import { addPasswordToggle } from './password-toggle.js';

// Las mismas reglas y mensajes de la API, en el mismo orden. Las demás (largo
// máximo y distinta de la actual) las revisa solo ella.
const RULES = {
  length: {
    // Por carácter, como la API: length contaría dos en un emoji.
    test: (password) => [...password].length >= 10,
    message: 'La contraseña debe tener al menos 10 caracteres.',
  },
  letter: {
    test: (password) => /\p{L}/u.test(password),
    message: 'La contraseña debe tener al menos una letra.',
  },
  number: {
    test: (password) => /\p{Nd}/u.test(password),
    message: 'La contraseña debe tener al menos un número.',
  },
};
const REQUIRED_MESSAGES = {
  current_password: 'Escriba su contraseña actual.',
  new_password: 'Escriba la contraseña nueva.',
  confirm_password: 'Repita la contraseña nueva.',
};
const MISMATCH_MESSAGE = 'Las contraseñas no coinciden.';
const UNEXPECTED_MESSAGE = 'Ocurrió un error. Intente de nuevo.';

/**
 * @param {HTMLInputElement} input
 */
function clearFieldError(input) {
  const error = document.getElementById(`${input.id}-error`);
  if (!error) return;

  error.remove();
  input.closest('.field').classList.remove('field--error');
  input.removeAttribute('aria-invalid');
  // El campo puede tener además su propia descripción, que se conserva.
  const rest = input.getAttribute('aria-describedby').replace(error.id, '').trim();
  if (rest) input.setAttribute('aria-describedby', rest);
  else input.removeAttribute('aria-describedby');
}

/**
 * @param {HTMLInputElement} input
 * @param {string} message
 */
function showFieldError(input, message) {
  const text = document.createElement('p');
  text.className = 'field__error';
  text.id = `${input.id}-error`;
  text.textContent = message;

  const field = input.closest('.field');
  field.classList.add('field--error');
  field.append(text);
  input.setAttribute('aria-invalid', 'true');
  const description = input.getAttribute('aria-describedby') ?? '';
  input.setAttribute('aria-describedby', `${description} ${text.id}`.trim());
}

/**
 * Pone el ícono y el color de cumplido o pendiente antes del texto.
 *
 * @param {HTMLElement} element Elemento access__check.
 * @param {string} text
 * @param {boolean} isDone
 */
function renderCheck(element, text, isDone) {
  element.classList.toggle('access__check--done', isDone);
  const icon = document.createElement('span');
  icon.dataset.icon = isDone ? 'done' : 'pending';
  element.replaceChildren(icon, text);
  renderIcons(element);
}

/**
 * Activa el formulario. Debe tener los campos current_password, new_password y
 * confirm_password; un elemento con data-rule por requisito; data-match-status,
 * donde se dice si coinciden; data-form-error, y un botón de enviar.
 *
 * @param {HTMLFormElement} form
 * @param {() => void} onSuccess Se llama con la contraseña ya cambiada y el
 *     formulario vacío.
 */
export function initPasswordForm(form, onSuccess) {
  const submitButton = form.querySelector('[type="submit"]');
  const submitText = submitButton.textContent;
  const formError = form.querySelector('[data-form-error]');
  const matchStatus = form.querySelector('[data-match-status]');
  const rules = [...form.querySelectorAll('[data-rule]')].map((element) => ({
    element,
    text: element.textContent,
    test: RULES[element.dataset.rule].test,
  }));
  const inputs = {
    current_password: form.elements.current_password,
    new_password: form.elements.new_password,
    confirm_password: form.elements.confirm_password,
  };

  /**
   * Marca los campos con error y lleva el foco al primero.
   *
   * @param {Record<string, string>} messages Mensaje por nombre de campo.
   * @returns {boolean} false si ninguno es de este formulario.
   */
  function showFieldErrors(messages) {
    const names = Object.keys(inputs).filter((name) => messages[name]);
    for (const name of names) showFieldError(inputs[name], messages[name]);
    // El error ya dice que no coinciden; el estado lo repetiría.
    if (messages.confirm_password) matchStatus.replaceChildren();
    if (names.length > 0) inputs[names[0]].focus();
    return names.length > 0;
  }

  function clearErrors() {
    formError.hidden = true;
    formError.textContent = '';
    Object.values(inputs).forEach(clearFieldError);
  }

  function updateRules() {
    for (const { element, text, test } of rules) {
      const isDone = test(inputs.new_password.value);
      renderCheck(element, text, isDone);

      const state = document.createElement('span');
      state.className = 'access__check-state';
      state.textContent = isDone ? '(cumplido)' : '(pendiente)';
      element.append(state);
    }
  }

  /**
   * Dice si las dos contraseñas coinciden, cuando ya hay algo en ambas.
   */
  function updateMatch() {
    const password = inputs.new_password.value;
    const repeated = inputs.confirm_password.value;
    if (password === '' || repeated === '') {
      matchStatus.replaceChildren();
      return;
    }

    const isMatch = password === repeated;
    const text = isMatch ? 'Las dos coinciden.' : 'Todavía no coinciden.';
    // Sin cambios no se toca: el lector de pantalla lo repetiría en cada tecla.
    if (matchStatus.textContent === text) return;

    const element = document.createElement('p');
    element.className = 'access__check';
    renderCheck(element, text, isMatch);
    matchStatus.replaceChildren(element);
  }

  /**
   * @returns {Record<string, string>} Mensaje por cada campo que falta corregir.
   */
  function validate() {
    const messages = {};
    for (const [name, input] of Object.entries(inputs)) {
      if (input.value === '') messages[name] = REQUIRED_MESSAGES[name];
    }

    const password = inputs.new_password.value;
    const broken = Object.values(RULES).find((rule) => !rule.test(password));
    if (broken) messages.new_password ??= broken.message;
    if (inputs.confirm_password.value !== password) messages.confirm_password ??= MISMATCH_MESSAGE;
    return messages;
  }

  /**
   * @param {boolean} isBusy
   */
  function setBusy(isBusy) {
    submitButton.disabled = isBusy;
    submitButton.setAttribute('aria-busy', String(isBusy));
    submitButton.textContent = isBusy ? 'Guardando…' : submitText;
  }

  /**
   * @param {unknown} error
   */
  function handleError(error) {
    if (!(error instanceof ApiError)) console.error(error);
    else if (showFieldErrors(error.fields)) return;

    formError.textContent = UNEXPECTED_MESSAGE;
    formError.hidden = false;
    // Al desactivarlo perdió el foco.
    submitButton.focus();
  }

  /**
   * @param {SubmitEvent} event
   */
  async function handleSubmit(event) {
    event.preventDefault();
    // Enter también envía mientras el pedido anterior sigue en camino.
    if (submitButton.disabled) return;

    clearErrors();
    if (showFieldErrors(validate())) return;

    setBusy(true);
    try {
      // Las contraseñas no se recortan: los espacios cuentan.
      await changePassword({
        current_password: inputs.current_password.value,
        new_password: inputs.new_password.value,
      });
    } catch (error) {
      // La sesión terminó: la guardia ya está llevando al ingreso.
      if (error instanceof ApiError && error.status === 401) return;
      setBusy(false);
      handleError(error);
      return;
    }

    setBusy(false);
    form.reset();
    updateRules();
    updateMatch();
    onSuccess();
  }

  /**
   * @param {HTMLInputElement} input
   */
  function handleInput(input) {
    clearFieldError(input);
    if (input === inputs.current_password) return;

    // Cambiar la contraseña nueva también puede hacer que coincidan.
    if (inputs.confirm_password.value !== '') clearFieldError(inputs.confirm_password);
    updateRules();
    updateMatch();
  }

  updateRules();
  for (const input of Object.values(inputs)) {
    addPasswordToggle(input);
    input.addEventListener('input', () => handleInput(input));
  }
  // Después de los botones: así ocultan las contraseñas antes del pedido.
  form.addEventListener('submit', handleSubmit);
}
