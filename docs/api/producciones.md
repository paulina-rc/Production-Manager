# Producciones

Este documento describe las rutas para listar, registrar, ver, editar y anular producciones, la de su historial y la lista de personas que usan el formulario y los filtros.

La forma de los pedidos, las respuestas y los errores está en las [convenciones de la API](convenciones.md). Aquí solo va lo propio de este módulo.

## Rutas

| Método  | Ruta                            | Qué hace                           | Quién puede usarla                                             | Token CSRF |
| ------- | ------------------------------- | ---------------------------------- | -------------------------------------------------------------- | ---------- |
| `GET`   | `/api/productions`              | Lista las producciones             | Todo rol con sesión                                            | No         |
| `POST`  | `/api/productions`              | Registra una producción            | Todo rol con sesión                                            | Sí         |
| `GET`   | `/api/productions/{id}`         | Devuelve una producción            | Todo rol con sesión                                            | No         |
| `PATCH` | `/api/productions/{id}`         | Edita una producción               | Admin y Administración, todas; Profesor, solo las que registró | Sí         |
| `POST`  | `/api/productions/{id}/void`    | Anula una producción               | Admin y Administración, todas; Profesor, solo las que registró | Sí         |
| `GET`   | `/api/productions/{id}/history` | Lee el historial de una producción | Todo rol con sesión                                            | No         |
| `GET`   | `/api/people`                   | Lista las personas con una cuenta  | Todo rol con sesión                                            | No         |

Solo `POST /api/productions` responde 201; las demás rutas, 200. Si un profesor edita o anula una producción que registró otra persona, aunque sea quien la procesó, la API responde 403 `forbidden`. El detalle está en los [permisos por rol](../permisos.md#qué-significa-las-que-registró).

## Forma de una producción

| Campo             | Tipo         | Qué dice                                                                                        |
| ----------------- | ------------ | ----------------------------------------------------------------------------------------------- |
| `id`              | Número       | Id de la producción                                                                             |
| `code`            | Texto        | Código, como `PM-0007`; [sale del `id`](../decisiones/0008-codigo-de-produccion.md) y no cambia |
| `production_date` | Fecha        | Día en que se produjo                                                                           |
| `product`         | Objeto       | Qué se produjo: `id` y `name`                                                                   |
| `section`         | Objeto       | Con qué sección: `id`, `name` y `school_year`                                                   |
| `quantity`        | Texto        | Cuánto se produjo, con punto y dos decimales                                                    |
| `unit`            | Objeto       | Unidad de la cantidad: `id`, `name`, `symbol` y `allows_decimals`                               |
| `raw_materials`   | Texto        | Materia prima usada                                                                             |
| `registered_by`   | Objeto       | Quién la registró: `id` y `full_name`                                                           |
| `processed_by`    | Objeto       | Quién la procesó: `id` y `full_name`                                                            |
| `status`          | Texto        | `registered`, `edited` o `voided`                                                               |
| `voided_at`       | Fecha y hora | Cuándo se anuló; `null` si no está anulada                                                      |
| `voided_by`       | Objeto       | Quién la anuló: `id` y `full_name`; `null` si no está anulada                                   |
| `void_reason`     | Texto        | Por qué se anuló; `null` si no está anulada                                                     |
| `can_edit`        | Sí o no      | Si quien hace el pedido puede editarla o anularla                                               |
| `created_at`      | Fecha y hora | Cuándo se registró                                                                              |
| `updated_at`      | Fecha y hora | Cuándo se modificó por última vez                                                               |

- **Se envían ids y se reciben objetos.** Al registrar o editar se mandan `product_id`, `section_id` y `processed_by` como números. La respuesta trae los objetos `product`, `section` y `processed_by`, para mostrar los nombres sin hacer otro pedido.
- **`status` no se guarda:** [se calcula](../modelo-de-datos.md#el-estado-se-calcula). Es `voided` si está anulada, aunque antes se haya editado; `edited` si el historial tiene al menos una edición, y `registered` en los demás casos.
- **`voided_at`, `voided_by` y `void_reason`** van siempre en la respuesta: los tres con valor o los tres en `null`.
- **`can_edit` es un solo campo** porque el permiso para editar y para anular es el mismo. En una producción anulada es `false` para todos.
- **`can_edit` solo sirve para esconder los botones.** La API revisa el permiso igual cada vez que se edita o se anula.

```json
{
  "data": {
    "id": 7,
    "code": "PM-0007",
    "production_date": "2027-03-08",
    "product": { "id": 5, "name": "Producto de ejemplo" },
    "section": { "id": 3, "name": "10-3", "school_year": 2027 },
    "quantity": "12.50",
    "unit": {
      "id": 1,
      "name": "Kilogramo",
      "symbol": "kg",
      "allows_decimals": true
    },
    "raw_materials": "Materia prima de ejemplo",
    "registered_by": { "id": 4, "full_name": "Persona de Ejemplo" },
    "processed_by": { "id": 4, "full_name": "Persona de Ejemplo" },
    "status": "registered",
    "voided_at": null,
    "voided_by": null,
    "void_reason": null,
    "can_edit": true,
    "created_at": "2027-03-08T20:15:00Z",
    "updated_at": "2027-03-08T20:15:00Z"
  }
}
```

## Datos de una producción

Al registrar son obligatorios `production_date`, `product_id`, `section_id`, `quantity`, `raw_materials` y `processed_by`. Los seis se pueden editar.

- **`production_date`** es una fecha real en `YYYY-MM-DD`, [de lunes a viernes y no futura](../modelo-de-datos.md#solo-de-lunes-a-viernes-y-nunca-en-el-futuro) según el día de hoy en Costa Rica.
- **`quantity`** se manda como texto con punto o como número. Es mayor que cero, hasta 99999999.99 y con un máximo de 2 decimales. Lo que no cumple se rechaza: nunca se redondea.
- **Si la unidad no acepta decimales,** `"12.50"` se rechaza. `"12.00"` sí se acepta, porque es un entero y así lo devuelve la API.
- **`raw_materials`** tiene de 1 a 2000 caracteres. Se guarda sin espacios alrededor y conserva los saltos de línea. [Ahí no se escriben nombres de personas](../privacidad.md#datos-de-estudiantes).
- **`product_id`, `section_id` y `processed_by`** deben existir y estar activos al registrar. Al editar, vea [Datos inactivos](#datos-inactivos).
- **La fecha y la sección son [del mismo año](../modelo-de-datos.md#la-fecha-y-la-sección-son-del-mismo-año):** el de `production_date` debe ser igual al `school_year` de la sección. También se revisa al editar, aunque cambie solo la fecha. El error va siempre en `section_id`.

Cada campo con error lleva un solo mensaje, el primero que corresponda en este orden:

| Campo             | Caso                                           | Mensaje                                                     |
| ----------------- | ---------------------------------------------- | ----------------------------------------------------------- |
| `production_date` | Falta o está vacía                             | «Escriba la fecha.»                                         |
| `production_date` | No es una fecha real en `YYYY-MM-DD`           | «La fecha no es válida.»                                    |
| `production_date` | Es sábado o domingo                            | «La fecha debe ser de lunes a viernes.»                     |
| `production_date` | Es posterior a hoy                             | «La fecha no puede ser futura.»                             |
| `product_id`      | Falta, está vacío o no es un número entero     | «Elija un producto.»                                        |
| `product_id`      | El producto no existe o está inactivo          | «Elija un producto activo.»                                 |
| `section_id`      | Falta, está vacío o no es un número entero     | «Elija una sección.»                                        |
| `section_id`      | La sección no existe o está inactiva           | «Elija una sección activa.»                                 |
| `section_id`      | La sección es de otro año que la fecha         | «Elija una sección del mismo año que la fecha.»             |
| `quantity`        | Falta o está vacía                             | «Escriba la cantidad.»                                      |
| `quantity`        | No es un número con punto                      | «Escriba un número, con punto para los decimales.»          |
| `quantity`        | Es cero o menor                                | «La cantidad debe ser mayor que cero.»                      |
| `quantity`        | Pasa de 99999999.99                            | «La cantidad es muy grande. Use hasta 99999999.99.»         |
| `quantity`        | Tiene más de 2 decimales                       | «Use hasta 2 decimales.»                                    |
| `quantity`        | Tiene decimales y la unidad no los acepta      | «Esta unidad no acepta decimales.»                          |
| `raw_materials`   | Falta, está vacía o no es texto                | «Escriba la materia prima.»                                 |
| `raw_materials`   | Pasa de 2000 caracteres                        | «La materia prima es muy larga. Use hasta 2000 caracteres.» |
| `processed_by`    | Falta, está vacío o no es un número entero     | «Elija quién la procesó.»                                   |
| `processed_by`    | La persona no existe o su cuenta está inactiva | «Elija una persona con la cuenta activa.»                   |

Una regla que depende de dos datos solo se revisa si los dos sirven: con una fecha no válida no se compara el año de la sección, y con un producto no válido no se sabe si la unidad acepta decimales.

### Lo que pone el sistema

`unit_id`, `registered_by` y el código no se envían:

- **La unidad** [se copia del producto](../modelo-de-datos.md#la-unidad-se-copia-al-registrar).
- **`registered_by`** es quien tiene la sesión, y no cambia al editar.
- **El código** sale del `id`.

La API no toma en cuenta los campos que no conoce o que la ruta no acepta, tampoco estos.

### Ejemplo

Pedido:

```http
POST /api/productions
Content-Type: application/json
X-CSRF-Token: token-de-ejemplo-1

{
  "production_date": "2027-03-08",
  "product_id": 5,
  "section_id": 3,
  "quantity": "12.50",
  "raw_materials": "Materia prima de ejemplo",
  "processed_by": 4
}
```

La respuesta 201 es la del ejemplo de [Forma de una producción](#forma-de-una-producción).

Respuesta 422, con un domingo, una unidad sin decimales y sin materia prima:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Revise los campos marcados.",
    "fields": {
      "production_date": "La fecha debe ser de lunes a viernes.",
      "quantity": "Esta unidad no acepta decimales.",
      "raw_materials": "Escriba la materia prima."
    }
  }
}
```

## Reglas al editar

- `PATCH` recibe solo los campos que cambian, al menos uno. Un campo vacío o en `null` es un error, no se ignora.
- Mandar el mismo valor que ya tenía no cuenta como un cambio. `"12.5"` y `"12.50"` son la misma cantidad.
- Si nada cambia de verdad, responde 200 con la producción igual: no se toca `updated_at`, no se agrega historial y `status` sigue como estaba.
- Si hay un error, no se guarda ninguno de los cambios.

### Datos inactivos

Un producto, una sección o una persona que ya estaban en el registro se conservan aunque ahora estén inactivos, también si se manda el mismo id. Para cambiar a otro, ese otro debe estar activo.

### Cambio de producto

La unidad pasa a la del producto nuevo y la cantidad se valida otra vez, aunque no se haya enviado. Si la producción tenía `"12.50"` y la unidad nueva no acepta decimales, responde 422 con el error en `quantity`.

Si el producto no cambia, la unidad tampoco, aunque el producto ya tenga otra unidad habitual.

## Anular una producción

`POST /api/productions/{id}/void` recibe solo `reason`, el motivo. Es un texto de 1 a 500 caracteres y se guarda sin espacios alrededor. [Ahí no se escriben nombres de personas](../privacidad.md#datos-de-estudiantes).

| Campo    | Caso                            | Mensaje                                             |
| -------- | ------------------------------- | --------------------------------------------------- |
| `reason` | Falta, está vacío o no es texto | «Escriba el motivo.»                                |
| `reason` | Pasa de 500 caracteres          | «El motivo es muy largo. Use hasta 500 caracteres.» |

Los dos casos responden 422.

- **Es definitivo.** Una anulación no se puede deshacer. Si fue un error, la producción se registra otra vez.
- **[No se borra](../modelo-de-datos.md#nada-se-borra).** Conserva sus datos y su código, sigue en la lista y deja de contar en los reportes.
- **Sí cuenta en los catálogos:** en el `production_count` de su [producto](catalogos.md#productos) y de su [sección](catalogos.md#secciones), y en la regla [`unit_has_decimals`](catalogos.md#quitar-los-decimales-a-una-unidad-en-uso), porque sigue visible con su producto, su sección y su cantidad.
- **Actualiza `updated_at`** y guarda su fila del [historial](#historial) en la misma transacción.

### Una producción anulada no cambia

No se edita ni se anula otra vez: las dos cosas responden 409 con `production_voided` y no cambian nada. Vale también con pedidos simultáneos: si dos personas la anulan a la vez, se guarda la primera anulación y la segunda recibe el 409.

### Ejemplo

Pedido:

```http
POST /api/productions/7/void
Content-Type: application/json
X-CSRF-Token: token-de-ejemplo-1

{
  "reason": "Motivo de ejemplo"
}
```

Respuesta 200, de una producción que antes se había editado:

```json
{
  "data": {
    "id": 7,
    "code": "PM-0007",
    "production_date": "2027-03-08",
    "product": { "id": 5, "name": "Producto de ejemplo" },
    "section": { "id": 3, "name": "10-3", "school_year": 2027 },
    "quantity": "15.00",
    "unit": {
      "id": 1,
      "name": "Kilogramo",
      "symbol": "kg",
      "allows_decimals": true
    },
    "raw_materials": "Materia prima de ejemplo",
    "registered_by": { "id": 4, "full_name": "Persona de Ejemplo" },
    "processed_by": { "id": 4, "full_name": "Persona de Ejemplo" },
    "status": "voided",
    "voided_at": "2027-03-10T16:30:00Z",
    "voided_by": { "id": 6, "full_name": "Otra Persona de Ejemplo" },
    "void_reason": "Motivo de ejemplo",
    "can_edit": false,
    "created_at": "2027-03-08T20:15:00Z",
    "updated_at": "2027-03-10T16:30:00Z"
  }
}
```

Respuesta 409, si ya estaba anulada:

```json
{
  "error": {
    "code": "production_voided",
    "message": "Esta producción está anulada y ya no se puede cambiar."
  }
}
```

## Historial

Registrar, editar y anular guardan la producción y su fila de [`change_log`](../modelo-de-datos.md#change_log) [en la misma transacción](../modelo-de-datos.md#la-producción-y-su-historial-se-guardan-juntos): se guardan las dos o ninguna.

`GET /api/productions/{id}/history` responde con esas filas en `data` y la [paginación](convenciones.md#respuesta-con-éxito) en `meta`. También se puede leer el historial de una producción anulada.

**Orden:** del cambio más nuevo al más viejo, por `id`, de mayor a menor.

**Paginación:** `page` y `per_page`, con los mismos valores y [mensajes](cuentas.md#errores) que en [Cuentas](cuentas.md#filtros).

Cada cambio trae estos campos:

| Campo        | Tipo         | Qué dice                                                                                               |
| ------------ | ------------ | ------------------------------------------------------------------------------------------------------ |
| `id`         | Número       | Id del cambio                                                                                          |
| `action`     | Texto        | `create`, `update` o `void`: si se registró, se editó o se anuló                                       |
| `user`       | Objeto       | Quién lo hizo: `id`, `full_name` y `role`                                                              |
| `changes`    | Lista        | Qué campos cambiaron, con la forma y los casos del [modelo de datos](../modelo-de-datos.md#change_log) |
| `reason`     | Texto        | El motivo; `null` si no hay                                                                            |
| `created_at` | Fecha y hora | Cuándo se hizo                                                                                         |

En `user`, `full_name` y `role` son el nombre y el rol que la persona tenía en ese momento, aunque después cambien en su cuenta.

### Ejemplo

Pedido:

```http
GET /api/productions/7/history
```

Respuesta 200, con una anulación, una edición y el registro inicial:

```json
{
  "data": [
    {
      "id": 23,
      "action": "void",
      "user": {
        "id": 6,
        "full_name": "Otra Persona de Ejemplo",
        "role": "administration"
      },
      "changes": [],
      "reason": "Motivo de ejemplo",
      "created_at": "2027-03-10T16:30:00Z"
    },
    {
      "id": 15,
      "action": "update",
      "user": {
        "id": 4,
        "full_name": "Persona de Ejemplo",
        "role": "professor"
      },
      "changes": [{ "field": "quantity", "from": "12.50", "to": "15.00" }],
      "reason": null,
      "created_at": "2027-03-09T14:05:00Z"
    },
    {
      "id": 12,
      "action": "create",
      "user": {
        "id": 4,
        "full_name": "Persona de Ejemplo",
        "role": "professor"
      },
      "changes": [
        { "field": "production_date", "from": null, "to": "2027-03-08" },
        {
          "field": "product",
          "from": null,
          "to": { "id": 5, "name": "Producto de ejemplo" }
        },
        { "field": "section", "from": null, "to": { "id": 3, "name": "10-3" } },
        { "field": "quantity", "from": null, "to": "12.50" },
        {
          "field": "unit",
          "from": null,
          "to": { "id": 1, "name": "Kilogramo" }
        },
        {
          "field": "raw_materials",
          "from": null,
          "to": "Materia prima de ejemplo"
        },
        {
          "field": "processed_by",
          "from": null,
          "to": { "id": 4, "name": "Persona de Ejemplo" }
        }
      ],
      "reason": null,
      "created_at": "2027-03-08T20:15:00Z"
    }
  ],
  "meta": { "page": 1, "per_page": 50, "total": 3 }
}
```

## Lista de producciones

`GET /api/productions` responde con [producciones](#forma-de-una-producción) completas en `data` y la [paginación](convenciones.md#respuesta-con-éxito) en `meta`.

**Orden:** por `production_date`, de la más nueva a la más vieja, y luego por `id`, de mayor a menor.

### Filtros

Todos son opcionales y se combinan. Uno vacío es igual a no mandarlo.

| Filtro             | Qué hace                                                              | Si no sirve, 422 con                          |
| ------------------ | --------------------------------------------------------------------- | --------------------------------------------- |
| `date_from`        | Las de ese día en adelante, incluido                                  | «La fecha no es válida.»                      |
| `date_to`          | Las de ese día hacia atrás, incluido                                  | «La fecha no es válida.»                      |
| `product_id`       | Las de ese producto                                                   | «Elija un producto válido.»                   |
| `section_id`       | Las de esa sección                                                    | «Elija una sección válida.»                   |
| `status`           | Las que tienen ese estado: `registered`, `edited` o `voided`          | «Elija un estado válido.»                     |
| `person_id`        | Las que esa persona registró o procesó                                | «Elija una persona válida.»                   |
| `page`, `per_page` | Lo mismo que en [Cuentas](cuentas.md#filtros), con los mismos valores | Los [mensajes de Cuentas](cuentas.md#errores) |

- Con `status=edited` no salen las anuladas, aunque se hayan editado antes. Sin el filtro salen todas, también las anuladas.
- Las fechas van en `YYYY-MM-DD`. Como filtro sirve cualquier día, también un sábado, un domingo o uno futuro.
- `date_from` no puede ser posterior a `date_to`. Si lo es, 422 con «La fecha inicial no puede ser posterior a la final.» en `date_from`.
- Un id es un número entero desde 1; con otro valor responde 422. Si tiene esa forma pero no existe, la lista sale vacía.

### Ejemplo

Pedido:

```http
GET /api/productions?date_from=2027-03-01&date_to=2027-03-31&person_id=4
```

Respuesta 200:

```json
{
  "data": [
    {
      "id": 7,
      "code": "PM-0007",
      "production_date": "2027-03-08",
      "product": { "id": 5, "name": "Producto de ejemplo" },
      "section": { "id": 3, "name": "10-3", "school_year": 2027 },
      "quantity": "12.50",
      "unit": {
        "id": 1,
        "name": "Kilogramo",
        "symbol": "kg",
        "allows_decimals": true
      },
      "raw_materials": "Materia prima de ejemplo",
      "registered_by": { "id": 4, "full_name": "Persona de Ejemplo" },
      "processed_by": { "id": 4, "full_name": "Persona de Ejemplo" },
      "status": "registered",
      "voided_at": null,
      "voided_by": null,
      "void_reason": null,
      "can_edit": true,
      "created_at": "2027-03-08T20:15:00Z",
      "updated_at": "2027-03-08T20:15:00Z"
    }
  ],
  "meta": { "page": 1, "per_page": 50, "total": 1 }
}
```

## Personas

`GET /api/people` sirve para elegir quién procesó una producción y para filtrar la lista por persona. Existe porque [`/api/users`](cuentas.md) es solo para Admin y trae datos que los demás roles no deben ver, como el correo.

Cada persona trae solo estos campos:

| Campo       | Tipo    | Qué dice                              |
| ----------- | ------- | ------------------------------------- |
| `id`        | Número  | Id de su cuenta                       |
| `full_name` | Texto   | Nombre                                |
| `is_active` | Sí o no | Si se puede elegir como quien procesó |

- **Filtros:** `is_active`, `page` y `per_page`, con los mismos valores y [mensajes](cuentas.md#errores) que en [Cuentas](cuentas.md#filtros). Sin `is_active` salen todas, porque una persona inactiva puede tener producciones anteriores.
- **Orden:** por nombre y luego por `id`.

```json
{
  "data": [{ "id": 4, "full_name": "Persona de Ejemplo", "is_active": true }],
  "meta": { "page": 1, "per_page": 50, "total": 1 }
}
```

## Errores

Los generales están en las [convenciones](convenciones.md#error), y los de sesión, contraseña temporal y token CSRF, en [Sesión](sesion.md#orden-de-las-revisiones). En este módulo:

| HTTP | `code`              | Cuándo                                                                                                      |
| ---- | ------------------- | ----------------------------------------------------------------------------------------------------------- |
| 400  | `bad_request`       | El cuerpo no es un objeto JSON en `application/json`, o un `PATCH` no trae ningún campo que esa ruta acepte |
| 403  | `forbidden`         | Un profesor edita o anula una producción que registró otra persona                                          |
| 404  | `not_found`         | No hay una producción con ese id, o no es un número                                                         |
| 409  | `production_voided` | Se edita o se anula una [producción ya anulada](#una-producción-anulada-no-cambia)                          |
| 422  | `validation_failed` | Un campo o un filtro no cumple las reglas                                                                   |

Se revisan en este orden: sesión, 404, permiso sobre el registro, 409, y 400 o 422.

- **El permiso va después del 404** porque depende de quién registró la producción.
- **El 409 va antes que los datos,** al revés que en [Cuentas](cuentas.md#errores-comunes-a-todas-las-rutas), porque ningún dato corregido permitiría cambiar una producción anulada.

## Pendiente

Todavía no están en la API los meses cerrados: por ahora ninguna de estas rutas revisa si el mes está cerrado.
