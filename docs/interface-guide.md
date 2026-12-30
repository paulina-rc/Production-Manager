# Guía de la interfaz

Esta guía explica con qué piezas se construyen las páginas de Control de Producciones: estilos, íconos, rutas y pedidos a la API. Es una referencia para quien programa una página.

Describe solo lo que ya existe. Los textos de los ejemplos son de muestra.

## Contenido

1. [Estructura de archivos](#1-estructura-de-archivos)
2. [Variables de diseño](#2-variables-de-diseño)
3. [Tipografía](#3-tipografía)
4. [Componentes](#4-componentes)
5. [Íconos](#5-íconos)
6. [Rutas](#6-rutas)
7. [Cliente HTTP](#7-cliente-http)
8. [Sesión en las páginas](#8-sesión-en-las-páginas)
9. [Decisiones de diseño](#9-decisiones-de-diseño)

## 1. Estructura de archivos

### `src/css/`

Todas las páginas enlazan `main.css`:

```html
<link rel="stylesheet" href="/src/css/main.css" />
```

| Archivo           | Qué hace                                                                       |
| ----------------- | ------------------------------------------------------------------------------ |
| `main.css`        | Entrada de estilos: importa los demás en orden                                 |
| `base.css`        | Reinicio, texto, enlaces, foco y movimiento reducido; trae la letra y `tokens` |
| `fonts.css`       | Carga la letra, instalada en el proyecto                                       |
| `tokens.css`      | Variables de diseño: colores, letra, medidas y capas                           |
| `buttons.css`     | Botones                                                                        |
| `segmented.css`   | Botones juntos para elegir una opción                                          |
| `fields.css`      | Campos de formulario y casillas                                                |
| `table.css`       | Tablas y etiquetas de estado                                                   |
| `record-list.css` | Lista de una página, en tabla o en tarjetas                                    |
| `pagination.css`  | Botones para pasar de página                                                   |
| `user-card.css`   | Tarjeta de una persona y círculo con sus iniciales                             |
| `dialog.css`      | Diálogo modal                                                                  |
| `message.css`     | Mensajes dentro de la página y toast                                           |
| `sidebar.css`     | Estructura de las páginas internas y menú lateral                              |
| `mobile-nav.css`  | Barra de arriba, menú de celular y panel de «Más»                              |
| `guard.css`       | Oculta las páginas internas mientras se revisa la sesión                       |
| `access.css`      | Pantallas de acceso, y campos y requisitos de contraseña                       |
| `profile.css`     | Lo propio de la página de perfil                                               |
| `users.css`       | Lo propio de la lista de cuentas, el panel de una cuenta y sus diálogos        |
| `products.css`    | Lo propio de las listas de productos y de unidades                             |
| `sections.css`    | Lo propio de la lista de secciones                                             |
| `register.css`    | Lo propio de la página para registrar una producción y de su formulario        |
| `productions.css` | Lo propio de la lista de producciones y de sus filtros                         |
| `production.css`  | Lo propio de la página de una producción                                       |

Un archivo nuevo se importa en `main.css`, después de `base.css`. Las excepciones son `profile.css`, `users.css`, `products.css`, `sections.css`, `register.css`, `productions.css` y `production.css`, que no sirven para todas: cada página enlaza el suyo después de `main.css`. `app/production.html` enlaza también `register.css`, por los estilos del formulario.

### `src/core/`

| Archivo          | Exporta                                                                                                                                            | Qué hace                                                                                                                                                                      |
| ---------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `icons.js`       | `renderIcons`                                                                                                                                      | Cambia cada elemento con `data-icon` por su SVG                                                                                                                               |
| `paths.js`       | `paths`, `afterLogin`                                                                                                                              | Da la ruta de cada página y la de después de ingresar                                                                                                                         |
| `guard.js`       | `guardPage`                                                                                                                                        | Muestra una página interna solo si hay sesión                                                                                                                                 |
| `logout.js`      | `initLogout`                                                                                                                                       | Activa los botones de cerrar sesión                                                                                                                                           |
| `dom.js`         | `createNode`                                                                                                                                       | Crea un elemento con sus clases y su contenido                                                                                                                                |
| `dates.js`       | `FIRST_YEAR`, `getCostaRicaYear`, `formatDateTime`, `getToday`, `getLastWeekdays`, `formatDay`, `formatShortDay`, `formatLongDay`, `isCompleteDay` | Tiene el primer curso lectivo, da el año, el día de hoy y los dos últimos días hábiles, escribe un día o una fecha con hora, en hora de Costa Rica, y revisa si un día existe |
| `quantity.js`    | `formatQuantity`, `formatAmount`, `isSameQuantity`                                                                                                 | Escribe una cantidad con coma y sin ceros de más, sola o con su unidad, y dice si dos son la misma                                                                            |
| `roles.js`       | `ROLES`, `getRole`                                                                                                                                 | Los roles, con su nombre y su descripción                                                                                                                                     |
| `sidebar.js`     | `initSidebar`                                                                                                                                      | Pliega y despliega el menú lateral, y guarda la elección                                                                                                                      |
| `mobile-menu.js` | `initMobileMenu`                                                                                                                                   | Abre y cierra el panel «Más» del menú de celular                                                                                                                              |

### `src/api/`

| Archivo          | Exporta                                                                                  | Qué hace                                                               |
| ---------------- | ---------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| `http.js`        | `api`, `ApiError`, `setCsrfToken`, `clearCsrfToken`                                      | Hace los pedidos a la API y convierte las fallas en `ApiError`         |
| `auth.js`        | `login`, `current`, `changePassword`, `logout`                                           | Inicia y cierra la sesión, da el usuario actual y cambia la contraseña |
| `users.js`       | `listUsers`, `createUser`, `getUser`, `updateUser`, `resetUserPassword`                  | Lista, crea y edita cuentas, y genera contraseñas temporales           |
| `catalogs.js`    | `listUnits`, `createUnit`, `updateUnit` y las mismas tres de `Product` y `Section`       | Lista, crea y edita unidades, productos y secciones                    |
| `productions.js` | `listProductions`, `getProduction`, `createProduction`, `updateProduction`, `listPeople` | Lista, da, registra y edita producciones, y lista las personas         |
| `all-pages.js`   | `listAllPages`                                                                           | Trae una lista completa, página por página                             |
| `query.js`       | `buildQuery`                                                                             | Arma la consulta de una lista, sin los filtros vacíos                  |

Solo los archivos de `src/api/` llaman a la API, y siempre por `http.js`.

### `src/components/`

| Archivo                        | Exporta                                                                                                        | Qué hace                                                            |
| ------------------------------ | -------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------- |
| `password-toggle.js`           | `addPasswordToggle`                                                                                            | Agrega el botón para ver u ocultar una contraseña                   |
| `password-form.js`             | `initPasswordForm`                                                                                             | Activa el formulario para cambiar la contraseña propia              |
| `modal.js`                     | `openModal`                                                                                                    | Abre un diálogo, mantiene el foco adentro y lo cierra               |
| `form-dialog.js`               | `openFormDialog`, `createField`                                                                                | Diálogo con un formulario, para crear o editar                      |
| `form-fields.js`               | `createField`, `showFieldErrors`, `clearFieldError`                                                            | Arma los campos de un formulario y pone o quita sus errores         |
| `confirm-dialog.js`            | `openConfirmDialog`                                                                                            | Diálogo para confirmar una acción delicada                          |
| `record-list.js`               | `RecordList`, `createStatus`, `getErrorMessage`, `isSessionOver`                                               | Lista de una página: la carga, la muestra y hace sus acciones       |
| `user-card.js`                 | `createCardHeader`, `createInitials`, `createUserStatus`, `createUserData`, `getLastLogin`, `getLastLoginText` | Las partes de la tarjeta de una persona                             |
| `user-panel.js`                | `UserPanel`                                                                                                    | Panel para ver y editar una cuenta                                  |
| `catalog-actions.js`           | `createActions`, `createActiveStatus`                                                                          | Las acciones y el estado de cada fila en los catálogos              |
| `product-dialog.js`            | `showProductDialog`                                                                                            | Diálogo para agregar o editar un producto                           |
| `unit-dialog.js`               | `showUnitDialog`                                                                                               | Diálogo para agregar o editar una unidad                            |
| `section-dialog.js`            | `showSectionDialog`                                                                                            | Diálogo para agregar o editar una sección                           |
| `create-user-dialog.js`        | `showCreateUser`                                                                                               | Diálogo para crear una cuenta                                       |
| `temporary-password-dialog.js` | `showTemporaryPassword`                                                                                        | Diálogo que muestra una contraseña temporal una sola vez            |
| `deactivate-user-dialog.js`    | `confirmDeactivation`                                                                                          | Diálogo para confirmar que se desactiva una cuenta                  |
| `production-form.js`           | `ProductionForm`                                                                                               | Formulario para registrar o editar una producción                   |
| `production-editor.js`         | `ProductionEditor`                                                                                             | Edita una producción y manda solo lo que cambió                     |
| `production-status.js`         | `createProductionStatus`                                                                                       | Etiqueta de estado de una producción                                |
| `date-choice.js`               | `createDateChoice`                                                                                             | Campo para elegir el día: los dos últimos días hábiles u otra fecha |
| `recent-productions.js`        | `RecentProductions`                                                                                            | Las últimas producciones de la persona, para repetir una            |
| `production-filters.js`        | `ProductionFilters`, `readFilters`, `FILTER_NAMES`                                                             | Filtros de la lista de producciones                                 |
| `pagination.js`                | `Pagination`                                                                                                   | Botones para pasar de una página a otra                             |

### `src/pages/`

| Archivo           | Página                  | Qué hace                                                                       |
| ----------------- | ----------------------- | ------------------------------------------------------------------------------ |
| `login.js`        | `index.html`            | Inicia la sesión y muestra los errores                                         |
| `new-password.js` | `app/new-password.html` | Cambia la contraseña temporal                                                  |
| `profile.js`      | `app/profile.html`      | Muestra la tarjeta de la persona y cambia su contraseña                        |
| `users.js`        | `app/users.html`        | Lista las cuentas, las crea y abre el panel de cada una                        |
| `products.js`     | `app/products.html`     | Lista los productos y las unidades, los agrega, edita, activa y desactiva      |
| `sections.js`     | `app/sections.html`     | Lista las secciones de un curso lectivo, las agrega, edita, activa y desactiva |
| `register.js`     | `app/register.html`     | Registra una producción y ofrece repetir una reciente                          |
| `productions.js`  | `app/productions.html`  | Lista las producciones, con filtros y páginas                                  |
| `production.js`   | `app/production.html`   | Muestra una producción y la edita                                              |

## 2. Variables de diseño

Están en `src/css/tokens.css`. Se usan con `var(--nombre)`. Si un color o una medida tiene variable, se usa la variable y no el valor.

### Colores

| Variable                 | Valor                 | Uso                                                                                        |
| ------------------------ | --------------------- | ------------------------------------------------------------------------------------------ |
| `--color-sidebar`        | `#2c3520`             | Fondo del menú lateral y del toast                                                         |
| `--color-sidebar-text`   | `#bfc8ae`             | Texto e íconos del menú lateral                                                            |
| `--color-sidebar-active` | `#434f31`             | Página actual y elemento bajo el mouse en el menú lateral                                  |
| `--color-corn`           | `#ebc64e`             | Detalles; no sirve para texto sobre fondo claro                                            |
| `--color-accent`         | `#4f6b16`             | Botón principal y página actual en el menú de celular                                      |
| `--color-accent-hover`   | `#3e5510`             | Botón principal bajo el mouse                                                              |
| `--color-link`           | `#46600f`             | Enlaces                                                                                    |
| `--color-focus`          | `var(--color-accent)` | Contorno de foco sobre fondo claro                                                         |
| `--color-focus-on-dark`  | `var(--color-corn)`   | Contorno de foco sobre fondo oscuro                                                        |
| `--color-background`     | `#f7f7f2`             | Fondo de la página                                                                         |
| `--color-tint`           | `#ebf1da`             | Zonas suaves, como la fila bajo el mouse                                                   |
| `--color-curve-shadow`   | `#d3ddb9`             | Borde claro de la curva en las pantallas de acceso y círculo de las iniciales en una lista |
| `--color-line`           | `#e1e3d9`             | Líneas que separan contenido                                                               |
| `--color-field-border`   | `#8b917d`             | Borde de campos y botones                                                                  |
| `--color-text`           | `#1d2117`             | Texto principal                                                                            |
| `--color-text-secondary` | `#5c6152`             | Texto secundario                                                                           |
| `--color-error`          | `#a3262a`             | Errores y botón de peligro                                                                 |

### Letra

| Variable             | Valor                                               | Uso                                      |
| -------------------- | --------------------------------------------------- | ---------------------------------------- |
| `--font-family`      | `'Schibsted Grotesk Variable', Verdana, sans-serif` | Letra de todo el sistema                 |
| `--font-size-base`   | `15.5px`                                            | Texto normal                             |
| `--font-size-h1`     | `30px`                                              | Título de la página; `26px` hasta 760 px |
| `--font-size-h2`     | `18px`                                              | Título de sección y de diálogo           |
| `--line-height-base` | `1.45`                                              | Alto de línea del texto normal           |

### Medidas y movimiento

| Variable                    | Valor    | Uso                                                            |
| --------------------------- | -------- | -------------------------------------------------------------- |
| `--radius-sm`               | `6px`    | Esquinas de los ítems del menú de celular                      |
| `--radius-md`               | `8px`    | Esquinas de botones, campos, mensajes y enlaces de menú        |
| `--radius-lg`               | `12px`   | Esquinas del toast, de las tarjetas y de la tabla de una lista |
| `--radius-xl`               | `14px`   | Esquinas del diálogo y del panel de «Más»                      |
| `--transition-duration`     | `0.15s`  | Duración de los cambios de color y de ancho                    |
| `--sidebar-width`           | `232px`  | Ancho del menú lateral abierto                                 |
| `--sidebar-width-collapsed` | `68px`   | Ancho del menú lateral plegado                                 |
| `--content-max-width`       | `1400px` | Ancho máximo del contenido, con su relleno                     |

### Capas

De abajo hacia arriba:

| Variable      | Valor | Uso                                       |
| ------------- | ----- | ----------------------------------------- |
| `--z-overlay` | `5`   | Velo que tapa la página con «Más» abierto |
| `--z-topbar`  | `6`   | Menú lateral y menú de celular            |
| `--z-dialog`  | `20`  | Diálogo y el fondo que cubre la página    |
| `--z-sheet`   | `21`  | Panel de «Más»                            |
| `--z-toast`   | `30`  | Toast, que se ve sobre todo lo demás      |

### Pantallas angostas

Los componentes cambian a su versión de celular con `@media (max-width: 759px)`. CSS no acepta variables ahí, así que el número se repite en cada archivo. Las excepciones son el tamaño de `h1` en `tokens.css` y las pantallas de acceso, que cambian en `760px`, y las [listas](#de-tabla-a-tarjetas), que cambian según el espacio que tiene y no según la pantalla.

## 3. Tipografía

La letra es **Schibsted Grotesk** variable, sin cursiva. Va instalada en el proyecto con `@fontsource-variable/schibsted-grotesk`, sin CDN. Verdana la reemplaza mientras carga o si falla.

| Elemento                            | Tamaño                     | Peso                         |
| ----------------------------------- | -------------------------- | ---------------------------- |
| `h1`                                | 30 px; 26 px hasta 760 px  | 600                          |
| `h2` y título del diálogo           | 18 px                      | 600                          |
| Texto normal                        | 15.5 px                    | 400                          |
| Enlaces y botones                   | El del texto que los rodea | 600                          |
| Etiqueta de un campo                | 14 px                      | 500                          |
| Error o ayuda de un campo           | 13 px                      | 400                          |
| Requisito de la contraseña          | 14 px                      | 400                          |
| Encabezado de tabla, en mayúsculas  | 13 px                      | 600                          |
| Etiqueta de estado                  | 12.5 px                    | 600                          |
| Toast                               | 14 px                      | 500                          |
| Nombre en el menú lateral           | 20 px                      | 700                          |
| Nombre en la barra de celular       | 18 px                      | 700                          |
| Enlaces del menú lateral y de «Más» | 14.5 px                    | 400; 600 en la página actual |
| Menú de celular                     | 11 px                      | 500; 600 en la página actual |

## 4. Componentes

### Reglas comunes

- **Foco:** `base.css` dibuja un contorno de 3 px en todo lo que recibe foco con el teclado. No se quita ni se reemplaza. Una zona oscura nueva define `--focus-color: var(--color-focus-on-dark)` en su contenedor.
- **Crear elementos:** `createNode(tag, className, ...children)`, en `src/core/dom.js`. Un texto entra como texto, nunca como HTML.
- **Movimiento:** `base.css` apaga animaciones y transiciones si la persona pidió menos movimiento en su equipo.
- **Área de toque:** los controles nuevos miden al menos 44 px de alto y de ancho.
- **Contraste:** el mínimo es 4.5 para texto, y 3 para el foco y los bordes de los controles. Los valores de esta guía están calculados con los colores de los estilos.
- **Texto de la base o de la persona:** se escribe con `textContent`, nunca con `innerHTML`.

### Botones

| Clase             | Uso                                            |
| ----------------- | ---------------------------------------------- |
| `button`          | Base obligatoria; sola, es el botón secundario |
| `button--primary` | Acción principal                               |
| `button--danger`  | Acción delicada, como anular                   |
| `button--link`    | Acción de poco peso, con aspecto de enlace     |
| `button--icon`    | Botón cuadrado de 44 px, solo con ícono        |

```html
<button type="button" class="button button--primary">Guardar</button>
<a class="button" href="/app/productions.html">Volver</a>
<button type="button" class="button button--icon" aria-label="Buscar">
  <span data-icon="search"></span>
</button>
```

- `<button>` es para acciones y `<a>`, para ir a otra página.
- `button--icon` necesita `aria-label`: el ícono no tiene nombre para el lector de pantalla.
- Para desactivar un `<button>` se usa `disabled`. Un `<a>` lleva `aria-disabled="true"` y va sin `href`; si lo conserva, sigue funcionando con el teclado.
- Contraste del texto blanco: 6.09 en `button--primary` y 7.32 en `button--danger`.

### Campos

| Clase             | Uso                                             |
| ----------------- | ----------------------------------------------- |
| `field`           | Contenedor de una etiqueta y su campo           |
| `field--error`    | Se suma a `field` y pinta el borde de error     |
| `field__error`    | Mensaje de error, debajo del campo              |
| `field__help`     | Ayuda, debajo del campo                         |
| `checkbox`        | Contenedor de una casilla; va en vez de `field` |
| `checkbox__label` | Etiqueta de la casilla, que la contiene         |

`field` sirve para `<input>` de texto, `<select>` y `<textarea>`. No hay estilos comunes para botones de opción; los del rol, en el [diálogo de crear cuenta](#diálogos-de-cuentas), son solo de ese diálogo.

```html
<div class="field field--error">
  <label for="quantity">Cantidad</label>
  <input
    id="quantity"
    name="quantity"
    type="text"
    inputmode="decimal"
    aria-invalid="true"
    aria-describedby="quantity-error"
  />
  <p class="field__error" id="quantity-error">Esta unidad no acepta decimales.</p>
</div>
```

- Cada campo lleva un `<label>` con `for`. El `placeholder` no lo reemplaza.
- Con error, el campo lleva `aria-invalid="true"` y `aria-describedby` con el `id` del mensaje. Al corregirlo se quitan los dos, junto con `field--error`.
- La ayuda también se une al campo con `aria-describedby`. Si hay ayuda y error, lleva los dos `id`.
- Contraste sobre blanco: 7.32 en el texto de error y 3.26 en el borde del campo.

Una casilla usa los mismos `field--error`, `field__error` y `field__help`. Su texto va dentro de la etiqueta, así que también la marca:

```html
<div class="checkbox">
  <label class="checkbox__label">
    <input type="checkbox" name="allows_decimals" aria-describedby="decimals-help" />
    Acepta decimales
  </label>
  <p class="field__help" id="decimals-help">
    Marque esta opción si se puede registrar, por ejemplo, 2,5.
  </p>
</div>
```

### Botones para elegir una opción

Son botones juntos para elegir una opción entre pocas, como la vista de una lista o el curso lectivo.

| Clase               | Uso                                                   |
| ------------------- | ----------------------------------------------------- |
| `segmented`         | Grupo de botones                                      |
| `segmented__option` | Cada botón                                            |
| `segmented--scroll` | Se suma a `segmented` si las opciones pueden no caber |

```html
<div class="segmented" role="group" aria-label="Catálogo">
  <button type="button" class="segmented__option" aria-pressed="true">Productos</button>
  <button type="button" class="segmented__option" aria-pressed="false">Unidades</button>
</div>
```

- El grupo lleva `role="group"` y un `aria-label` que dice qué se elige.
- `aria-pressed` marca el elegido, también para los estilos. Lo actualiza la página.
- `segmented--scroll` desplaza el grupo sin ensanchar la página. Quien lo use deja a la vista el botón elegido.

### Tabla

La única clase es `table`, en el elemento `<table>`.

```html
<table class="table">
  <caption>
    Producciones registradas
  </caption>
  <thead>
    <tr>
      <th scope="col">Código</th>
      <th scope="col">Estado</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td>PM-1171</td>
      <td><span class="status status--registered">Registrado</span></td>
    </tr>
  </tbody>
</table>
```

- Los encabezados llevan `scope="col"`, y la tabla, un `<caption>` o un `aria-label` que diga qué contiene. `<caption>` no tiene estilos propios todavía.
- La fila cambia de color bajo el mouse, pero eso no la hace un control. Para abrir un registro, la fila necesita un enlace o un botón.
- `table` no tiene una versión de celular. La página que la use la cambia por tarjetas donde no cabe, como hacen las [listas](#de-tabla-a-tarjetas), o la pone en un contenedor que se desplace.

### Etiquetas de estado

| Clase                | Estado     | Contraste |
| -------------------- | ---------- | --------- |
| `status--registered` | Registrado | 6.56      |
| `status--edited`     | Editado    | 7.00      |
| `status--voided`     | Anulado    | 6.11      |

Siempre van junto a `status`:

```html
<span class="status status--voided">Anulado</span>
```

El texto siempre dice el estado; el color solo ayuda. Las reglas de cada estado están en el [modelo de datos](modelo-de-datos.md).

Las listas usan las mismas clases con otro texto y un ícono:

| Estado             | Clase                | Ícono               | Dónde               |
| ------------------ | -------------------- | ------------------- | ------------------- |
| Activo, activa     | `status--registered` | `status-active`     | Cuentas y catálogos |
| Clave temporal     | `status--edited`     | `status-temporary`  | Cuentas             |
| Inactivo, inactiva | `status--voided`     | `status-inactive`   | Cuentas y catálogos |
| Registrado         | `status--registered` | `status-registered` | Producciones        |
| Editado            | `status--edited`     | `status-edited`     | Producciones        |

Se crean con `createStatus`, de `record-list.js`; los catálogos usan `createActiveStatus`, de `catalog-actions.js`, y las producciones, `createProductionStatus`, de `production-status.js`.

### Lista de una página: `record-list.js`

`RecordList` es la lista de Producciones, Cuentas, Productos y Secciones. La página le entrega una vista, con sus textos, columnas, datos y acciones, y la clase hace lo demás:

```js
import { RecordList } from '../components/record-list.js';

const list = new RecordList();
await list.show(view);
```

Las opciones de una vista y de una acción están en los tipos `ListView` y `ListAction` del archivo.

| Método                    | Qué hace                                                                                                    |
| ------------------------- | ----------------------------------------------------------------------------------------------------------- |
| `show(view)`              | Muestra una vista y la carga; sirve también para cambiar de una a otra                                      |
| `reload()`                | Vuelve a pedir la lista; la anterior sigue a la vista mientras tanto                                        |
| `add({ errorText, run })` | Crea un elemento, recarga la lista y anuncia el resultado. Lo usan los catálogos                            |
| `create(openDialog)`      | Solo abre el diálogo: lo que sigue lo decide la página. Lo usa Cuentas, para mostrar la contraseña temporal |

Una lista cuyos elementos se abren, como Cuentas, usa además:

| Método                     | Qué hace                                                                             |
| -------------------------- | ------------------------------------------------------------------------------------ |
| `setOpen(id)`              | Marca el elemento abierto; con `null`, ninguno. Se conserva al recargar              |
| `focusName(id)`            | Lleva el foco al nombre de un elemento o, si ya no está, al título                   |
| `setBusy(isBusy)`          | Desactiva los botones de la lista y el de crear durante un pedido que hace la página |
| `showActionError(message)` | Muestra un error arriba de la lista y le lleva el foco                               |

- **Abrir:** con `onOpen` en la vista, el nombre es un botón, que es lo que usa el teclado. Con el mouse sirve tocar cualquier parte de la fila o de la tarjeta. El botón del abierto lleva `aria-expanded="true"`, y su fila, un fondo de color.
- **Ir a otra página:** con `getHref` en la vista, en lugar de `onOpen`, el nombre es un enlace `<a>`, que se puede abrir en otra pestaña. También sirve tocar cualquier parte de la fila o de la tarjeta, y con Ctrl se abre en otra pestaña. Seleccionar un texto arrastrando el mouse no la abre. Lo usa Producciones.
- **Nombre con contenido propio:** `createName` da lo que se ve en lugar del nombre solo, como las iniciales y el correo. Puede quedar dentro de un botón o de un enlace, así que lleva `<span>` y no `<p>` ni `<div>`.
- Sin esas opciones, la lista queda como la de los catálogos.

Una lista con páginas, como Producciones, agrega a su vista:

| Opción               | Qué hace                                                                                                     |
| -------------------- | ------------------------------------------------------------------------------------------------------------ |
| `perPage`            | Cuántos elementos pide, hasta 100. No sale el aviso de que hay más, y si la carga falla se quita lo anterior |
| `onLoad(meta)`       | Se llama con el `meta` de cada carga que se muestra; una respuesta vieja no llega aquí                       |
| `onLoadError(error)` | Se llama si la carga falla. Con `true`, la página ya mostró el error y la lista no lo repite                 |

`emptyText` puede ser una función, si el texto cambia de una carga a otra. La página cambia de número con su propia función `load` y `reload()`.

La clase busca sus elementos por `id`, siempre con `list-` al inicio. Se copian de `app/sections.html`, desde `list-loading` hasta `list-cards`. `list-create`, el botón de crear, es opcional.

Reglas que cumple:

- **Una acción a la vez:** con un pedido en curso se desactivan todos los botones de la lista y el de crear.
- **Resultado:** después de cada cambio, la lista se vuelve a cargar y el foco queda en el botón que se usó. Se anuncia en `list-action-status`, solo para el lector de pantalla.
- **Error de una acción:** sale arriba de la lista y recibe el foco, porque la fila puede estar lejos. Con un 404 también se recarga la lista. La página puede mostrar ahí un mensaje propio con `showError`.
- **Error al cargar:** se muestra con un botón «Reintentar».
- **Cantidad:** sin `perPage`, pide hasta 100 elementos, el máximo de la API en un pedido; si hay más, lo avisa arriba de la lista.

Las clases empiezan con `record-list`:

| Clase                                                | Uso                                                            |
| ---------------------------------------------------- | -------------------------------------------------------------- |
| `record-list__header`, `record-list__subtitle`       | Título con el botón de crear, y texto debajo                   |
| `record-list`                                        | Contenedor de la lista; su ancho decide entre tabla y tarjetas |
| `record-list__table`                                 | Caja de la tabla                                               |
| `record-list__name`                                  | Nombre del elemento, en la tabla                               |
| `record-list__cards`, `record-list__card`            | Lista de tarjetas y cada una                                   |
| `record-list__card-name`, `record-list__card-detail` | Nombre y datos, en la tarjeta                                  |
| `record-list__actions`                               | Botones de un elemento                                         |
| `record-list__item`, `record-list__item--open`       | Fila o tarjeta que se puede abrir, y la que está abierta       |
| `record-list__open`                                  | Botón del nombre                                               |
| `record-list__link`                                  | Enlace del nombre                                              |
| `record-list__loading`, `record-list__notice`        | Aviso de carga, y aviso de que hay más elementos               |
| `record-list__error`, `record-list__action-error`    | Error al cargar, y error de una acción                         |
| `record-list__hidden`                                | Texto solo para el lector de pantalla                          |

#### De tabla a tarjetas

La lista está dos veces en la página, como tabla y como tarjetas, con los mismos datos y botones. El CSS muestra una sola, según el ancho de `record-list`. El corte lo pone cada página en su archivo, porque depende de sus columnas:

| Lista        | Tarjetas por debajo de | Archivo           |
| ------------ | ---------------------- | ----------------- |
| Cuentas      | 680 px                 | `users.css`       |
| Productos    | 780 px                 | `products.css`    |
| Unidades     | 920 px                 | `products.css`    |
| Secciones    | 620 px                 | `sections.css`    |
| Producciones | 930 px                 | `productions.css` |

```css
@container record-list (width < 620px) {
  /* Oculta la tabla y muestra las tarjetas. */
}
```

- Es una consulta de contenedor y no `@media`, porque el menú lateral plegado deja más espacio que el abierto.
- Cada corte es el ancho que pide la tabla con los textos más anchos, más un margen por las diferencias entre navegadores. Si cambia una columna o un botón, se mide de nuevo. El detalle está al final de cada archivo.

### Páginas de una lista: `pagination.js`

`Pagination` muestra «Página 2 de 5» entre los botones «Anterior» y «Siguiente»:

```js
import { Pagination } from '../components/pagination.js';

const pagination = new Pagination({ container, onChange: goToPage });
pagination.update(meta);
```

- `container` es un `<nav class="pagination">` vacío, con `aria-label` y `hidden`.
- `update` recibe el `meta` de la API. Con una sola página no se ve. `hide()` la oculta si la carga falla.
- `onChange` recibe el número de la página que se pidió. La página carga la lista y lleva el foco al título: `goToPage` es de ejemplo.

### Diálogo

| Clase             | Uso                                           |
| ----------------- | --------------------------------------------- |
| `dialog-overlay`  | Fondo que cubre la página y centra el diálogo |
| `dialog`          | Caja de hasta 480 px de ancho                 |
| `dialog__title`   | Título                                        |
| `dialog__body`    | Texto o campos                                |
| `dialog__fields`  | Se suma a `dialog__body` y separa los campos  |
| `dialog__actions` | Botones, alineados a la derecha               |

```html
<div class="dialog-overlay">
  <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="dialog-title">
    <h2 class="dialog__title" id="dialog-title">Anular producción</h2>
    <div class="dialog__body">
      <p>El registro se conserva como anulado.</p>
    </div>
    <div class="dialog__actions">
      <button type="button" class="button">Cancelar</button>
      <button type="button" class="button button--danger">Anular</button>
    </div>
  </div>
</div>
```

- El diálogo se ve mientras está en la página. [`modal.js`](#abrir-un-diálogo-modaljs) lo pone, lo quita y maneja el foco: no se escribe en el HTML de la página.
- Un texto largo se desplaza dentro del diálogo, y un nombre largo sin espacios se parte.

### Abrir un diálogo: `modal.js`

`openModal` hace lo que es igual en todos los diálogos. Cada uno arma su contenido, con las clases de arriba, y lo entrega:

```js
import { openModal } from '../components/modal.js';

const close = openModal({ dialog, initialFocus: cancelButton, opener: button });
cancelButton.addEventListener('click', close);
```

| Opción                | Obligatoria | Qué es                                                                                  |
| --------------------- | ----------- | --------------------------------------------------------------------------------------- |
| `dialog`              | Sí          | Elemento `dialog`, con al menos un botón y un título al que apunta su `aria-labelledby` |
| `initialFocus`        | Sí          | Control que recibe el foco al abrir                                                     |
| `opener`              | Sí          | Control que recibe el foco al cerrar                                                    |
| `onClose`             | No          | Función que se llama una vez al cerrar, antes de quitar el diálogo                      |
| `closeOnOutsideClick` | No          | Con `true`, un clic en el fondo también lo cierra. Por defecto, `false`                 |
| `canClose`            | No          | Función que dice si se puede cerrar en ese momento. Por defecto, siempre                |

- Agrega `dialog-overlay`, `role="dialog"` y `aria-modal="true"`. El diálogo solo pone su contenido.
- **Foco:** `Tab` y `Mayús + Tab` dan la vuelta dentro del diálogo, y un clic en el fondo no se lo quita.
- **Cierre:** lo cierran `Escape` y la función que devuelve. Al cerrarse sale del documento, con todo lo que tenía escrito.
- **`canClose`:** mientras dé `false`, nada lo cierra, tampoco la función que devuelve. Sirve para esperar un pedido en curso.
- **`closeOnOutsideClick`:** ningún diálogo la usa todavía; así, un clic de más no borra lo escrito ni la contraseña.

### Diálogo con formulario: `form-dialog.js`

`openFormDialog` abre un formulario para crear o editar, sobre `openModal`. Cada diálogo pone sus campos y cómo se guarda:

```js
import { updateSection } from '../api/catalogs.js';
import { createField, openFormDialog } from '../components/form-dialog.js';

const name = createField('Sección', 'input', { name: 'name', value: section.name });

const saved = await openFormDialog({
  title: 'Editar sección',
  fields: [name],
  submitText: 'Guardar',
  busyText: 'Guardando…',
  errorText: 'No se pudo guardar la sección. Intente de nuevo.',
  requiredMessages: { name: 'Escriba la sección.' },
  readData: (elements) => ({ name: elements.name.value.trim() }),
  save: (data) => updateSection(section.id, data),
  opener: button,
});
if (saved === null) return;
```

Todas las opciones son obligatorias:

| Opción                   | Qué es                                                                                             |
| ------------------------ | -------------------------------------------------------------------------------------------------- |
| `title`                  | Título del diálogo                                                                                 |
| `fields`                 | Los campos, en el orden en que se ven. El primero recibe el foco al abrir                          |
| `submitText`, `busyText` | Texto del botón que guarda, y el mismo mientras responde la API                                    |
| `errorText`              | Mensaje si algo falla sin respuesta de la API                                                      |
| `requiredMessages`       | Mensaje de cada campo que no puede ir vacío, con el mismo texto de la API. Lo demás lo revisa ella |
| `readData`               | Recibe `form.elements` y da los datos con los nombres de la API; uno sin llenar queda en `''`      |
| `save`                   | Recibe los datos, hace el pedido y da lo guardado                                                  |
| `opener`                 | Control que recibe el foco al cerrar                                                               |

- La promesa da lo que dio `save`, o `null` si se canceló. `save` también puede dar `null`, sin hacer el pedido, si al editar no cambió nada.
- `createField` viene de `form-fields.js`; `form-dialog.js` también lo exporta, para que un diálogo importe todo de un solo lugar.
- `createField(label, tag, properties)` arma un `input` de texto, un `select` o un `textarea` obligatorio, con su etiqueta. Las opciones del `select` se agregan después en `control`.
- Una casilla o un grupo de radios los arma cada diálogo, con la misma forma: `{ name, container, control }`. `container` recibe el mensaje de error y `control`, que lleva `id`, lo anuncia; en un grupo de radios, `control` es el `<fieldset>`.

| Caso                                | Qué ve la persona                                                  |
| ----------------------------------- | ------------------------------------------------------------------ |
| Falta un dato obligatorio           | El error debajo del campo, sin llamar a la API                     |
| Error de validación de la API (422) | El mensaje de la API debajo de cada campo, y el foco en el primero |
| Otra falla                          | El mensaje dentro del diálogo, sin perder lo escrito               |

### Diálogo de confirmar: `confirm-dialog.js`

`openConfirmDialog` pide confirmar una acción delicada. El foco empieza en «Cancelar»:

```js
import { updateUser } from '../api/users.js';
import { openConfirmDialog } from '../components/confirm-dialog.js';

const saved = await openConfirmDialog({
  title: `Desactivar a ${user.full_name}`,
  warning: 'No podrá entrar al sistema.',
  confirmText: 'Desactivar',
  busyText: 'Desactivando…',
  opener: button,
  onConfirm: () => updateUser(user.id, { is_active: false }),
});
```

- Todas las opciones son obligatorias.
- La promesa da lo que dio `onConfirm`, también si es un error, o `null` si se canceló.
- Se cierra también cuando el pedido falla: el error lo muestra la página.

### Diálogos de cuentas

`showCreateUser` usa [`openFormDialog`](#diálogo-con-formulario-form-dialogjs); `confirmDeactivation`, [`openConfirmDialog`](#diálogo-de-confirmar-confirm-dialogjs), y `showTemporaryPassword`, `openModal`. El primero lo abre la [página de cuentas](#cuentas-pagesusersjs), y los otros dos, también el [panel de una cuenta](#panel-de-una-cuenta-user-paneljs). Todos devuelven una promesa que termina al cerrarse:

| Función                                             | Para qué                                                             | Foco inicial      | Qué da la promesa                                                      |
| --------------------------------------------------- | -------------------------------------------------------------------- | ----------------- | ---------------------------------------------------------------------- |
| `showCreateUser({ opener })`                        | Pedir nombre, correo y rol, y crear la cuenta                        | «Nombre completo» | La cuenta con su contraseña temporal, o `null` si se canceló           |
| `showTemporaryPassword({ name, password, opener })` | Mostrar una contraseña temporal y copiarla                           | «Copiar»          | Nada                                                                   |
| `confirmDeactivation({ name, opener, onConfirm })`  | Confirmar antes de desactivar una cuenta; `onConfirm` hace el pedido | «Cancelar»        | Lo que dio `onConfirm`, también si es un error, o `null` si se canceló |

Reglas que cumplen:

- **La contraseña temporal no se guarda.** Solo está en el texto del diálogo mientras se ve: no va a `localStorage`, a `sessionStorage` ni a un atributo, y al cerrar ya no queda en el HTML. Quien llama a `showCreateUser` o a `showTemporaryPassword` tampoco debe guardarla.
- **Texto con `textContent`,** o con `append`, que también lo agrega como texto. Nunca con `innerHTML`: el nombre lo escribe una persona.
- **Una acción a la vez.** Con un pedido en curso, el botón que lo envió queda desactivado con `aria-busy="true"` y el diálogo no se puede cerrar. «Cancelar» lleva `aria-disabled="true"`: no hace nada, pero conserva el foco.
- **Un clic fuera no los cierra.**

Además:

- El rol se elige con `<input type="radio">` que se ven como botones, así que funcionan las flechas del teclado. Debajo se describe el rol elegido; esos textos están en `src/core/roles.js` y deben coincidir con los [permisos por rol](permisos.md).
- Si el navegador no deja copiar la contraseña, el diálogo lo dice y la deja seleccionada.

### Tarjeta de una persona: `user-card.js`

La usan el [panel de una cuenta](#panel-de-una-cuenta-user-paneljs) y el [perfil](#perfil-profilejs). Cada función da una parte, y la página las junta:

```js
import { createCardHeader, createUserData } from '../components/user-card.js';

card.append(createCardHeader(user, 'profile-name'), createUserData(items));
```

| Clase                                | Uso                                                          |
| ------------------------------------ | ------------------------------------------------------------ |
| `user-card`                          | Tarjeta blanca, con `aria-labelledby` al `id` del nombre     |
| `user-card__header`                  | Encabezado oliva con el borde de abajo curvo                 |
| `user-card__name`, `user-card__role` | Nombre, que es un `<h2>`, y rol                              |
| `user-card__section`                 | Cada parte de abajo, separadas con una línea                 |
| `user-card__data`, `user-card__help` | Datos que solo se leen, y texto de ayuda                     |
| `user-initials`                      | Círculo con las iniciales; sirve también fuera de la tarjeta |

- Las iniciales son la primera letra de las dos primeras palabras del nombre, o una sola si hay una. Llevan `aria-hidden="true"`: el nombre va al lado.
- Un nombre largo sin espacios se parte.
- El estado se crea con `createUserStatus`. El perfil no lo muestra: quien lo ve tiene la cuenta activa.

### Panel de una cuenta: `user-panel.js`

`UserPanel` muestra la tarjeta de una cuenta, con el formulario para editarla y las acciones de «Acceso». Recibe la lista de la página, que marca y recarga:

```js
const panel = new UserPanel({ list, currentUserId: currentUser.id });
panel.open(user, button);
```

- **No es un diálogo:** no lleva `role="dialog"` ni atrapa el foco. Al abrir, el foco va al nombre de la tarjeta. Se cierra con la X o con `Escape`, y el foco vuelve al nombre en la lista.
- **Al lado o en su lugar:** va a la derecha de la lista, de 352 px, si caben juntos. Si no, ocupa su lugar, y al cerrarlo la lista vuelve donde estaba. El corte es de 1052 px para los dos y está medido en `users.css`. En celular va de orilla a orilla y tapa también el título.
- **Guardar:** manda solo lo que cambió. Si no cambió nada, dice «No hay cambios para guardar.» sin hacer el pedido. «Cancelar» devuelve los valores guardados.
- **Cambios sin guardar:** antes de cerrar, abrir otra persona o usar «Acceso», pregunta si se descartan.
- **Un pedido a la vez:** mientras responde la API, y hasta que llega la lista nueva, el panel y la lista quedan desactivados.
- **Cuenta propia:** se editan el nombre y el correo. El rol solo se ve, y en lugar de «Acceso» hay un enlace a Perfil: al cambiar su rol o desactivarse, la persona perdería el acceso.

| Caso                         | Qué ve la persona                                                      |
| ---------------------------- | ---------------------------------------------------------------------- |
| Error de un campo            | El mensaje debajo del campo, y el foco en el primero                   |
| Otro error al guardar        | El mensaje arriba de los botones, sin perder lo escrito                |
| Error en «Acceso»            | El mensaje al inicio de esa sección                                    |
| La cuenta ya no existe (404) | El panel se cierra, y el mensaje sale arriba de la lista, ya recargada |

### Diálogos de catálogos

Los tres usan [`openFormDialog`](#diálogo-con-formulario-form-dialogjs) y sirven para agregar y para editar: sin el elemento, agregan.

| Función                                              | Campos                                 | Además recibe                                                    |
| ---------------------------------------------------- | -------------------------------------- | ---------------------------------------------------------------- |
| `showProductDialog({ product, units, opener })`      | Nombre y unidad                        | `units`, las unidades activas, que la página pide antes de abrir |
| `showUnitDialog({ unit, opener })`                   | Nombre, abreviatura y acepta decimales |                                                                  |
| `showSectionDialog({ section, schoolYear, opener })` | Sección                                | `schoolYear`, el curso lectivo, que se ve en el título           |

- La promesa da el elemento guardado, o `null` si se canceló o no cambió nada.
- Al editar se manda solo lo que cambió. Si no cambió nada, el diálogo se cierra sin hacer el pedido.
- Al editar un producto con la unidad inactiva, esa unidad aparece marcada como «(inactiva)», para no cambiarla sin querer.

### Formulario de una producción: `production-form.js`

`ProductionForm` arma el formulario para registrar y para editar. La página pide antes los productos y las personas activas, y agrega `element` donde va:

```js
import { createProduction } from '../api/productions.js';
import { ProductionForm } from '../components/production-form.js';

const form = new ProductionForm({
  user,
  products,
  people,
  submitText: 'Registrar producción',
  busyText: 'Guardando…',
  errorText: 'No se pudo registrar la producción. Intente de nuevo.',
  save: (data) => createProduction(data),
  onSaved: (production) => showSaved(production),
});
container.append(form.element);
```

`showSaved` y `container` son de ejemplo. Para editar se pasa además `production`, con la forma que da la API: llena los campos y conserva el producto, la sección, la persona y la unidad del registro aunque estén inactivos o el producto ya use otra unidad. `save` recibe siempre los seis datos; al editar, [`ProductionEditor`](#editar-una-producción-production-editorjs) manda solo los que cambiaron.

Con `onCancel` hay además un botón «Cancelar», que la llama y se le entrega, por si abre un diálogo. La página de registrar no lo lleva.

| Método             | Qué hace                                                                                                                                      |
| ------------------ | --------------------------------------------------------------------------------------------------------------------------------------------- |
| `fill(production)` | Copia los datos de otra producción, menos la fecha. La promesa da las etiquetas de los campos que quedaron vacíos porque ya no se pueden usar |
| `clearForNext()`   | Borra la cantidad y la materia prima, y conserva lo demás                                                                                     |
| `focusFirst()`     | Lleva el foco al primer campo. El formulario ya debe estar a la vista                                                                         |
| `focusQuantity()`  | Lleva el foco a la cantidad                                                                                                                   |

- **Cantidad:** se llena con coma, acepta coma o punto y se envía como texto con punto. Lo que no es un número se envía como está, y la API responde el error. La unidad va al lado y cambia con el producto.
- **Sección:** ofrece las activas del año de la fecha y las vuelve a pedir si cambia el año. Si es anterior a `FIRST_YEAR`, no las pide: el campo dice que no hay y que se elija otra fecha. Si la carga falla, el campo tiene su propio «Reintentar». Al editar, la sección del registro se puede conservar sin esperar la lista.
- **Sin productos o sin secciones,** el campo lo dice: a Admin le da el enlace para agregarlos y a los demás les pide hablar con un administrador.
- **Errores:** los de validación van debajo de cada campo, con el mensaje de la API y el foco en el primero. Los demás van arriba del botón, sin borrar lo escrito.
- **Un pedido a la vez:** mientras guarda, los botones quedan desactivados.
- Toda cantidad que se muestra pasa por `formatQuantity`, de `src/core/quantity.js`: `"12.50"` se ve como 12,5, `"12.00"` como 12 y `"0.05"` como 0,05. Con su unidad se usa `formatAmount(production)`, que da «12,5 kg».

### Editar una producción: `production-editor.js`

`ProductionEditor` pide los productos y las personas activas, y pone en `container` el [formulario](#formulario-de-una-producción-production-formjs) con los datos del registro:

```js
import { ProductionEditor } from '../components/production-editor.js';

const editor = new ProductionEditor({ container, user, onSaved, onClose });
const form = await editor.open(production);
form.focusFirst();
```

- `open` falla si no se pudieron cargar los datos: la página muestra el error.
- **Manda solo lo que cambió.** `12,5` y `"12.50"` son la misma cantidad. Si no cambió nada, no hace el pedido.
- `onSaved` recibe la producción que dio la API. `onClose` se llama si se canceló o no cambió nada. En los dos casos el formulario ya se quitó.

**Cambios sin guardar:** pregunta antes de perderlos, con [`openConfirmDialog`](#diálogo-de-confirmar-confirm-dialogjs) y los mismos textos que el [panel de una cuenta](#panel-de-una-cuenta-user-paneljs). Los cambios se buscan con la misma comparación que decide qué se manda, así que salir sin tocar nada no pregunta.

| Salida                                          | Qué pasa si hay cambios                                                               |
| ----------------------------------------------- | ------------------------------------------------------------------------------------- |
| «Cancelar»                                      | Pregunta; si se descartan, vuelve al detalle                                          |
| Un enlace de la página o de los menús           | Pregunta; si se descartan, sigue a donde iba                                          |
| «Cerrar sesión»                                 | Pregunta; si se descartan, cierra la sesión                                           |
| Un clic que abre otra pestaña                   | No pregunta: la edición sigue abierta                                                 |
| Recargar, cerrar la pestaña o el botón de atrás | El aviso es el del navegador, con `beforeunload`, que solo está activo si hay cambios |
| La sesión vence                                 | Va al ingreso sin preguntar                                                           |

- Si la persona se queda, conserva lo escrito y el foco vuelve al enlace o al botón que usó. Si estaba en el panel «Más», que se cierra, va a «Más».
- Mientras se guarda, los enlaces de la página y «Cerrar sesión» no responden: descartar no evitaría que se guarde.

### Elegir el día: `date-choice.js`

`createDateChoice` da un [campo](#diálogo-con-formulario-form-dialogjs) con `getValue`, que devuelve el día en `YYYY-MM-DD` o `''` si falta:

```js
import { createDateChoice } from '../components/date-choice.js';

const date = createDateChoice({ label: 'Fecha', name: 'production_date', id: 'date', onChange });
```

- Tiene un botón por cada uno de los dos últimos días hábiles, contando hoy, y «Otra fecha», que muestra un campo de fecha desde el 1 de enero de `FIRST_YEAR` hasta hoy. Dicen «Hoy», «Ayer» o el día, como «Viernes 8 ene».
- Empieza en el día hábil más nuevo, o en `value` si se le da.
- El día es solo un texto. No se convierte con `new Date` en la hora local: en Costa Rica daría el día anterior. Para calcular con él están las funciones de `dates.js`.

### Repetir una reciente: `recent-productions.js`

`RecentProductions` muestra las últimas cuatro producciones que la persona registró o procesó, cada una en un botón:

```js
const recent = new RecentProductions({ section, list, personId: user.id, onSelect });
await recent.load();
```

- `section` empieza con `hidden` y solo aparece si hay registros. Si la carga falla, queda como estaba: es un atajo, y el formulario sirve sin él.
- `onSelect` recibe la producción elegida.
- `setBusy(true)` desactiva los botones mientras se guarda.

### Filtros de producciones: `production-filters.js`

`ProductionFilters` arma los filtros Desde, Hasta, Producto, Sección, Estado y Persona dentro de `container`:

```js
import { ProductionFilters, readFilters } from '../components/production-filters.js';

const values = readFilters(new URLSearchParams(location.search));
const filters = new ProductionFilters({ container, values, onChange, onClear });
filters.loadOptions();
```

| Miembro             | Qué hace                                                                                                  |
| ------------------- | --------------------------------------------------------------------------------------------------------- |
| `values`            | Los filtros aplicados, con los nombres de la API; `''` en los que no se usan                              |
| `count`             | Cuántos hay aplicados                                                                                     |
| `clear()`           | Los quita todos, sin llamar a `onChange`                                                                  |
| `loadOptions()`     | Pide los productos, las secciones y las personas                                                          |
| `showErrors(error)` | Pone los errores de la API debajo de cada campo, sin mover el foco. Da `false` si ninguno es de un filtro |

- **Se aplican al cambiar,** con `onChange`. «Limpiar» llama a `onClear` y está desactivado si no hay filtros. Va en la misma fila que los campos desde 1040 px de contenido; con menos, debajo.
- **Una fecha a medio escribir no se aplica,** tampoco con un año como 0002. Al salir del campo vuelve la que estaba aplicada.
- **Los select ofrecen también lo inactivo,** con «(inactivo)». Las secciones dicen su año si hay de más de uno: «10-1 (2026)».
- **Valores inválidos:** `readFilters` los deja vacíos. Un id que no está entre las opciones se quita cuando estas llegan.
- **Si fallan las opciones,** un aviso ofrece «Reintentar», que pide solo las que faltan. La lista y los demás filtros sirven igual.
- **Bajo 760 px** quedan plegados tras un botón que dice cuántos hay: «Filtros (2)». Se abren solos si hay un error que mostrar.

Para no mover el foco, `showErrors` llama a `showFieldErrors` con `{ moveFocus: false }`: así cada mensaje lleva `role="alert"` y el lector de pantalla lo anuncia.

### Mensajes

| Clase              | Uso                                            |
| ------------------ | ---------------------------------------------- |
| `message`          | Base obligatoria; se queda dentro de la página |
| `message--success` | La acción se hizo                              |
| `message--error`   | Algo falló                                     |

```html
<p class="message message--error" role="alert">Revise los campos marcados.</p>
```

- `role="alert"` es para errores y `role="status"`, para mensajes de éxito.
- El texto debe entenderse sin el color. Contraste: 6.56 en éxito y 6.24 en error.

### Toast

La única clase es `toast`: un aviso breve que flota abajo, centrado.

```html
<div class="toast" role="status">Producción guardada.</div>
```

- Por ahora solo hay estilos: quien lo muestre también debe quitarlo.
- Para que el lector de pantalla lo anuncie, el elemento con `role="status"` debe estar en la página antes de recibir el texto.
- No sirve para errores que la persona debe corregir, porque desaparece. Para eso está `message--error`.
- En celular sube a 80 px del borde y deja libre el menú. Contraste: 12.83.

### Menú lateral

| Clase                   | Uso                                                               |
| ----------------------- | ----------------------------------------------------------------- |
| `layout`                | Contenedor de la página interna                                   |
| `layout__content`       | Contenido, justo después de `sidebar`                             |
| `sidebar`               | Menú fijo a la izquierda                                          |
| `sidebar--collapsed`    | Menú plegado; la pone `sidebar.js`                                |
| `sidebar__brand`        | Zona del nombre y del botón de plegar                             |
| `sidebar__name`         | Nombre de más de una línea; va en el `<span>` de `sidebar__brand` |
| `sidebar__toggle`       | Botón de plegar                                                   |
| `sidebar__nav`          | Zona de enlaces, que se desplaza en pantallas bajas               |
| `sidebar__link`         | Enlace con ícono y texto                                          |
| `sidebar__link--active` | Enlace de la página actual                                        |
| `sidebar__footer`       | Pie, siempre a la vista                                           |

```html
<div class="layout">
  <aside class="sidebar">
    <div class="sidebar__brand">
      <span>PM</span>
      <button type="button" class="sidebar__toggle" aria-expanded="true" aria-label="Plegar menú">
        <i data-icon="menu"></i>
      </button>
    </div>
    <nav class="sidebar__nav" aria-label="Principal">
      <ul>
        <li>
          <a class="sidebar__link sidebar__link--active" href="/app/home.html" aria-current="page">
            <i data-icon="home"></i>
            <span>Inicio</span>
          </a>
        </li>
      </ul>
    </nav>
    <div class="sidebar__footer">
      <a class="sidebar__link" href="/app/profile.html">
        <i data-icon="profile"></i>
        <span>Perfil</span>
      </a>
    </div>
  </aside>
  <main class="layout__content">
    <h1>Inicio</h1>
  </main>
</div>
```

```js
import { renderIcons } from '../core/icons.js';
import { initSidebar } from '../core/sidebar.js';

renderIcons();
initSidebar();
```

- El nombre y el texto de cada enlace van en un `<span>`: así se ocultan al plegar y el lector de pantalla los sigue leyendo.
- `layout__content` debe ser el hermano siguiente de `sidebar`. Si no, su margen no cambia al plegar.
- Las páginas internas llevan Producciones, Productos, Secciones, Cuentas y Perfil, y abajo, el botón de cerrar sesión. Productos, Secciones y Cuentas son [solo para Admin](#elementos-solo-para-admin).
- La página actual lleva `aria-current="page"`. En `register.html` y `production.html`, que no están en este menú, se marca Producciones con `aria-current="true"`. Hace falta porque su fondo casi no contrasta con el del menú (1.47).
- `initSidebar` mantiene al día `aria-expanded` y `aria-label`, y no hace nada si la página no tiene menú.
- Contraste del texto: 7.38 sobre el menú y 5.03 sobre la página actual. El foco tiene 7.77 y 5.30.

### Menú de celular

Reemplaza al menú lateral cuando la pantalla mide menos de 760 px.

| Clase                        | Uso                                                       |
| ---------------------------- | --------------------------------------------------------- |
| `mobile-topbar`              | Barra de arriba, con el nombre del sistema                |
| `mobile-nav`                 | Barra fija abajo, de 64 px                                |
| `mobile-nav__link`           | Ítem con ícono y texto, en `<a>` o `<button>`             |
| `mobile-nav__link--active`   | Ítem de la página actual                                  |
| `mobile-nav__link--register` | Se suma al ítem de registrar: ícono claro sobre el acento |
| `mobile-sheet`               | Panel de «Más», oculto por defecto                        |
| `mobile-sheet--open`         | Muestra el panel, solo en celular                         |
| `mobile-sheet__link`         | Enlace del panel                                          |
| `mobile-sheet__link--active` | Enlace de la página actual                                |
| `mobile-veil`                | Velo que tapa la página; lo agrega `mobile-menu.js`       |

En el diseño, la barra lleva cinco ítems: Inicio, Producciones, Registrar, Reportes y Más. Por ahora tiene tres, porque Inicio y Reportes no existen todavía. Este ejemplo es de Productos, que está dentro de «Más»:

```html
<nav class="mobile-nav" aria-label="Principal">
  <a class="mobile-nav__link" href="/app/productions.html">
    <i data-icon="productions"></i>
    <span>Producciones</span>
  </a>
  <a class="mobile-nav__link mobile-nav__link--register" href="/app/register.html">
    <i data-icon="register"></i>
    <span>Registrar</span>
  </a>
  <button
    type="button"
    class="mobile-nav__link mobile-nav__link--active"
    aria-expanded="false"
    aria-controls="mobile-sheet"
  >
    <i data-icon="more"></i>
    <span>Más</span>
  </button>
</nav>
<nav class="mobile-sheet" id="mobile-sheet" aria-label="Más opciones">
  <a
    class="mobile-sheet__link mobile-sheet__link--active"
    href="/app/products.html"
    aria-current="page"
  >
    <i data-icon="products"></i>
    <span>Productos</span>
  </a>
</nav>
```

```js
import { initMobileMenu } from '../core/mobile-menu.js';

initMobileMenu();
```

- `mobile-topbar` va antes de `layout`. No es fija: se desplaza con la página.
- El panel lleva Productos, Secciones, Cuentas, Perfil y el botón de cerrar sesión. Los tres primeros son [solo para Admin](#elementos-solo-para-admin).
- En `production.html`, que no está en este menú, se marca Producciones con `aria-current="true"`.
- Si la página actual está en el panel, su enlace lleva `aria-current="page"` y «Más» también se ve activo.
- `initMobileMenu` abre y cierra el panel, y mantiene al día `aria-expanded`. Se cierra con el mismo botón, con `Escape`, que devuelve el foco a «Más», al tocar fuera y si la pantalla pasa a 760 px o más.
- Con el panel abierto, un velo tapa la página, y `layout` lleva `inert`: lo tapado no se alcanza con el teclado. Cerrado, el panel tampoco.
- `layout__content` deja 80 px abajo en celular, para que el menú no tape el final de la página.
- Contraste sobre blanco: 6.09 en la página actual y 6.39 en los demás ítems.

### Pantallas de acceso

Son las que no llevan menú: `index.html` y `app/new-password.html`. Sus estilos están en `access.css`. Las clases de los campos y de los requisitos sirven también en las páginas internas, como el perfil.

| Clase                       | Uso                                                                    |
| --------------------------- | ---------------------------------------------------------------------- |
| `access`                    | Contenedor de la pantalla                                              |
| `access__curve`             | Curva del fondo, en SVG; lleva también una de las dos siguientes       |
| `access__curve--wide`       | Curva de pantallas anchas                                              |
| `access__curve--narrow`     | Curva de celular, hasta 760 px                                         |
| `access__curve-shadow`      | Borde claro de la curva                                                |
| `access__curve-fill`        | Relleno oscuro de la curva                                             |
| `access__brand`             | Zona del nombre, sobre la curva                                        |
| `access__identity`          | Agrupa el logo y el nombre                                             |
| `access__logo`              | Espacio del logo                                                       |
| `access__name`              | Nombre del sistema                                                     |
| `access__school`            | Nombre del colegio                                                     |
| `access__form`              | Formulario                                                             |
| `access__title`             | Título del formulario                                                  |
| `access__control`           | Contenedor del ícono y el campo, dentro de `field`                     |
| `access__control--password` | Se suma a `access__control` y deja lugar al botón de ver la contraseña |
| `access__icon`              | Ícono del campo                                                        |
| `access__toggle`            | Botón de ver la contraseña; lo crea `password-toggle.js`               |
| `access__checks`            | Lista de requisitos de la contraseña                                   |
| `access__check`             | Requisito o estado con ícono; pendiente por defecto                    |
| `access__check--done`       | Se suma a `access__check` cuando se cumple                             |
| `access__check-state`       | Dice «(cumplido)» o «(pendiente)» solo para el lector de pantalla      |
| `access__submit`            | Botón de enviar, a todo el ancho                                       |
| `access__help`              | Texto de ayuda                                                         |

### Ver la contraseña

`addPasswordToggle` agrega a un campo de contraseña el botón para verla u ocultarla:

```html
<div class="access__control access__control--password">
  <span class="access__icon" data-icon="password"></span>
  <input id="password" name="password" type="password" autocomplete="current-password" />
</div>
```

```js
import { addPasswordToggle } from '../components/password-toggle.js';

addPasswordToggle(form.elements.password);
```

- El campo debe estar dentro de un `<form>` y de un contenedor con las dos clases del ejemplo.
- El botón mide 44 px y mantiene al día `aria-label` y su ícono.
- La contraseña vuelve a ocultarse al enviar el formulario y al volver a la página con el botón de atrás.

### Formulario de contraseña

`initPasswordForm` activa el formulario para cambiar la contraseña propia: revisa los campos mientras la persona escribe, los envía y muestra los errores. También agrega el botón de ver la contraseña a los tres campos.

```js
import { initPasswordForm } from '../components/password-form.js';

initPasswordForm(form, showSuccess);
```

`showSuccess` es una función de la página. Se llama con la contraseña ya cambiada y el formulario vacío.

El HTML lo pone la página; `app/profile.html` es el ejemplo completo. El formulario necesita:

| Elemento                                                       | Para qué                                                  |
| -------------------------------------------------------------- | --------------------------------------------------------- |
| Campos `current_password`, `new_password` y `confirm_password` | Las contraseñas; cada uno con `id` y dentro de un `field` |
| `data-rule="length"`, `"letter"` y `"number"`                  | Un elemento `access__check` por requisito, con su texto   |
| `data-match-status`                                            | Donde se dice si las dos coinciden; lleva `role="status"` |
| `data-form-error`                                              | Mensaje de una falla general; empieza con `hidden`        |
| Botón con `type="submit"`                                      | Enviar; mientras guarda dice «Guardando…»                 |

Los requisitos se marcan mientras la persona escribe, con ícono y color:

| `data-rule` | Se cumple con                            |
| ----------- | ---------------------------------------- |
| `length`    | 10 caracteres o más                      |
| `letter`    | Al menos una letra de cualquier alfabeto |
| `number`    | Al menos un número                       |

Cuando la contraseña nueva y su repetición tienen texto, dice «Las dos coinciden.» o «Todavía no coinciden.».

| Caso                                                    | Qué ve la persona                              |
| ------------------------------------------------------- | ---------------------------------------------- |
| Falta un dato, no se cumple un requisito o no coinciden | El error debajo del campo, sin llamar a la API |
| Error de validación de la API (422)                     | El mensaje de la API debajo de cada campo      |
| La sesión terminó (401)                                 | El ingreso, a donde la lleva la guardia        |
| Otra falla                                              | «Ocurrió un error. Intente de nuevo.»          |

- Las reglas repiten las de la [API](api/sesion.md#reglas-de-la-contraseña-nueva), que es la que decide. El largo máximo y que sea distinta de la actual los revisa solo ella.
- Una contraseña actual incorrecta es un 422, no un 401: la sesión sigue abierta.
- Las contraseñas no se recortan: los espacios cuentan.
- Por ahora solo lo usa el perfil. `new-password.js` tiene su propia copia del mismo comportamiento.

## 5. Íconos

Los íconos son de Lucide, instalado en el proyecto. En el HTML se escribe un elemento vacío con `data-icon`, y `renderIcons` lo cambia por su SVG:

```html
<span data-icon="search"></span>
```

```js
import { renderIcons } from '../core/icons.js';

renderIcons();
```

- Se llama una vez al cargar la página. Si después se agrega contenido con íconos, se pasa solo esa parte: `renderIcons(container)`. Busca dentro del elemento que recibe, no en el elemento mismo.
- El SVG conserva las clases del elemento original y toma el color del texto. El tamaño lo pone el CSS del componente; fuera de uno hay que definirlo.
- Los SVG llevan `aria-hidden="true"`. El nombre accesible lo da el texto o el `aria-label` del control.
- Un nombre desconocido deja un aviso en la consola y el elemento queda igual.
- Dentro de `sidebar__brand` y `sidebar__link` se usa `<i>`, porque ahí `<span>` es para el texto.

| Nombre              | Ícono de Lucide     |
| ------------------- | ------------------- |
| `home`              | `House`             |
| `productions`       | `ClipboardList`     |
| `register`          | `CirclePlus`        |
| `reports`           | `ChartColumn`       |
| `products`          | `Package`           |
| `sections`          | `GraduationCap`     |
| `users`             | `Users`             |
| `profile`           | `CircleUser`        |
| `search`            | `Search`            |
| `filters`           | `SlidersHorizontal` |
| `previous`          | `ChevronLeft`       |
| `next`              | `ChevronRight`      |
| `back`              | `ArrowLeft`         |
| `menu`              | `Menu`              |
| `close`             | `X`                 |
| `copy`              | `Copy`              |
| `add`               | `Plus`              |
| `edit`              | `Pencil`            |
| `logout`            | `LogOut`            |
| `more`              | `Ellipsis`          |
| `email`             | `Mail`              |
| `password`          | `Lock`              |
| `show-password`     | `Eye`               |
| `hide-password`     | `EyeOff`            |
| `pending`           | `Circle`            |
| `done`              | `CircleCheck`       |
| `status-active`     | `Check`             |
| `status-temporary`  | `Clock`             |
| `status-inactive`   | `Ban`               |
| `status-registered` | `Check`             |
| `status-edited`     | `Pencil`            |

Para agregar uno, en `src/core/icons.js`:

1. Importarlo por su nombre desde `lucide`. No se importa el paquete completo, para que el sitio lleve solo los que usa.
2. Agregarlo a `ICONS` con un nombre que diga para qué se usa, no qué dibuja.
3. Sumarlo a la tabla de esta guía.

### Ícono de la pestaña

Es `public/favicon.svg`. Vite copia lo que hay en `public/` a la raíz de `dist/` sin cambiarlo. Cada página lo enlaza en su `<head>`:

```html
<link rel="icon" type="image/svg+xml" href="/favicon.svg" />
```

Es provisional: se cambia cuando llegue el logo.

## 6. Rutas

Las rutas internas salen de `src/core/paths.js`. Así, mover una página es cambiar una sola línea.

```js
import { paths } from '../core/paths.js';

link.href = paths.production(5); // '/app/production.html?id=5'
```

| Función                | Ruta                           | Página                    |
| ---------------------- | ------------------------------ | ------------------------- |
| `paths.login()`        | `/`                            | Ingreso                   |
| `paths.home()`         | `/app/home.html`               | Inicio                    |
| `paths.productions()`  | `/app/productions.html`        | Lista de producciones     |
| `paths.production(id)` | `/app/production.html?id={id}` | Detalle de una producción |
| `paths.register()`     | `/app/register.html`           | Registrar producción      |
| `paths.products()`     | `/app/products.html`           | Productos                 |
| `paths.sections()`     | `/app/sections.html`           | Secciones                 |
| `paths.users()`        | `/app/users.html`              | Cuentas                   |
| `paths.profile()`      | `/app/profile.html`            | Perfil                    |
| `paths.newPassword()`  | `/app/new-password.html`       | Contraseña nueva          |
| `paths.reports()`      | `/app/reports.html`            | Reportes                  |

- `paths.production` recibe el `id` del registro, no su código `PM-`.
- `afterLogin` es la ruta a la que se va después de ingresar. Por ahora es la de producciones; cambiará a la de inicio cuando exista esa página.
- De `app/` ya están `productions.html`, `production.html`, `register.html`, `products.html`, `sections.html`, `users.html`, `profile.html` y `new-password.html`. Al crear las demás se usan estos nombres.
- Las rutas empiezan en `/`: el sistema se publica en la raíz de un dominio o subdominio, no en una subcarpeta.
- Los ejemplos de HTML de esta guía escriben la ruta para que se lean solos. Si el enlace se crea con JavaScript, se usa `paths`.

## 7. Cliente HTTP

`src/api/http.js` hace los pedidos según las [convenciones de la API](api/convenciones.md). Las rutas de los ejemplos son ilustrativas; las reales se documentan en `docs/api/`.

| Método                      | Uso                                           |
| --------------------------- | --------------------------------------------- |
| `api.get(endpoint)`         | Leer datos                                    |
| `api.post(endpoint, body)`  | Crear un registro o ejecutar una acción       |
| `api.patch(endpoint, body)` | Editar; se mandan solo los campos que cambian |
| `api(endpoint, options)`    | Forma general, con `method` y `body`          |

```js
import { api, ApiError } from './http.js';

const { data, meta } = await api.get('/products');
await api.patch('/products/3', { name: 'Queso' });
```

- La ruta empieza con `/` y no lleva `/api`.
- Se devuelve el cuerpo completo: el resultado está en `data`, y las listas agregan `meta`. Una respuesta 204 devuelve `null`.
- La base es `/api`. Para usar otra, se define `window.__API_BASE__` antes del primer pedido.
- Todos los pedidos llevan `Accept` y `X-Requested-With`. `Content-Type` se agrega solo si hay cuerpo.

### Errores

Toda falla llega como `ApiError`:

| Propiedad    | Qué trae                                                                                                         |
| ------------ | ---------------------------------------------------------------------------------------------------------------- |
| `message`    | Texto en español, listo para mostrar                                                                             |
| `status`     | Código HTTP; `0` si no hubo conexión                                                                             |
| `code`       | Clave estable para decidir qué hacer                                                                             |
| `fields`     | Un mensaje por cada campo con error; `{}` si no es un error de validación                                        |
| `data`       | Cuerpo completo de la respuesta, o `null` si no era JSON                                                         |
| `retryAfter` | En un 429, los segundos de espera del encabezado `Retry-After`; `null` si falta, no es un número o es otro error |

```js
try {
  await api.post('/products', { name });
} catch (error) {
  if (!(error instanceof ApiError)) throw error;
  if (error.code === 'validation_failed') showFieldErrors(error.fields);
  else showMessage(error.message);
}
```

`showFieldErrors` y `showMessage` son funciones de ejemplo; no existen en el proyecto.

- Se decide con `code`, nunca con `message`, porque el texto puede cambiar.
- Además de los códigos de la API, el cliente tiene dos propios: `connection_failed`, si no hubo conexión, y `unexpected_response`, si la respuesta no tiene la forma esperada.
- Un 401 también dispara el evento `api:unauthorized` en `document`. Quien lo escuche debe revisar que no esté ya en el ingreso antes de redirigir.

### Token CSRF

Los `POST` y `PATCH` llevan el token en el encabezado `X-CSRF-Token`, si ya hay uno. Las reglas están en [Sesión](api/sesion.md#token-csrf).

Las páginas no tienen que manejarlo: `auth.js` lo guarda con `setCsrfToken(token)` y lo borra con `clearCsrfToken()`.

El token vive solo en memoria y se pierde al recargar o cambiar de página. Por eso cada página con sesión lo recupera al cargar, antes de su primer `POST` o `PATCH`: lo hace [`guardPage`](#guardia-guardjs), que llama a `current()`.

### Filtros: `query.js`

`buildQuery(filters)` arma la consulta de una lista. La usan los módulos de `src/api/`, no las páginas:

```js
import { buildQuery } from './query.js';

buildQuery({ role: '', is_active: false, page: 2 }); // '?is_active=false&page=2'
```

Los filtros vacíos no se mandan; `false` sí, porque pide lo inactivo. Sin filtros da un texto vacío.

### Sesión: `auth.js`

`src/api/auth.js` tiene una función por cada ruta de [Sesión](api/sesion.md):

| Función                                              | Qué hace                    | Devuelve               |
| ---------------------------------------------------- | --------------------------- | ---------------------- |
| `login({ email, password })`                         | Inicia sesión               | `{ user, csrf_token }` |
| `current()`                                          | Da el usuario actual        | `{ user, csrf_token }` |
| `changePassword({ current_password, new_password })` | Cambia la contraseña propia | `{ user, csrf_token }` |
| `logout()`                                           | Cierra la sesión            | `null`                 |

```js
import { login } from '../api/auth.js';

const { user } = await login({ email, password });
location.replace(user.must_change_password ? paths.newPassword() : afterLogin);
```

- Las páginas internas no llaman a `current()`: el usuario se lo da [`guardPage`](#guardia-guardjs). La de ingreso sí, para saber si ya hay sesión.
- Las fallas llegan como `ApiError`, igual que en cualquier pedido.
- Un ingreso con datos incorrectos es un 401, así que también dispara `api:unauthorized`.
- Si otra pestaña inició sesión de nuevo o cambió la contraseña, el token de esta ya no sirve y la API responde 403 `csrf_invalid`. Se resuelve al recargar la página.

### Cuentas: `users.js`

`src/api/users.js` tiene una función por cada ruta de [Cuentas](api/cuentas.md). Todas son solo para Admin:

| Función                                  | Qué hace                             | Devuelve                                                |
| ---------------------------------------- | ------------------------------------ | ------------------------------------------------------- |
| `listUsers(filters)`                     | Da una página de cuentas             | `{ data, meta }`                                        |
| `createUser({ full_name, email, role })` | Crea una cuenta activa               | La cuenta, con `temporary_password` y su vencimiento    |
| `getUser(id)`                            | Da una cuenta                        | La cuenta                                               |
| `updateUser(id, changes)`                | Edita, activa o desactiva una cuenta | La cuenta ya cambiada                                   |
| `resetUserPassword(id)`                  | Genera otra contraseña temporal      | `{ temporary_password, temporary_password_expires_at }` |

```js
import { listUsers, updateUser } from '../api/users.js';

const { data, meta } = await listUsers({ role: 'professor', is_active: true, per_page: 100 });
await updateUser(4, { is_active: false });
```

- Los filtros son `role`, `is_active`, `q`, `page` y `per_page`. Los vacíos no se mandan; `false` sí, porque pide las inactivas.
- Solo `listUsers` devuelve también `meta`. Las demás dan directo lo que venía en `data`.
- `updateUser` recibe solo los campos que cambian. Si no quedaría un administrador activo, falla con `last_admin` (409).
- La API da la contraseña temporal una sola vez, y no se debe guardar en el navegador.

### Catálogos: `catalogs.js`

`src/api/catalogs.js` tiene las funciones de [Catálogos](api/catalogos.md). Los tres roles listan; crear y editar es solo para Admin:

| Función                                         | Qué hace                              | Devuelve                |
| ----------------------------------------------- | ------------------------------------- | ----------------------- |
| `listUnits(filters)`                            | Da una página de unidades             | `{ data, meta }`        |
| `createUnit({ name, symbol, allows_decimals })` | Crea una unidad activa                | La unidad               |
| `updateUnit(id, changes)`                       | Edita, activa o desactiva una unidad  | La unidad ya cambiada   |
| `listProducts(filters)`                         | Da una página de productos            | `{ data, meta }`        |
| `createProduct({ name, default_unit_id })`      | Crea un producto activo               | El producto             |
| `updateProduct(id, changes)`                    | Edita, activa o desactiva un producto | El producto ya cambiado |
| `listSections(filters)`                         | Da una página de secciones            | `{ data, meta }`        |
| `createSection({ name, school_year })`          | Crea una sección activa               | La sección              |
| `updateSection(id, changes)`                    | Edita, activa o desactiva una sección | La sección ya cambiada  |

- Las tres listas aceptan `is_active`, `page` y `per_page`. Los productos, además, `q`; las secciones, `school_year`.
- `updateUnit` falla con `unit_in_use` (409) si se desactiva una unidad que usa algún producto activo, y con `unit_has_decimals` (409) si se le quitan los decimales a una que ya tiene cantidades con decimales.
- `updateProduct` falla con `unit_inactive` (409) si se activa un producto con la unidad inactiva.

### Producciones: `productions.js`

`src/api/productions.js` tiene las funciones de [Producciones](api/producciones.md), para los tres roles:

| Función                         | Qué hace                      | Devuelve                  |
| ------------------------------- | ----------------------------- | ------------------------- |
| `listProductions(filters)`      | Da una página de producciones | `{ data, meta }`          |
| `getProduction(id)`             | Da una producción             | La producción             |
| `createProduction(production)`  | Registra una producción       | La producción             |
| `updateProduction(id, changes)` | Edita una producción          | La producción ya cambiada |
| `listPeople(filters)`           | Da una página de personas     | `{ data, meta }`          |

- `updateProduction` recibe solo los campos que cambian. Falla con `forbidden` (403) si un profesor edita una que no registró.

### Listas completas: `all-pages.js`

`listAllPages(list, filters)` llama a una función de lista las veces que haga falta, de 100 en 100, y da todos los elementos. Es para los `<select>`, que no pueden quedar incompletos:

```js
import { listAllPages } from '../api/all-pages.js';
import { listProducts } from '../api/catalogs.js';

const products = await listAllPages(listProducts, { is_active: true });
```

## 8. Sesión en las páginas

### Guardia: `guard.js`

Toda página interna empieza oculta, con `data-auth="pending"`, y llama a `guardPage` antes de pedir otros datos:

```html
<html lang="es" data-auth="pending"></html>
```

```js
import { guardPage } from '../core/guard.js';

const user = await guardPage();
```

`guardPage` devuelve el usuario y pone `data-auth="ready"`, que muestra la página. En los demás casos no termina:

| Caso                                          | Qué hace                                            |
| --------------------------------------------- | --------------------------------------------------- |
| No hay sesión                                 | Va al ingreso                                       |
| Falta cambiar la contraseña temporal          | Va a `paths.newPassword()`                          |
| No hay conexión o falla el servidor           | Muestra el error con un botón para reintentar       |
| La sesión termina después, en otro pedido     | Va al ingreso, al recibir `api:unauthorized`        |
| Se vuelve con el botón de atrás del navegador | Recarga la página si el navegador la había guardado |

- `guardPage({ allowPendingPassword: true })` también muestra la página si falta cambiar la contraseña temporal.
- La página de ingreso no la usa.
- Es una ayuda para la persona, no la protección: la API revisa la sesión en cada pedido.

#### Elementos solo para Admin

`guardPage` quita los elementos con `data-admin-only` antes de mostrar la página, si la persona no es Admin. Sirve para los enlaces del menú y para un botón como el de crear:

```html
<li data-admin-only>
  <a class="sidebar__link" href="/app/users.html">
    <i data-icon="users"></i>
    <span>Cuentas</span>
  </a>
</li>
```

- También lo lleva el enlace de la página actual, porque alguien puede llegar escribiendo la dirección.
- El código que busca uno de esos elementos lo hace después de `guardPage` y cuenta con que puede faltar.

### Cerrar sesión: `logout.js`

`initLogout` activa cada `<button data-logout>` de la página. Las clases `sidebar__link`, `mobile-nav__link` y `mobile-sheet__link` sirven también en un `<button>`:

```html
<button type="button" class="sidebar__link" data-logout>
  <i data-icon="logout"></i>
  <span>Cerrar sesión</span>
</button>
```

```js
import { initLogout } from '../core/logout.js';

initLogout();
```

- Al cerrar la sesión va al ingreso. Un 401 cuenta como cerrada.
- Con otra falla muestra un toast con `role="alert"`, que queda hasta el siguiente intento: en una computadora compartida, la persona debe notar que su sesión sigue abierta.

### Ingreso: `login.js`

`src/pages/login.js` es el código de `index.html`. Si la persona ya tiene sesión, la lleva adentro sin pedir los datos.

Después de ingresar va a `afterLogin` o, si la contraseña es temporal, a `paths.newPassword()`. Reemplaza la página en el historial, así que el botón de atrás no vuelve al ingreso.

| Caso                          | Qué ve la persona                                                     |
| ----------------------------- | --------------------------------------------------------------------- |
| Falta un dato                 | El error debajo del campo, sin llamar a la API                        |
| Error de validación de la API | El error debajo de cada campo                                         |
| Datos incorrectos (401)       | El mensaje de la API; se borra la contraseña y el foco va a ese campo |
| Demasiados intentos (429)     | Cuánto falta, según `retryAfter`                                      |
| Sin conexión                  | Un aviso para revisar la conexión                                     |
| Otra falla                    | El mensaje de la API, o uno general si el error no viene de ella      |

Con un 429, el mensaje empieza con «Demasiados intentos.» y sigue así:

| `retryAfter` | Mensaje                                                   |
| ------------ | --------------------------------------------------------- |
| 120 o más    | «Intente de nuevo en N minutos.», redondeado hacia arriba |
| De 60 a 119  | «Intente de nuevo en 1 minuto.»                           |
| Menos de 60  | «Intente de nuevo en menos de un minuto.»                 |
| `null`       | «Espere unos minutos.»                                    |

- Si se sabe cuánto falta, el botón queda desactivado ese tiempo. Al terminar se activa y el aviso se quita. Con `null` no se desactiva.
- La espera vive solo en la página. Al recargarla el botón vuelve a estar activo, pero la API mantiene el límite.

### Contraseña temporal: `new-password.js`

`src/pages/new-password.js` es el código de `app/new-password.html`. Ahí llega quien ingresa con una contraseña temporal, y no puede usar las demás páginas internas hasta cambiarla. Por eso llama a `guardPage({ allowPendingPassword: true })`.

| Campo                 | `name`             | `autocomplete`     |
| --------------------- | ------------------ | ------------------ |
| Contraseña temporal   | `current_password` | `current-password` |
| Contraseña nueva      | `new_password`     | `new-password`     |
| Repetir la contraseña | `confirm_password` | `new-password`     |

Los requisitos, la coincidencia y los errores funcionan como en el [formulario de contraseña](#formulario-de-contraseña), con dos diferencias:

- Si la contraseña temporal no es la correcta, dice «La contraseña temporal no es correcta.» y no el mensaje de la API, que habla de la «actual».
- Al guardar va a `afterLogin` y reemplaza la página en el historial, así que el botón de atrás no vuelve a ella.

### Perfil: `profile.js`

`src/pages/profile.js` es el código de `app/profile.html`, una página interna con menú lateral y menú de celular. Llama a `guardPage()` sin opciones: con una contraseña temporal pendiente no se puede ver.

Tiene dos partes, una al lado de la otra desde 816 px de contenido; con menos, la tarjeta va arriba:

- **La [tarjeta de la persona](#tarjeta-de-una-persona-user-cardjs):** el nombre, el correo y el rol con su descripción. Son solo de lectura. Debajo dice a quién pedirle una corrección; a Admin le muestra un enlace a Cuentas.
- **Cambiar la contraseña:** el [formulario de contraseña](#formulario-de-contraseña).

| Clase              | Uso                                                         |
| ------------------ | ----------------------------------------------------------- |
| `profile`          | Contenedor; su ancho decide si van al lado                  |
| `profile__columns` | Las dos partes                                              |
| `profile__card`    | Tarjeta blanca del formulario                               |
| `profile__success` | Aviso de éxito; se suma a `message` y `message--success`    |
| `profile__form`    | Formulario, de hasta 390 px; en celular ocupa todo el ancho |

- Al cambiar la contraseña, la persona sigue en el perfil y ve arriba del formulario «La contraseña quedó cambiada. Se cerraron sus otras sesiones.».
- El aviso recibe el foco, para que quede a la vista y lo lea el lector de pantalla. Se quita al enviar de nuevo.

### Cuentas: `pages/users.js`

`src/pages/users.js` es el código de `app/users.html`, donde Admin ve quién entra al sistema. Usa la [lista](#lista-de-una-página-record-listjs) y los [diálogos de cuentas](#diálogos-de-cuentas). A los demás roles la API les responde 403, y la página muestra ese mensaje.

De cada persona se ven las iniciales, el nombre, el correo, el rol, el estado y el último ingreso, o «Nunca» si no ha entrado.

| Acción              | Dónde                              | Qué hace                                                                                                   |
| ------------------- | ---------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| Crear cuenta        | Arriba, junto al título            | Abre `showCreateUser` y, con la cuenta creada, `showTemporaryPassword`; se quita si la persona no es Admin |
| Abrir una cuenta    | En su fila o su tarjeta            | Abre el [panel](#panel-de-una-cuenta-user-paneljs)                                                         |
| Editar              | En el panel                        | Cambia el nombre, el correo y el rol; en la cuenta propia, el rol no                                       |
| Contraseña temporal | En el panel, menos en el propio    | La genera y abre `showTemporaryPassword`                                                                   |
| Desactivar          | En el panel, menos en el propio    | Abre `confirmDeactivation` y después hace el pedido                                                        |
| Activar             | En el panel de una cuenta inactiva | Hace el pedido, sin confirmar                                                                              |

### Registrar producción: `register.js`

`src/pages/register.js` es el código de `app/register.html`, para los tres roles. Tiene el [formulario](#formulario-de-una-producción-production-formjs) y las [recientes](#repetir-una-reciente-recent-productionsjs), una parte al lado de la otra desde 640 px de contenido; con menos, y siempre en celular, las recientes van debajo.

| Caso                                        | Qué ve la persona                                                                                                                                  |
| ------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| Se guardó                                   | Un aviso con el código, los datos y el enlace «Ver el registro», que recibe el foco. Sigue en la página, con la cantidad y la materia prima vacías |
| Repite una reciente                         | Los datos copiados, menos la fecha, y el foco en la cantidad                                                                                       |
| Repite una con algo que ya no se puede usar | Un aviso, que recibe el foco, con los campos que faltan                                                                                            |
| No se pudieron cargar los datos             | El error con un botón «Reintentar»                                                                                                                 |

Se abre desde el menú de celular y, en pantallas más anchas, con el botón de la lista de producciones.

### Producciones: `pages/productions.js`

`src/pages/productions.js` es el código de `app/productions.html`, para los tres roles. Usa la [lista](#lista-de-una-página-record-listjs), de 20 en 20, con los [filtros](#filtros-de-producciones-production-filtersjs) y la [paginación](#páginas-de-una-lista-paginationjs). Debajo del título dice cuántas hay, con los filtros aplicados.

- **Dirección:** lleva los filtros y la página con los nombres de la API, como `?status=edited&page=2`, para conservarlos al recargar y al volver. El botón de atrás sale de la página en vez de recorrer los filtros.
- **Cambiar un filtro** vuelve a la página 1. **Cambiar de página** lleva el foco al título.
- **La fecha** se escribe con `formatShortDay`, que da 21/12/2026 a partir del texto, sin convertirla.
- **Cada producción** enlaza a su [detalle](#una-producción-pagesproductionjs), con `getHref`.

| Caso                                | Qué ve la persona                                                              |
| ----------------------------------- | ------------------------------------------------------------------------------ |
| No hay registros                    | «Todavía no hay producciones.»                                                 |
| Ninguno cumple los filtros          | «Ninguna producción coincide con los filtros.» y el botón «Quitar los filtros» |
| La página de la dirección no existe | La última                                                                      |
| Un filtro no sirve (422)            | El mensaje debajo de su campo, sin la lista                                    |
| Otra falla                          | El error con un botón «Reintentar»                                             |

### Una producción: `pages/production.js`

`src/pages/production.js` es el código de `app/production.html?id=7`, para los tres roles. Muestra los datos de una producción y, a quien puede, le da el botón «Editar». La API lo dice en `can_edit` y revisa el permiso igual al guardar.

- **«Volver a producciones»** conserva los filtros y la página si se llegó desde la lista. Los toma de `document.referrer`, solo si es la lista de este mismo sitio. Si no, va a la lista sin filtros.
- **La fecha** se escribe con `formatLongDay`, como «18 de diciembre de 2026». «Última edición» solo sale si está editada.
- **La edición** reemplaza los datos en la misma página, con [`ProductionEditor`](#editar-una-producción-production-editorjs). El foco va al primer campo; al cancelar, a «Editar».

| Caso                                      | Qué ve la persona                                                    |
| ----------------------------------------- | -------------------------------------------------------------------- |
| El id falta, no es válido o no existe     | «Esta producción no existe.» y el enlace a la lista                  |
| No se pudo cargar                         | El error con un botón «Reintentar»                                   |
| No se pudieron cargar los datos al editar | El error arriba de los datos; «Editar» sigue disponible              |
| Se guardó                                 | Los datos nuevos y el aviso «Cambios guardados.», que recibe el foco |
| No cambió nada                            | Los datos, igual que al cancelar                                     |
| No se pudo guardar                        | El error en el formulario, sin perder lo escrito                     |

### Productos: `pages/products.js`

`src/pages/products.js` es el código de `app/products.html`. Tiene dos vistas, productos y unidades, que se eligen con [botones](#botones-para-elegir-una-opción). De cada producto se ven el nombre, la unidad, cuántas producciones lo usan y el estado.

### Secciones: `pages/sections.js`

`src/pages/sections.js` es el código de `app/sections.html`. Muestra las secciones de un curso lectivo, que se elige con [botones](#botones-para-elegir-una-opción): desde `FIRST_YEAR`, de `dates.js`, hasta el año siguiente al actual. De cada una se ven el nombre, que es texto libre de hasta 20 caracteres, cuántas producciones la usan y el estado.

### Qué tienen igual los catálogos

Productos, unidades y secciones usan la [lista](#lista-de-una-página-record-listjs) y los [diálogos de catálogos](#diálogos-de-catálogos). Los tres roles las ven, y solo Admin tiene botones:

| Acción              | Dónde                   | Qué hace                                               |
| ------------------- | ----------------------- | ------------------------------------------------------ |
| Agregar             | Arriba, junto al título | Abre el diálogo vacío                                  |
| Editar              | En cada fila            | Abre el diálogo con los datos                          |
| Activar, desactivar | En cada fila            | Hace el pedido sin confirmar, porque se puede deshacer |

- **La elección va en la dirección,** para conservarla al recargar: `?view=units` en Productos y `?year=2027` en Secciones. Con un valor que no existe se ven los productos o el año actual. El botón de atrás sale de la página en vez de recorrer las elecciones.
- **Registros:** la columna sale de `production_count`, que da la API. En la tarjeta dice «3 registros», «1 registro» o «Sin registros».
- **Unidades antes que productos:** agregar o editar un producto pide primero las unidades activas. Para agregar tiene que haber al menos una.
- **Los 409 de la API,** como el de una unidad en uso, se ven como cualquier error de una acción.

## 9. Decisiones de diseño

- **Foco verde sobre claro y maíz en el menú lateral.** El contorno debe contrastar al menos 3 con su fondo. El verde tiene 5.67 sobre la página, pero 2.11 sobre el menú; el maíz tiene 7.77 sobre el menú, pero 1.54 sobre la página.
- **El mismo contorno de foco en todo, también en los campos.** Se usa `outline` y no `box-shadow`: el foco se reconoce igual en cualquier control y se conserva en el modo de alto contraste, que quita las sombras.
- **Clases en inglés.** Siguen el idioma del código. El texto que ve la persona va en español.
- **`status--voided` para lo anulado.** Usa la misma palabra que `voided_at` en el [modelo de datos](modelo-de-datos.md).
- **Solo `GET`, `POST` y `PATCH`.** La API no tiene `PUT` ni `DELETE`, porque nada se borra: se anula o se desactiva.
- **El toast sube en celular.** Queda a 80 px del borde para no tapar el menú, que mide 64 px.
- **El menú lateral recuerda si está plegado.** Lo guarda en `localStorage`, con la clave `sidebar-collapsed`. Vale para ese navegador, no para la cuenta. Si el almacenamiento está bloqueado, el menú funciona igual, pero no lo recuerda.
