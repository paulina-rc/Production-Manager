// Página de secciones: muestra las de un curso lectivo. Todos las ven; Admin además
// agrega, edita, activa y desactiva.
import { listSections, updateSection } from '../api/catalogs.js';
import { createActions, createActiveStatus } from '../components/catalog-actions.js';
import { RecordList } from '../components/record-list.js';
import { showSectionDialog } from '../components/section-dialog.js';
import { FIRST_YEAR, getCostaRicaYear } from '../core/dates.js';
import { createNode } from '../core/dom.js';
import { guardPage } from '../core/guard.js';
import { renderIcons } from '../core/icons.js';
import { initLogout } from '../core/logout.js';
import { initMobileMenu } from '../core/mobile-menu.js';

const yearGroup = document.querySelector('#sections-years');
const thisYear = getCostaRicaYear();

/**
 * @param {import('../api/catalogs.js').Section} section
 * @returns {HTMLElement}
 */
function createSectionStatus({ is_active: isActive }) {
  return createActiveStatus(isActive, isActive ? 'Activa' : 'Inactiva');
}

/**
 * Da la cantidad de producciones para la tarjeta, como «3 registros».
 *
 * @param {import('../api/catalogs.js').Section} section
 * @returns {string}
 */
function getRecordsText({ production_count: count }) {
  if (count === 0) return 'Sin registros';
  return `${count} ${count === 1 ? 'registro' : 'registros'}`;
}

/**
 * @param {import('../api/catalogs.js').Section} section
 * @returns {import('../components/record-list.js').ListAction[]}
 */
function getSectionActions(section) {
  return createActions(section, {
    edit: {
      errorText: 'No se pudo editar la sección. Intente de nuevo.',
      async run({ button }) {
        const saved = await showSectionDialog({
          section,
          schoolYear: section.school_year,
          opener: button,
        });
        return saved && `Sección ${saved.name} guardada.`;
      },
    },
    changeStatus: {
      errorText: 'No se pudo cambiar la sección. Intente de nuevo.',
      async run({ setBusy }) {
        setBusy(true);
        await updateSection(section.id, { is_active: !section.is_active });
        return `Sección ${section.name} ${section.is_active ? 'desactivada' : 'activada'}.`;
      },
    },
  });
}

/**
 * @param {number} year
 * @param {boolean} isAdmin
 * @returns {import('../components/record-list.js').ListView<import('../api/catalogs.js').Section>}
 */
function createYearView(year, isAdmin) {
  return {
    caption: `Secciones de ${year}`,
    columns: ['Sección', 'Registros', 'Estado'],
    loadingText: 'Cargando las secciones…',
    emptyText: `Todavía no hay secciones de ${year}.`,
    errorText: 'No se pudieron cargar las secciones. Intente de nuevo.',
    getNoticeText: (shown, total) => `Se muestran las primeras ${shown} secciones de ${total}.`,
    load: (perPage) => listSections({ school_year: year, per_page: perPage }),
    getName: (section) => section.name,
    createCells: (section) => [
      createNode('td', 'sections__count', String(section.production_count)),
      createNode('td', '', createSectionStatus(section)),
    ],
    createCardDetails: (section) => [
      createNode('p', 'record-list__card-detail', getRecordsText(section)),
      createSectionStatus(section),
    ],
    getActions: isAdmin ? getSectionActions : undefined,
  };
}

/**
 * @param {number} year
 * @returns {HTMLButtonElement}
 */
function createYearButton(year) {
  const button = createNode('button', 'segmented__option', String(year));
  button.type = 'button';
  button.addEventListener('click', () => changeYear(year));
  return button;
}

/**
 * El curso lectivo elegido va en la dirección, para conservarlo al recargar.
 *
 * @returns {number} El año actual si la dirección trae uno que no está entre los
 *     botones.
 */
function readYear() {
  const value = new URLSearchParams(location.search).get('year');
  const isOption = [...yearGroup.children].some((button) => button.textContent === value);
  return isOption ? Number(value) : thisYear;
}

/**
 * @param {number} year
 */
function saveYear(year) {
  const url = new URL(location.href);
  url.searchParams.set('year', year);
  // Reemplaza la dirección: el botón de atrás sale de la página en vez de recorrer
  // los años.
  history.replaceState(history.state, '', url);
}

// Los que acepta la API: el último es el año siguiente al actual.
for (let year = FIRST_YEAR; year <= thisYear + 1; year += 1) {
  yearGroup.append(createYearButton(year));
}

const isAdmin = (await guardPage()).role === 'admin';
// Después de la guardia, que quita el botón de crear si la persona no es Admin.
const createButton = document.querySelector('#list-create');
const list = new RecordList();

/**
 * @param {number} year
 * @returns {Promise<void>} Termina con la lista cargada, o con el error a la vista.
 */
async function showYear(year) {
  for (const button of yearGroup.children) {
    const isSelected = button.textContent === String(year);
    button.setAttribute('aria-pressed', String(isSelected));
    // Con muchos años, el elegido puede quedar fuera de la vista.
    if (isSelected) button.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  }
  await list.show(createYearView(year, isAdmin));
}

/**
 * @param {number} year
 */
function changeYear(year) {
  if (year === readYear()) return;
  saveYear(year);
  showYear(year);
}

/**
 * Agrega una sección al curso lectivo que se está viendo.
 */
function addSection() {
  const schoolYear = readYear();
  list.add({
    errorText: 'No se pudo agregar la sección. Intente de nuevo.',
    async run({ button }) {
      const saved = await showSectionDialog({ schoolYear, opener: button });
      return saved && `Sección ${saved.name} agregada.`;
    },
  });
}

renderIcons();
initLogout();
initMobileMenu();
createButton?.addEventListener('click', addSection);
await showYear(readYear());
