# Convenciones de la API

Este documento dice cómo se comunican las páginas con la API de Control de Producciones. Vale para todas las rutas.

Cada módulo documenta sus rutas en su propio archivo de `docs/api/`, por ejemplo `sesion.md` o `cuentas.md`.

## Pedidos y respuestas

- Todas las rutas empiezan con `/api/`.
- Los cuerpos de pedidos y respuestas son JSON en UTF-8, con `Content-Type: application/json`.
- Los campos se llaman igual que en el [modelo de datos](../modelo-de-datos.md): `production_date`, no `productionDate` ni `fecha`.
- `quantity` se responde siempre como texto con punto decimal (`"12.50"`). Al recibirla, la API acepta texto o número. Es `DECIMAL(10,2)` y el texto conserva el valor exacto, sin redondeos.
- Las columnas de sí o no, como `is_active`, viajan como `true` o `false`. La API traduce el 1 y el 0 de la base.

## Respuesta con éxito

El resultado va siempre en `data`:

```json
{
  "data": { "id": 3, "name": "10-1", "school_year": 2026 }
}
```

Las listas agregan `meta`:

```json
{
  "data": [{ "id": 3, "name": "10-1", "school_year": 2026 }],
  "meta": { "page": 1, "per_page": 50, "total": 1 }
}
```

| Campo      | Qué dice                                                     |
| ---------- | ------------------------------------------------------------ |
| `page`     | Página que se devuelve; la primera es 1                      |
| `per_page` | Máximo de elementos por página; 50 si no se indica           |
| `total`    | Elementos que cumplen los filtros, sumando todas las páginas |

Una lista sin resultados responde 200 con `data` vacío (`[]`), no 404.

`per_page` puede valer hasta 100. Si se pide más, la API responde 422 con el error en el campo `per_page`.

## Respuesta con error

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Revise los campos marcados.",
    "fields": {
      "production_date": "La fecha debe ser de lunes a viernes.",
      "quantity": "Esta unidad no acepta decimales."
    }
  }
}
```

- `code`: clave estable en inglés, en `snake_case`. El código de las páginas decide con ella, nunca con `message`, cuyo texto puede cambiar.
- `message`: texto en español, listo para mostrar en pantalla.
- `fields`: solo aparece en errores de validación (422). Lleva un mensaje por cada campo con error, con el nombre del campo como clave.

## Códigos HTTP

### Éxito

| HTTP | Cuándo se usa                                                 |
| ---- | ------------------------------------------------------------- |
| 200  | Se leyó o se editó algo, o una acción devuelve un resultado   |
| 201  | Se creó un registro; `data` lo trae con su `id`               |
| 204  | La acción se hizo y no hay nada que devolver; no lleva cuerpo |

### Error

| HTTP | `code`               | Cuándo se usa                                                                                                                  |
| ---- | -------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| 400  | `bad_request`        | El pedido no se puede leer, por ejemplo, porque el JSON está mal formado                                                       |
| 401  | `unauthenticated`    | No hay una sesión válida                                                                                                       |
| 403  | `forbidden`          | Hay sesión, pero la persona no tiene [permiso](../permisos.md) para esa acción                                                 |
| 404  | `not_found`          | La ruta o el registro no existe                                                                                                |
| 405  | `method_not_allowed` | La ruta existe, pero no acepta ese método; el encabezado `Allow` dice cuáles acepta                                            |
| 409  | `conflict`           | Los datos son válidos, pero chocan con el estado actual, por ejemplo, si el cambio deja el sistema sin un administrador activo |
| 422  | `validation_failed`  | El JSON se lee bien, pero uno o más campos no cumplen las reglas; lleva `fields`                                               |
| 429  | `too_many_requests`  | Hubo demasiados intentos fallidos de ingreso                                                                                   |
| 500  | `internal_error`     | Falló algo en el servidor                                                                                                      |

Estos nueve códigos base no cambian. Un módulo puede sumar códigos propios con el mismo estado HTTP, como `month_closed` o `csrf_invalid`, los dos con 403, y los documenta en su archivo de `docs/api/`.

### Casos que se prestan a confusión

- **Valor repetido** (correo, producto, unidad o sección): 422 con `validation_failed` y el mensaje en `fields`. El 409 es solo para conflictos de estado.
- **Mes cerrado:** 403 con `month_closed`, porque [solo Admin cambia registros ahí](../permisos.md#qué-cambia-cuando-un-mes-está-cerrado). Si Admin no manda el motivo, 422 con el error en el campo `reason`.

### Errores 500

La respuesta nunca muestra detalles internos: ni el mensaje de la excepción, ni SQL, ni rutas de archivos. El detalle queda en el registro del servidor y el cliente recibe solo un mensaje general:

```json
{
  "error": {
    "code": "internal_error",
    "message": "Ocurrió un error en el servidor. Intente de nuevo."
  }
}
```

## Métodos

| Método  | Para qué se usa                                               |
| ------- | ------------------------------------------------------------- |
| `GET`   | Leer; nunca cambia datos                                      |
| `POST`  | Crear un registro o ejecutar una acción, como anular o cerrar |
| `PATCH` | Editar un registro; se mandan solo los campos que cambian     |

No hay `PUT` ni `DELETE`. [Nada se borra](../modelo-de-datos.md#nada-se-borra): las producciones se anulan con motivo, y los productos, unidades, secciones y cuentas se desactivan. Un método que la ruta no acepta recibe 405 con `Allow`.

## Fechas y horas

| Dato                                      | Formato                | Ejemplo                |
| ----------------------------------------- | ---------------------- | ---------------------- |
| Fecha y hora, como `created_at`           | ISO 8601 en UTC        | `2026-12-22T15:04:05Z` |
| Fecha de producción, en `production_date` | `YYYY-MM-DD`, sin hora | `2026-12-22`           |

- La API envía las horas en UTC y la pantalla las muestra en hora de Costa Rica.
- `production_date` es solo un día y no se convierte de zona horaria.
- «Hoy» se calcula en hora de Costa Rica; la razón está en [Las horas van en UTC](../modelo-de-datos.md#las-horas-van-en-utc).

## Protección CSRF

Todo `POST` y `PATCH` con sesión exige el token CSRF en el encabezado `X-CSRF-Token`. Los `GET` no lo llevan.

- **Cómo se obtiene:** viene en `csrf_token`, en la respuesta de iniciar sesión y en la de `GET /api/session`. Cambia al iniciar sesión y al cambiar la contraseña, que también devuelve el nuevo.
- **Si falta o no coincide:** 403 con `csrf_invalid`, y no se cambia nada.
- **Excepción:** iniciar sesión (`POST /api/session`) no lo exige, porque todavía no hay token. A cambio, su cuerpo solo se acepta con `Content-Type: application/json`; con otro tipo responde 400 `bad_request`.

El detalle está en [Sesión](sesion.md#token-csrf).
