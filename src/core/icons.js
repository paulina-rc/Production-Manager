// Íconos del sistema: cambia cada elemento con data-icon por su SVG de Lucide.
//
// Se importan uno por uno para que Vite deje fuera del sitio los que no se
// usan: el paquete trae más de mil.
import {
  ArrowLeft,
  Ban,
  ChartColumn,
  Check,
  ChevronLeft,
  ChevronRight,
  Circle,
  CircleCheck,
  CirclePlus,
  CircleUser,
  ClipboardList,
  Clock,
  Copy,
  createElement,
  Ellipsis,
  Eye,
  EyeOff,
  GraduationCap,
  House,
  Lock,
  LogOut,
  Mail,
  Menu,
  Package,
  Pencil,
  Plus,
  Search,
  SlidersHorizontal,
  Users,
  X,
} from 'lucide';

// El nombre dice para qué se usa el ícono, no qué dibuja. Así se puede
// cambiar un dibujo aquí sin tocar las páginas.
const ICONS = {
  home: House,
  productions: ClipboardList,
  register: CirclePlus,
  reports: ChartColumn,
  products: Package,
  sections: GraduationCap,
  users: Users,
  profile: CircleUser,
  search: Search,
  filters: SlidersHorizontal,
  previous: ChevronLeft,
  next: ChevronRight,
  back: ArrowLeft,
  menu: Menu,
  close: X,
  copy: Copy,
  add: Plus,
  edit: Pencil,
  logout: LogOut,
  more: Ellipsis,
  email: Mail,
  password: Lock,
  'show-password': Eye,
  'hide-password': EyeOff,
  pending: Circle,
  done: CircleCheck,
  'status-active': Check,
  'status-temporary': Clock,
  'status-inactive': Ban,
  'status-registered': Check,
  'status-edited': Pencil,
};

/**
 * Crea el SVG de un ícono con el DOM, sin HTML en texto.
 * Lucide ya usa currentColor, así que toma el color del texto.
 *
 * @param {Array} icon Dibujo importado de Lucide.
 * @param {string|null} className Clases del elemento original, si tenía.
 * @returns {SVGElement}
 */
function createIcon(icon, className) {
  return createElement(icon, {
    // Con null, Lucide omite el atributo: el tamaño lo ponen los estilos.
    width: null,
    height: null,
    class: className,
    // El ícono es decorativo: el nombre accesible lo da el texto o el
    // aria-label del botón o enlace.
    'aria-hidden': 'true',
  });
}

/**
 * Reemplaza por su SVG cada elemento con data-icon que esté dentro de root.
 * Conserva las clases. Un nombre desconocido se avisa en la consola y su
 * elemento queda igual, para que un error de escritura no rompa la página.
 *
 * @param {Document|Element} root Dónde buscar; por defecto, toda la página.
 */
export function renderIcons(root = document) {
  for (const element of root.querySelectorAll('[data-icon]')) {
    const name = element.dataset.icon;
    if (!Object.hasOwn(ICONS, name)) {
      console.warn(`Ícono desconocido: ${name}`);
      continue;
    }
    element.replaceWith(createIcon(ICONS[name], element.getAttribute('class')));
  }
}
