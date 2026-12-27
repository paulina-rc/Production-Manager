// Rutas de las páginas del sistema. Los enlaces salen de aquí para que mover
// una página sea cambiar una sola línea.

export const paths = {
  login: () => '/',
  home: () => '/app/home.html',
  productions: () => '/app/productions.html',

  /**
   * @param {number|string} id Identificador del registro, no su código PM.
   * @returns {string}
   */
  production: (id) => `/app/production.html?id=${encodeURIComponent(id)}`,

  register: () => '/app/register.html',
  products: () => '/app/products.html',
  sections: () => '/app/sections.html',
  users: () => '/app/users.html',
  profile: () => '/app/profile.html',
  reports: () => '/app/reports.html',
};
