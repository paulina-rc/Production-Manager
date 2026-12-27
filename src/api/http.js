// Cliente de la API: arma los pedidos, lee las respuestas y convierte cada
// falla en un ApiError. El contrato está en docs/api/convenciones.md.

const DEFAULT_BASE = '/api';

// El que revisa la API: ver docs/api/sesion.md.
const CSRF_HEADER = 'X-CSRF-Token';
const CSRF_METHODS = ['POST', 'PATCH'];

const CONNECTION_MESSAGE = 'No se pudo conectar con el servidor. Revise su conexión.';
const UNEXPECTED_MESSAGE = 'El servidor dio una respuesta inesperada. Intente de nuevo.';

// Vive solo en memoria: guardado en el navegador, seguiría ahí después de cerrar
// la sesión. Al cargar otra página se pide de nuevo con current(), en auth.js.
let csrfToken = null;

/**
 * Error de un pedido a la API. Su mensaje está en español y se puede mostrar
 * en pantalla; para decidir qué hacer se usa code, porque el texto puede
 * cambiar.
 */
export class ApiError extends Error {
  /**
   * @param {string} message Texto para la persona.
   * @param {object} details
   * @param {number} details.status Código HTTP; 0 si no hubo conexión.
   * @param {string} details.code Clave de la API, o connection_failed o
   *     unexpected_response si el error nace en este cliente.
   * @param {Record<string, string>} [details.fields] Mensaje por cada campo
   *     con error; vacío si no es un error de validación.
   * @param {*} [details.data] Cuerpo de la respuesta, o null si no era JSON.
   * @param {number|null} [details.retryAfter] Segundos que faltan para poder
   *     intentar de nuevo; null si no es un 429 o la respuesta no lo dice.
   * @param {unknown} [details.cause] Error original, para depurar.
   */
  constructor(message, { status, code, fields = {}, data = null, retryAfter = null, cause }) {
    super(message, { cause });
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.fields = fields;
    this.data = data;
    this.retryAfter = retryAfter;
  }
}

/**
 * Guarda el token CSRF que llevarán los pedidos que cambian datos.
 *
 * @param {string} token
 */
export function setCsrfToken(token) {
  csrfToken = token;
}

/**
 * Borra el token: los pedidos dejan de llevarlo.
 */
export function clearCsrfToken() {
  csrfToken = null;
}

/**
 * @param {string} method
 * @param {boolean} hasBody
 * @returns {Record<string, string>}
 */
function buildHeaders(method, hasBody) {
  const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
  if (hasBody) headers['Content-Type'] = 'application/json';
  if (csrfToken && CSRF_METHODS.includes(method)) headers[CSRF_HEADER] = csrfToken;
  return headers;
}

/**
 * Hace el pedido y lee el texto de la respuesta. Las dos cosas van juntas
 * porque la conexión también se puede cortar a mitad de la lectura.
 *
 * @param {string} url
 * @param {RequestInit} init
 * @returns {Promise<{response: Response, text: string}>}
 * @throws {ApiError} Con status 0 si no hubo conexión.
 */
async function send(url, init) {
  try {
    const response = await fetch(url, init);
    return { response, text: await response.text() };
  } catch (cause) {
    throw new ApiError(CONNECTION_MESSAGE, { status: 0, code: 'connection_failed', cause });
  }
}

/**
 * @param {string} text
 * @returns {*} El cuerpo, o null si no es JSON, como una página de error del
 *     servidor web.
 */
function parseJson(text) {
  try {
    return JSON.parse(text);
  } catch {
    return null;
  }
}

/**
 * @param {Response} response
 * @returns {number|null} Segundos de Retry-After, o null si no es un 429 o el
 *     encabezado falta o no es un número.
 */
function readRetryAfter(response) {
  if (response.status !== 429) return null;
  const value = response.headers.get('Retry-After') ?? '';
  // El estándar también permite una fecha; la API siempre manda segundos.
  return /^\d+$/.test(value) ? Number(value) : null;
}

/**
 * @param {Response} response
 * @param {*} data Cuerpo ya leído.
 * @returns {ApiError}
 */
function createResponseError(response, data) {
  const error = data?.error;
  return new ApiError(error?.message ?? UNEXPECTED_MESSAGE, {
    status: response.status,
    code: error?.code ?? 'unexpected_response',
    fields: error?.fields,
    data,
    retryAfter: readRetryAfter(response),
  });
}

/**
 * Hace un pedido a la API.
 *
 * Un 401 además dispara api:unauthorized en document. Quien lo escuche debe
 * revisar que no esté ya en la página de ingreso antes de redirigir.
 *
 * @param {string} endpoint Ruta sin /api y con barra inicial: /productions.
 * @param {object} [options]
 * @param {'GET'|'POST'|'PATCH'} [options.method] Por defecto, GET.
 * @param {*} [options.body] Datos que se envían como JSON.
 * @returns {Promise<{data: *, meta?: object}|null>} El cuerpo completo, con
 *     meta en las listas; null si la respuesta es 204.
 * @throws {ApiError}
 */
export async function api(endpoint, { method = 'GET', body } = {}) {
  const hasBody = body !== undefined;
  const { response, text } = await send(`${window.__API_BASE__ ?? DEFAULT_BASE}${endpoint}`, {
    method,
    headers: buildHeaders(method, hasBody),
    body: hasBody ? JSON.stringify(body) : undefined,
    // Envía la cookie de la sesión, y solo a este mismo sitio.
    credentials: 'same-origin',
  });

  if (response.status === 204) return null;

  const data = parseJson(text);
  if (response.status === 401) document.dispatchEvent(new CustomEvent('api:unauthorized'));
  // Un 200 que no es JSON también es una falla: sin esto, la página lo
  // tomaría como una respuesta vacía.
  if (!response.ok || data === null) throw createResponseError(response, data);
  return data;
}

/**
 * Lee datos.
 *
 * @param {string} endpoint
 * @returns {Promise<{data: *, meta?: object}|null>}
 */
api.get = (endpoint) => api(endpoint);

/**
 * Crea un registro o ejecuta una acción, como anular.
 *
 * @param {string} endpoint
 * @param {*} [body]
 * @returns {Promise<{data: *}|null>}
 */
api.post = (endpoint, body) => api(endpoint, { method: 'POST', body });

/**
 * Edita un registro.
 *
 * @param {string} endpoint
 * @param {object} body Solo los campos que cambian.
 * @returns {Promise<{data: *}|null>}
 */
api.patch = (endpoint, body) => api(endpoint, { method: 'PATCH', body });
