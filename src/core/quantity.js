// Cantidades como las lee una persona.

/**
 * Escribe una cantidad de la API con coma y sin los ceros que no dicen nada: "12.50"
 * es "12,5" y "12.00" es "12". Trabaja con el texto: Number podría cambiar la cantidad.
 *
 * @param {string} quantity Con punto, como la da la API.
 * @returns {string}
 */
export function formatQuantity(quantity) {
  const [whole, decimals = ''] = quantity.split('.');
  const shownDecimals = decimals.replace(/0+$/, '');
  return shownDecimals === '' ? whole : `${whole},${shownDecimals}`;
}

/**
 * Escribe la cantidad con su unidad, como «12,5 L».
 *
 * @param {Pick<import('../api/productions.js').Production, 'quantity'|'unit'>} production
 * @returns {string}
 */
export function formatAmount({ quantity, unit }) {
  return `${formatQuantity(quantity)} ${unit.symbol}`;
}

/**
 * Dice si dos cantidades son la misma aunque se escriban distinto, como 12.5 y 12.50.
 *
 * @param {string} text Lo que escribió la persona, con punto. Si no es un número, no es
 *     igual a ninguna.
 * @param {string} quantity Con punto, como la da la API.
 * @returns {boolean}
 */
export function isSameQuantity(text, quantity) {
  return /^\d+(\.\d+)?$/.test(text) && formatQuantity(text) === formatQuantity(quantity);
}
