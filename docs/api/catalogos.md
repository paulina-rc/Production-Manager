# Catálogos

Este documento describe las rutas para listar, crear y editar unidades, productos y secciones.

La forma de los pedidos, las respuestas y los errores está en las [convenciones de la API](convenciones.md). Aquí solo va lo propio de este módulo.

## Rutas

| Método  | Ruta                 | Qué hace                            | Quién puede usarla  | Token CSRF |
| ------- | -------------------- | ----------------------------------- | ------------------- | ---------- |
| `GET`   | `/api/units`         | Lista las unidades                  | Todo rol con sesión | No         |
| `POST`  | `/api/units`         | Crea una unidad                     | Solo Admin          | Sí         |
| `GET`   | `/api/units/{id}`    | Devuelve una unidad                 | Todo rol con sesión | No         |
| `PATCH` | `/api/units/{id}`    | Edita, activa o desactiva           | Solo Admin          | Sí         |
| `GET`   | `/api/products`      | Lista los productos                 | Todo rol con sesión | No         |
| `POST`  | `/api/products`      | Crea un producto                    | Solo Admin          | Sí         |
| `GET`   | `/api/products/{id}` | Devuelve un producto                | Todo rol con sesión | No         |
| `PATCH` | `/api/products/{id}` | Edita, activa o desactiva           | Solo Admin          | Sí         |
| `GET`   | `/api/sections`      | Lista las secciones                 | Todo rol con sesión | No         |
| `POST`  | `/api/sections`      | Crea una sección                    | Solo Admin          | Sí         |
| `GET`   | `/api/sections/{id}` | Devuelve una sección                | Todo rol con sesión | No         |
| `PATCH` | `/api/sections/{id}` | Edita el nombre, activa o desactiva | Solo Admin          | Sí         |

Los tres roles leen los catálogos porque los necesitan para registrar producciones. El detalle está en los [permisos por rol](../permisos.md).

Las listas y los `GET` de un elemento incluyen lo activo y lo inactivo. `POST` responde 201 y los demás, 200, siempre con la forma del elemento que se describe abajo.

## Reglas comunes

- Los textos se guardan sin espacios alrededor.
- Los valores únicos se comparan sin distinguir mayúsculas ni tildes, y cuentan también los inactivos. La ñ cuenta como n: «Piña» y «Pina» son el mismo nombre. Un valor repetido es un 422 con el mensaje en `fields`, también si dos pedidos llegan a la vez.
- Lo que se crea queda activo. `is_active` solo se acepta al editar.
- `PATCH` recibe solo los campos que cambian, al menos uno. Un campo vacío o en `null` es un error, no se ignora.
- La API no toma en cuenta los campos que no conoce o que esa ruta no acepta.
- Si hay un error, no se guarda ninguno de los cambios.
- [Nada se borra](../modelo-de-datos.md#nada-se-borra): se desactiva con `is_active` en `false` y se reactiva con `true`.
- Corregir el nombre de un producto, unidad o sección cambia cómo se ve también en los registros anteriores. Sirve para errores de escritura; para algo distinto se crea uno nuevo.

## Listas

Todos los filtros son opcionales y se combinan. Uno vacío es igual a no mandarlo.

| Filtro                          | Dónde     | Qué hace                                                                                               |
| ------------------------------- | --------- | ------------------------------------------------------------------------------------------------------ |
| `is_active`, `page`, `per_page` | Las tres  | Lo mismo que en [Cuentas](cuentas.md#filtros), con los mismos valores y [mensajes](cuentas.md#errores) |
| `q`                             | Productos | Busca en el nombre, con las mismas reglas y el mismo mensaje que en [Cuentas](cuentas.md#filtros)      |
| `school_year`                   | Secciones | Solo las de ese curso lectivo; si no es un año de cuatro cifras, 422 con «Escriba un año, como 2026.»  |

**Orden:**

- Unidades y productos: por nombre y luego por `id`.
- Secciones: por curso lectivo, del más nuevo al más viejo, y dentro del año:
  1. Las que empiezan con un número, por ese número y luego por el que sigue al guion. Se ordenan como números: 10-2 va antes que 10-10. Si después del guion no hay un número, van primero: 7-A y 7-B, antes que 7-1.
  2. Las demás, como «Taller», por nombre.

## Unidades

| Campo             | Tipo         | Qué dice                                                          |
| ----------------- | ------------ | ----------------------------------------------------------------- |
| `id`              | Número       | Id de la unidad                                                   |
| `name`            | Texto        | Nombre                                                            |
| `symbol`          | Texto        | Abreviatura que acompaña a la cantidad                            |
| `allows_decimals` | Sí o no      | Si la cantidad puede llevar decimales                             |
| `is_active`       | Sí o no      | Si se puede elegir                                                |
| `product_count`   | Número       | Productos que la tienen como unidad habitual, activos e inactivos |
| `created_at`      | Fecha y hora | Cuándo se creó                                                    |

```json
{
  "data": {
    "id": 1,
    "name": "Kilogramo",
    "symbol": "kg",
    "allows_decimals": true,
    "is_active": true,
    "product_count": 2,
    "created_at": "2027-01-11T15:00:00Z"
  }
}
```

### Datos de una unidad

Al crear son obligatorios `name`, `symbol` y `allows_decimals`. Los tres se pueden editar.

| Campo             | Caso                    | Mensaje                                                 |
| ----------------- | ----------------------- | ------------------------------------------------------- |
| `name`            | Falta o está vacío      | «Escriba el nombre.»                                    |
| `name`            | Pasa de 50 caracteres   | «El nombre es muy largo. Use hasta 50 caracteres.»      |
| `name`            | Ya lo usa otra unidad   | «Ya hay una unidad con ese nombre.»                     |
| `symbol`          | Falta o está vacío      | «Escriba la abreviatura.»                               |
| `symbol`          | Pasa de 10 caracteres   | «La abreviatura es muy larga. Use hasta 10 caracteres.» |
| `symbol`          | Ya la usa otra unidad   | «Ya hay una unidad con esa abreviatura.»                |
| `allows_decimals` | No es `true` ni `false` | «Indique si la unidad acepta decimales.»                |
| `is_active`       | No es `true` ni `false` | «Indique si la unidad está activa.»                     |

Respuesta 422, a un `POST /api/units` con un nombre repetido y sin abreviatura:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Revise los campos marcados.",
    "fields": {
      "name": "Ya hay una unidad con ese nombre.",
      "symbol": "Escriba la abreviatura."
    }
  }
}
```

### Desactivar una unidad en uso

Si algún producto activo la usa, la unidad no se puede desactivar: ese producto se seguiría registrando con una unidad que ya no se puede elegir. Los productos inactivos no lo impiden, aunque cuenten en `product_count`. Responde 409 con `unit_in_use`:

```json
{
  "error": {
    "code": "unit_in_use",
    "message": "Hay productos activos que usan esta unidad. Cámbieles la unidad o desactívelos antes de desactivarla."
  }
}
```

La regla también vale con cambios simultáneos: si alguien desactiva una unidad mientras otra persona crea, reactiva o cambia un producto para usarla, uno de los dos pedidos se rechaza. Nunca queda un producto activo con una unidad inactiva.

### Quitar los decimales a una unidad en uso

Pasar `allows_decimals` de `true` a `false` no se puede si hay al menos una producción con decimales en esa unidad, por la regla del [modelo de datos](../modelo-de-datos.md#una-unidad-con-decimales-en-uso-los-conserva). Una cantidad como `"12.00"` no lo impide. Responde 409 con `unit_has_decimals`:

```json
{
  "error": {
    "code": "unit_has_decimals",
    "message": "Hay producciones con decimales en esta unidad. Para usar solo enteros, cree otra unidad."
  }
}
```

También vale con cambios simultáneos: si alguien quita los decimales mientras otra persona registra una cantidad que los lleva, uno de los dos pedidos se rechaza.

Si un pedido incumple esta regla y la de [desactivar](#desactivar-una-unidad-en-uso), responde `unit_in_use`.

## Productos

| Campo              | Tipo         | Qué dice                                               |
| ------------------ | ------------ | ------------------------------------------------------ |
| `id`               | Número       | Id del producto                                        |
| `name`             | Texto        | Nombre                                                 |
| `default_unit_id`  | Número       | Id de su unidad habitual                               |
| `unit`             | Objeto       | Esa unidad, para que el formulario no haga otro pedido |
| `is_active`        | Sí o no      | Si se puede elegir en un registro nuevo                |
| `production_count` | Número       | Producciones que lo usan; 0 si no hay ninguna          |
| `created_at`       | Fecha y hora | Cuándo se creó                                         |

```json
{
  "data": {
    "id": 5,
    "name": "Producto de ejemplo",
    "default_unit_id": 1,
    "unit": {
      "id": 1,
      "name": "Kilogramo",
      "symbol": "kg",
      "allows_decimals": true
    },
    "is_active": true,
    "production_count": 3,
    "created_at": "2027-01-11T15:00:00Z"
  }
}
```

### Datos de un producto

Al crear son obligatorios `name` y `default_unit_id`. Los dos se pueden editar.

| Campo             | Caso                                | Mensaje                                             |
| ----------------- | ----------------------------------- | --------------------------------------------------- |
| `name`            | Falta o está vacío                  | «Escriba el nombre.»                                |
| `name`            | Pasa de 150 caracteres              | «El nombre es muy largo. Use hasta 150 caracteres.» |
| `name`            | Ya lo usa otro producto             | «Ya hay un producto con ese nombre.»                |
| `default_unit_id` | Falta o está vacío                  | «Elija una unidad.»                                 |
| `default_unit_id` | La unidad no existe o está inactiva | «Elija una unidad activa.»                          |
| `is_active`       | No es `true` ni `false`             | «Indique si el producto está activo.»               |

«Elija una unidad activa.» solo sale al crear o al cambiar a otra unidad. Al editar, mandar la misma que el producto ya tenía no cuenta como un cambio y no se rechaza, aunque esté inactiva. Si con ella se reactiva el producto, responde el [409 `unit_inactive`](#reactivar-un-producto-con-la-unidad-inactiva).

Cambiar la unidad de un producto no cambia los registros anteriores, porque [la unidad se copia al registrar](../modelo-de-datos.md#la-unidad-se-copia-al-registrar).

### Reactivar un producto con la unidad inactiva

No se puede, salvo que el mismo pedido le ponga una unidad activa en `default_unit_id`. Responde 409 con `unit_inactive`:

```json
{
  "error": {
    "code": "unit_inactive",
    "message": "La unidad de este producto está inactiva. Actívela o elija otra antes de activar el producto."
  }
}
```

## Secciones

| Campo              | Tipo         | Qué dice                                      |
| ------------------ | ------------ | --------------------------------------------- |
| `id`               | Número       | Id de la sección                              |
| `name`             | Texto        | Nombre, como 10-3 o 7-A                       |
| `school_year`      | Número       | Curso lectivo                                 |
| `is_active`        | Sí o no      | Si se puede elegir en un registro nuevo       |
| `production_count` | Número       | Producciones que la usan; 0 si no hay ninguna |
| `created_at`       | Fecha y hora | Cuándo se creó                                |

```json
{
  "data": {
    "id": 3,
    "name": "10-3",
    "school_year": 2027,
    "is_active": true,
    "production_count": 3,
    "created_at": "2027-01-11T15:00:00Z"
  }
}
```

### Datos de una sección

Al crear son obligatorios `name` y `school_year`.

- `name` es texto libre, de 1 a 20 caracteres, porque el colegio cambia la forma de nombrar las secciones: sirven 10-3, 7-A, «9 A» o «Taller». Varios espacios seguidos quedan en uno, y los caracteres se cuentan después.
- 10-3 y 10-03 son dos nombres distintos: la API no los toma como la misma sección. En cambio, 7-a y 7-A sí se repiten, por las [reglas comunes](#reglas-comunes).
- `school_year` es un número entero, desde 2026 hasta el año siguiente al actual en hora de Costa Rica.
- `name` y `school_year` son únicos juntos: la 10-3 puede existir una vez en cada curso lectivo.

| Campo         | Caso                                   | Mensaje                                                   |
| ------------- | -------------------------------------- | --------------------------------------------------------- |
| `name`        | Falta, está vacío o no es texto        | «Escriba la sección.»                                     |
| `name`        | Pasa de 20 caracteres                  | «La sección es muy larga. Use hasta 20 caracteres.»       |
| `name`        | Ya existe en ese curso lectivo         | «Ya existe esa sección en ese curso lectivo.»             |
| `school_year` | Falta o está vacío                     | «Escriba el curso lectivo.»                               |
| `school_year` | No es un entero o está fuera del rango | «Use un año desde 2026 hasta el año siguiente al actual.» |
| `is_active`   | No es `true` ni `false`                | «Indique si la sección está activa.»                      |

[`school_year` no se puede editar](../modelo-de-datos.md#el-curso-lectivo-de-una-sección-no-cambia), porque movería de año los registros de esa sección. Si se creó con el año equivocado, se desactiva y se crea otra. `PATCH` trata `school_year` como cualquier campo que no acepta: no lo toma en cuenta, y si es el único responde 400.

## Errores

Los generales están en las [convenciones](convenciones.md#error), y los de sesión, contraseña temporal y token CSRF, en [Sesión](sesion.md#orden-de-las-revisiones). En este módulo:

| HTTP | `code`              | Cuándo                                                                                                      |
| ---- | ------------------- | ----------------------------------------------------------------------------------------------------------- |
| 400  | `bad_request`       | El cuerpo no es un objeto JSON en `application/json`, o un `PATCH` no trae ningún campo que esa ruta acepte |
| 403  | `forbidden`         | Un `POST` o `PATCH` de alguien que no es Admin                                                              |
| 404  | `not_found`         | No hay un elemento con ese id, o no es un número                                                            |
| 409  | `unit_in_use`       | Se desactiva una [unidad en uso](#desactivar-una-unidad-en-uso)                                             |
| 409  | `unit_has_decimals` | Se quitan los decimales a una [unidad que ya los usa](#quitar-los-decimales-a-una-unidad-en-uso)            |
| 409  | `unit_inactive`     | Se reactiva un producto con la [unidad inactiva](#reactivar-un-producto-con-la-unidad-inactiva)             |
| 422  | `validation_failed` | Un campo o un filtro no cumple las reglas, o el valor se repite                                             |

Se revisan en este orden: sesión y permisos, 404, 400 o 422, y 409.
