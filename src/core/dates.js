// Fechas en la hora del colegio.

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
