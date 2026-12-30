// Página para registrar una producción. Al guardar se queda aquí, lista para registrar
// otra, y ofrece repetir una de las últimas.
import { listAllPages } from '../api/all-pages.js';
import { listProducts } from '../api/catalogs.js';
import { createProduction, listPeople } from '../api/productions.js';
import { ProductionForm } from '../components/production-form.js';
import { RecentProductions } from '../components/recent-productions.js';
import { getErrorMessage, isSessionOver } from '../components/record-list.js';
import { createNode } from '../core/dom.js';
import { guardPage } from '../core/guard.js';
import { renderIcons } from '../core/icons.js';
import { initLogout } from '../core/logout.js';
import { initMobileMenu } from '../core/mobile-menu.js';
import { paths } from '../core/paths.js';
import { formatAmount } from '../core/quantity.js';

const LOAD_ERROR = 'No se pudieron cargar los datos del formulario. Intente de nuevo.';

const title = document.querySelector('#register-title');
const loading = document.querySelector('#register-loading');
const errorBox = document.querySelector('#register-error');
const errorMessage = document.querySelector('#register-error-message');
const retryButton = document.querySelector('#register-retry');
const content = document.querySelector('#register-content');
const notice = document.querySelector('#register-notice');
const formContainer = document.querySelector('#register-form');

/** @typedef {import('../api/productions.js').Production} Production */

function hideNotice() {
  notice.hidden = true;
  notice.textContent = '';
}

/**
 * Lleva el foco al aviso: queda a la vista aunque el formulario sea largo.
 *
 * @param {boolean} isSuccess
 * @param {...(Node|string)} content
 */
function showNotice(isSuccess, ...content) {
  notice.classList.toggle('message--success', isSuccess);
  notice.classList.toggle('register__notice--info', !isSuccess);
  notice.hidden = false;
  notice.replaceChildren(...content);
  notice.focus();
}

/**
 * @param {Production} production
 * @returns {string}
 */
function getSavedText(production) {
  const { code, product, section } = production;
  const amount = formatAmount(production);
  return `Guardada con el código ${code}: ${product.name}, ${amount}, sección ${section.name}.`;
}

/**
 * @param {Production} production
 */
function showSaved(production) {
  const link = createNode('a', 'register__notice-link', 'Ver el registro');
  link.href = paths.production(production.id);
  showNotice(true, getSavedText(production), ' ', link);
}

/**
 * @param {string[]} labels Campos que quedaron vacíos.
 * @returns {string}
 */
function getMissingText(labels) {
  const names = labels.map((label) => label.toLowerCase()).join(', ');
  return `Falta completar: ${names}. Lo de ese registro ya no está activo, es de otro año o cambió de unidad.`;
}

/**
 * Muestra el formulario y las producciones recientes.
 *
 * @param {import('../api/auth.js').User} user
 * @param {import('../api/catalogs.js').Product[]} products
 * @param {import('../api/productions.js').Person[]} people
 */
function showContent(user, products, people) {
  const form = new ProductionForm({
    user,
    products,
    people,
    submitText: 'Registrar producción',
    busyText: 'Guardando…',
    errorText: 'No se pudo registrar la producción. Intente de nuevo.',
    async save(data) {
      // El aviso anterior no debe verse junto a un intento nuevo.
      hideNotice();
      recent.setBusy(true);
      try {
        return await createProduction(data);
      } finally {
        recent.setBusy(false);
      }
    },
    onSaved(production) {
      form.clearForNext();
      showSaved(production);
      recent.load();
    },
  });

  const recent = new RecentProductions({
    section: document.querySelector('#recent-productions'),
    list: document.querySelector('#recent-productions-list'),
    personId: user.id,
    async onSelect(production) {
      hideNotice();
      const missing = await form.fill(production);
      if (missing.length > 0) showNotice(false, getMissingText(missing));
      else form.focusQuantity();
    },
  });

  formContainer.append(form.element);
  document.querySelector('#register-author').textContent =
    `La registra ${user.full_name}. Después puede editarla.`;
  content.hidden = false;
  recent.load();
}

/**
 * Pide lo que ofrecen los select. Las secciones las pide el formulario, según la fecha.
 *
 * @param {import('../api/auth.js').User} user
 * @returns {Promise<boolean>} false si no se pudo cargar: el error queda a la vista.
 */
async function load(user) {
  errorBox.hidden = true;
  errorMessage.textContent = '';
  loading.hidden = false;

  try {
    const [products, people] = await Promise.all([
      listAllPages(listProducts, { is_active: true }),
      listAllPages(listPeople, { is_active: true }),
    ]);
    showContent(user, products, people);
    return true;
  } catch (error) {
    if (isSessionOver(error)) return false;
    errorBox.hidden = false;
    errorMessage.textContent = getErrorMessage(error, LOAD_ERROR);
    return false;
  } finally {
    loading.hidden = true;
  }
}

const user = await guardPage();
renderIcons();
initLogout();
initMobileMenu();
retryButton.addEventListener('click', async () => {
  // El botón se oculta: sin esto, el foco se perdería.
  title.focus();
  if (!(await load(user))) retryButton.focus();
});
await load(user);
