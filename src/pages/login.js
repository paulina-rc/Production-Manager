// Página de ingreso: revisa los campos, inicia la sesión y lleva a la persona a
// donde corresponde.
//
// No usa la guardia ni escucha api:unauthorized: aquí un 401 es una contraseña
// equivocada o que todavía no hay sesión, y redirigir volvería a esta página.
import { current, login } from '../api/auth.js';
import { ApiError } from '../api/http.js';
import { addPasswordToggle } from '../components/password-toggle.js';
import { renderIcons } from '../core/icons.js';
import { afterLogin, paths } from '../core/paths.js';

// Los mismos textos que responde la API si falta el dato.
const REQUIRED_MESSAGES = {
  email: 'Escriba su correo.',
  password: 'Escriba su contraseña.',
};
const CONNECTION_MESSAGE = 'No se pudo conectar. Revise su conexión e intente de nuevo.';
const UNEXPECTED_MESSAGE = 'No se pudo ingresar. Intente de nuevo.';

const form = document.querySelector('#login-form');
const submitButton = form.querySelector('[type="submit"]');
const formError = form.querySelector('#login-error');
const inputs = { email: form.elements.email, password: form.elements.password };

/**
 * Con replace, el botón de atrás no vuelve al ingreso.
 *
 * @param {import('../api/auth.js').User} user
 */
function leave(user) {
  location.replace(user.must_change_password ? paths.newPassword() : afterLogin);
}

/**
 * @param {HTMLInputElement} input
 */
function clearFieldError(input) {
  input.closest('.field').classList.remove('field--error');
  input.removeAttribute('aria-invalid');
  input.removeAttribute('aria-describedby');
  document.getElementById(`${input.id}-error`)?.remove();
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
  input.setAttribute('aria-describedby', text.id);
}

/**
 * Marca los campos con error y lleva el foco al primero.
 *
 * @param {Record<string, string>} messages Mensaje por nombre de campo.
 * @returns {boolean} false si ninguno es de este formulario.
 */
function showFieldErrors(messages) {
  const names = Object.keys(inputs).filter((name) => messages[name]);
  for (const name of names) showFieldError(inputs[name], messages[name]);
  if (names.length > 0) inputs[names[0]].focus();
  return names.length > 0;
}

/**
 * @param {string} message
 */
function showFormError(message) {
  formError.textContent = message;
  formError.hidden = false;
}

function clearErrors() {
  formError.hidden = true;
  formError.textContent = '';
  Object.values(inputs).forEach(clearFieldError);
}

/**
 * @param {boolean} isBusy
 */
function setBusy(isBusy) {
  submitButton.disabled = isBusy;
  submitButton.setAttribute('aria-busy', String(isBusy));
  submitButton.textContent = isBusy ? 'Ingresando…' : 'Ingresar';
}

/**
 * @param {number|null} retryAfter Segundos de espera, o null si no se saben.
 * @returns {string}
 */
function tooManyAttemptsMessage(retryAfter) {
  if (retryAfter === null) return 'Demasiados intentos. Espere unos minutos.';
  if (retryAfter < 60) return 'Demasiados intentos. Intente de nuevo en menos de un minuto.';
  if (retryAfter < 120) return 'Demasiados intentos. Intente de nuevo en 1 minuto.';
  return `Demasiados intentos. Intente de nuevo en ${Math.ceil(retryAfter / 60)} minutos.`;
}

/**
 * Avisa del límite de intentos. Si se sabe cuánto falta, el botón queda
 * desactivado ese tiempo.
 *
 * @param {number|null} retryAfter
 */
function handleTooManyAttempts(retryAfter) {
  showFormError(tooManyAttemptsMessage(retryAfter));
  if (retryAfter === null) {
    submitButton.focus();
    return;
  }

  submitButton.disabled = true;
  // El botón desactivado no puede recibir el foco.
  inputs.password.focus();
  setTimeout(() => {
    submitButton.disabled = false;
    // El aviso ya no es cierto: se puede intentar de nuevo.
    clearErrors();
  }, retryAfter * 1000);
}

/**
 * @param {unknown} error
 */
function handleError(error) {
  if (error instanceof ApiError && error.code === 'too_many_requests') {
    handleTooManyAttempts(error.retryAfter);
    return;
  }

  if (!(error instanceof ApiError)) console.error(error);
  if (error instanceof ApiError && showFieldErrors(error.fields)) return;

  if (!(error instanceof ApiError)) showFormError(UNEXPECTED_MESSAGE);
  else if (error.code === 'connection_failed') showFormError(CONNECTION_MESSAGE);
  else showFormError(error.message);

  if (error instanceof ApiError && error.status === 401) {
    inputs.password.value = '';
    inputs.password.focus();
  } else {
    // Al desactivarlo perdió el foco.
    submitButton.focus();
  }
}

/**
 * @param {SubmitEvent} event
 */
async function handleSubmit(event) {
  event.preventDefault();
  // Enter también envía mientras el pedido anterior sigue en camino.
  if (submitButton.disabled) return;

  clearErrors();
  const email = inputs.email.value.trim();
  // La contraseña no se recorta: los espacios cuentan.
  const password = inputs.password.value;
  const missing = {};
  if (email === '') missing.email = REQUIRED_MESSAGES.email;
  if (password === '') missing.password = REQUIRED_MESSAGES.password;
  if (showFieldErrors(missing)) return;

  setBusy(true);
  try {
    const { user } = await login({ email, password });
    // El botón sigue ocupado mientras el navegador cambia de página.
    leave(user);
  } catch (error) {
    setBusy(false);
    handleError(error);
  }
}

/**
 * Quien ya tiene sesión no necesita ingresar de nuevo.
 */
async function skipIfLoggedIn() {
  try {
    const { user } = await current();
    leave(user);
  } catch (error) {
    // Sin sesión es lo normal. Con otra falla tampoco se avisa: la persona
    // todavía no ha hecho nada, y lo verá al enviar.
    if (!(error instanceof ApiError)) console.error(error);
  }
}

renderIcons();
addPasswordToggle(inputs.password);
form.addEventListener('submit', handleSubmit);
for (const input of Object.values(inputs)) {
  input.addEventListener('input', () => clearFieldError(input));
}
skipIfLoggedIn();
