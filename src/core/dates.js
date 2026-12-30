// Fechas en la hora del colegio.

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
