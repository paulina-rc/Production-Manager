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
  newPassword: () => '/app/new-password.html',
  reports: () => '/app/reports.html',
};

// A dónde se va después de ingresar. Es temporal: apunta al perfil hasta que
// exista la página de inicio; la rama feat/home lo cambia a paths.home().
export const afterLogin = paths.profile();
