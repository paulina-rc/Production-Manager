// Los roles de una cuenta, con el nombre y la descripción que se ven en pantalla.

// En el orden en que se ofrecen. Lo que puede hacer cada uno está en docs/permisos.md.
export const ROLES = [
  {
    value: 'professor',
    label: 'Profesor',
    description: 'Registra producciones y corrige las propias.',
  },
  {
    value: 'administration',
    label: 'Administración',
    description: 'Registra, corrige todos los registros y ve los reportes.',
  },
  { value: 'admin', label: 'Admin', description: 'Ve y administra todo.' },
];

/**
 * @param {'admin'|'professor'|'administration'} value El que usa la API.
 * @returns {{value: string, label: string, description: string}}
 */
export function getRole(value) {
  return ROLES.find((role) => role.value === value);
}
