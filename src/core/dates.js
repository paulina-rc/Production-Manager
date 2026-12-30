// Fechas en la hora del colegio.

/** El primer curso lectivo. La API no acepta secciones de uno anterior. */
export const FIRST_YEAR = 2026;

const DATE_TIME_FORMAT = new Intl.DateTimeFormat('es-CR', {
  timeZone: 'America/Costa_Rica',
  year: 'numeric',
  month: 'short',
  day: 'numeric',
  hour: 'numeric',
  minute: '2-digit',
  hour12: true,
});

/**
 * Da el año actual en Costa Rica.
 *
 * No usa getFullYear(), que da el año de la zona horaria del equipo: el 31 de
 * diciembre, en un equipo con otra hora, la página podría mostrar otro curso
 * lectivo. La API también calcula el año con la hora de Costa Rica.
 *
 * @returns {number}
 */
export function getCostaRicaYear() {
  const formatter = new Intl.DateTimeFormat('en-US', {
    timeZone: 'America/Costa_Rica',
    year: 'numeric',
  });
  return Number(formatter.format(new Date()));
}

/**
 * @param {Date} date
 * @returns {Record<Intl.DateTimeFormatPartTypes, string>} Cada parte de la fecha, en
 *     hora de Costa Rica.
 */
function getDateParts(date) {
  const parts = DATE_TIME_FORMAT.formatToParts(date);
  return Object.fromEntries(parts.map(({ type, value }) => [type, value]));
}

/**
 * Escribe una fecha con hora como «Hoy, 7:58 a. m.» o «21 dic, 4:12 p. m.», en hora
 * de Costa Rica. El año solo va si no es el actual: «21 dic 2026, 4:12 p. m.».
 *
 * @param {string} utcTime La que da la API, como 2026-12-21T22:12:00Z.
 * @returns {string}
 */
export function formatDateTime(utcTime) {
  const { day, month, year, hour, minute, dayPeriod } = getDateParts(new Date(utcTime));
  const today = getDateParts(new Date());
  // Con espacios que no se cortan: «a. m.» no queda en dos líneas.
  const time = `${hour}:${minute} ${dayPeriod}`.replace(/\s/g, '\u00a0');

  if (year !== today.year) return `${day} ${month} ${year}, ${time}`;
  if (month === today.month && day === today.day) return `Hoy, ${time}`;
  return `${day} ${month}, ${time}`;
}

const DAY_MS = 24 * 60 * 60 * 1000;

const DAY_FORMAT = new Intl.DateTimeFormat('es-CR', {
  timeZone: 'UTC',
  weekday: 'long',
  day: 'numeric',
  month: 'short',
});

const LONG_DAY_FORMAT = new Intl.DateTimeFormat('es-CR', {
  timeZone: 'UTC',
  day: 'numeric',
  month: 'long',
  year: 'numeric',
});

/**
 * Convierte un día en una hora con la que se puede calcular. Siempre en UTC: con la
 * hora de Costa Rica, un día escrito en YYYY-MM-DD daría el anterior.
 *
 * @param {string} day En YYYY-MM-DD.
 * @returns {Date}
 */
function parseDay(day) {
  return new Date(`${day}T00:00:00Z`);
}

/**
 * @param {string} day En YYYY-MM-DD.
 * @returns {string} El día anterior, igual.
 */
function getPreviousDay(day) {
  return new Date(parseDay(day).getTime() - DAY_MS).toISOString().slice(0, 10);
}

/**
 * Da el día de hoy en Costa Rica, sin depender de la zona horaria del equipo.
 *
 * @returns {string} En YYYY-MM-DD, como lo usa la API.
 */
export function getToday() {
  const formatter = new Intl.DateTimeFormat('en-US', {
    timeZone: 'America/Costa_Rica',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  });
  const parts = formatter.formatToParts(new Date()).map(({ type, value }) => [type, value]);
  const { year, month, day } = Object.fromEntries(parts);
  return `${year}-${month}-${day}`;
}

/**
 * Da los dos últimos días de lunes a viernes, contando hoy.
 *
 * @returns {string[]} En YYYY-MM-DD, primero el más nuevo.
 */
export function getLastWeekdays() {
  const days = [];
  for (let day = getToday(); days.length < 2; day = getPreviousDay(day)) {
    const isWeekend = [0, 6].includes(parseDay(day).getUTCDay());
    if (!isWeekend) days.push(day);
  }
  return days;
}

/**
 * Escribe un día como «Hoy», «Ayer» o «Viernes 8 ene».
 *
 * @param {string} day En YYYY-MM-DD.
 * @returns {string}
 */
export function formatDay(day) {
  const today = getToday();
  if (day === today) return 'Hoy';
  if (day === getPreviousDay(today)) return 'Ayer';

  const parts = DAY_FORMAT.formatToParts(parseDay(day)).map(({ type, value }) => [type, value]);
  const { weekday, day: number, month } = Object.fromEntries(parts);
  return `${weekday[0].toUpperCase()}${weekday.slice(1)} ${number} ${month}`;
}

/**
 * Escribe un día como 21/12/2026. Trabaja con el texto: convertido con la hora local,
 * en Costa Rica daría el día anterior.
 *
 * @param {string} day En YYYY-MM-DD.
 * @returns {string}
 */
export function formatShortDay(day) {
  return day.split('-').reverse().join('/');
}

/**
 * Escribe un día completo, como «18 de diciembre de 2026».
 *
 * @param {string} day En YYYY-MM-DD.
 * @returns {string}
 */
export function formatLongDay(day) {
  return LONG_DAY_FORMAT.format(parseDay(day));
}

/**
 * Dice si un texto es un día que existe, con el año completo. Mientras se escribe un año,
 * el campo de fecha ya da un valor, como 0002-03-08: ese todavía no sirve.
 *
 * @param {string} text
 * @returns {boolean}
 */
export function isCompleteDay(text) {
  if (!/^[1-9]\d{3}-\d{2}-\d{2}$/.test(text)) return false;
  const date = parseDay(text);
  // Un 31 de febrero pasa a marzo, y un mes 13 no da una fecha.
  return !Number.isNaN(date.getTime()) && date.toISOString().startsWith(text);
}
