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
