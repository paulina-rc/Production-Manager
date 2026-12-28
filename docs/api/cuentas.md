# Cuentas

Este documento describe las rutas para listar, crear y editar cuentas, y para generar contraseñas temporales.

La forma de los pedidos, las respuestas y los errores está en las [convenciones de la API](convenciones.md). El ingreso y el cambio de la contraseña propia están en [Sesión](sesion.md). Aquí solo va lo propio de este módulo.

## Rutas

| Método  | Ruta                       | Qué hace                             | Token CSRF |
| ------- | -------------------------- | ------------------------------------ | ---------- |
| `GET`   | `/api/users`               | Lista las cuentas                    | No         |
| `POST`  | `/api/users`               | Crea una cuenta                      | Sí         |
| `GET`   | `/api/users/{id}`          | Devuelve una cuenta                  | No         |
| `PATCH` | `/api/users/{id}`          | Edita, activa o desactiva            | Sí         |
| `POST`  | `/api/users/{id}/password` | Genera una contraseña temporal nueva | Sí         |

### Permisos

Todas son solo para Admin, según los [permisos por rol](../permisos.md):

| Ruta                            | Admin                     | Profesor | Administración | Sin sesión |
| ------------------------------- | ------------------------- | -------- | -------------- | ---------- |
| `GET /api/users`                | Sí                        | No       | No             | No         |
| `POST /api/users`               | Sí                        | No       | No             | No         |
| `GET /api/users/{id}`           | Sí                        | No       | No             | No         |
| `PATCH /api/users/{id}`         | Sí                        | No       | No             | No         |
| `POST /api/users/{id}/password` | Sí, menos sobre su cuenta | No       | No             | No         |

A Profesor y Administración la API les responde 403 `forbidden`; sin sesión, 401 `unauthenticated`. Un administrador con la contraseña temporal pendiente tampoco puede usarlas hasta cambiarla.

## Forma de una cuenta

Todas las respuestas que traen una cuenta usan estos campos:

| Campo                           | Tipo         | Qué dice                                                  |
| ------------------------------- | ------------ | --------------------------------------------------------- |
| `id`                            | Número       | Id de la cuenta                                           |
| `full_name`                     | Texto        | Nombre de la persona                                      |
| `email`                         | Texto        | Correo con que ingresa                                    |
| `role`                          | Texto        | `admin`, `professor` o `administration`                   |
| `is_active`                     | Sí o no      | Si la cuenta puede usar el sistema                        |
| `must_change_password`          | Sí o no      | Si debe cambiar la contraseña al entrar                   |
| `temporary_password_expires_at` | Fecha y hora | Cuándo vence la contraseña temporal; `null` si no hay una |
| `last_login_at`                 | Fecha y hora | Último ingreso; `null` si nunca ha entrado                |
| `created_at`                    | Fecha y hora | Cuándo se creó                                            |

Las horas van [en UTC](convenciones.md#fechas-y-horas). `password_hash` y `session_version` nunca salen en una respuesta.

## Reglas de las cuentas

### Datos

| Campo       | Reglas                                                      |
| ----------- | ----------------------------------------------------------- |
| `full_name` | Texto que no esté vacío, hasta 100 caracteres               |
| `email`     | Correo válido, hasta 150 caracteres, que no use otra cuenta |
| `role`      | `admin`, `professor` o `administration`                     |
| `is_active` | `true` o `false`; solo se acepta al editar                  |

- El nombre y el correo se guardan sin espacios alrededor, y el correo, en minúsculas.
- Los correos se comparan sin distinguir mayúsculas ni tildes, porque la columna usa `utf8mb4_unicode_ci`. También cuentan los de cuentas inactivas.
- La API no toma en cuenta los campos que no conoce o que esa ruta no acepta.

Cada campo con error lleva uno de estos mensajes:

| Campo       | Caso                     | Mensaje                                             |
| ----------- | ------------------------ | --------------------------------------------------- |
| `full_name` | Falta o está vacío       | «Escriba el nombre.»                                |
| `full_name` | Pasa de 100 caracteres   | «El nombre es muy largo. Use hasta 100 caracteres.» |
| `email`     | Falta o está vacío       | «Escriba el correo.»                                |
| `email`     | Pasa de 150 caracteres   | «El correo es muy largo. Use hasta 150 caracteres.» |
| `email`     | No tiene forma de correo | «El correo no es válido.»                           |
| `email`     | Ya lo usa otra cuenta    | «Ya hay una cuenta con ese correo.»                 |
| `role`      | Falta o no es un rol     | «Elija un rol válido.»                              |
| `is_active` | No es `true` ni `false`  | «Indique si la cuenta está activa.»                 |

### Siempre queda un administrador activo

Desactivar al último administrador activo, o cambiarle el rol, responde 409 con `last_admin` y no cambia nada:

```json
{
  "error": {
    "code": "last_admin",
    "message": "Debe quedar al menos un administrador activo. Active o nombre a otro antes de hacer este cambio."
  }
}
```

- Cuenta como administrador activo toda cuenta con `role` en `admin` e `is_active` en `true`, aunque tenga pendiente cambiar la contraseña temporal.
- Un administrador puede desactivar su propia cuenta o cambiarse el rol solo si queda otro activo.
- La regla también vale con cambios simultáneos: si dos administradores se desactivan entre sí a la vez, solo se guarda uno de los cambios.

### Contraseña temporal

La genera el sistema al crear una cuenta o cuando un administrador pide otra ([decisión 0004](../decisiones/0004-contrasena-temporal.md)).

- Tiene 16 caracteres, con letras y números, sin los que se confunden al copiarla: `0`, `O`, `1`, `l` e `I`.
- Vence en 72 horas y obliga a cambiarla al entrar.
- **Se muestra una sola vez.** Viaja en `temporary_password`, solo en la respuesta que la genera. La base guarda el hash, así que no se puede consultar después: si se pierde, hay que generar otra.
- El administrador la entrega por un medio seguro, fuera del sistema.

Lo que pasa al ingresar con ella está en [Sesión](sesion.md#contraseña-temporal).

### Cuentas desactivadas

Las cuentas no se borran: se desactivan con `is_active` en `false`. La persona pierde el acceso en su siguiente pedido, que responde 401 `unauthenticated`, y su nombre sigue en los registros que hizo. Se reactiva con `is_active` en `true`.

## Código propio

| HTTP | `code`       | Cuándo se usa                                            |
| ---- | ------------ | -------------------------------------------------------- |
| 409  | `last_admin` | El cambio dejaría el sistema sin un administrador activo |

## Errores comunes a todas las rutas

Las tablas de cada ruta solo dicen los errores propios. A esos se suman estos:

| HTTP | `code`                       | Cuándo                                                         |
| ---- | ---------------------------- | -------------------------------------------------------------- |
| 401  | `unauthenticated`            | No hay una sesión válida                                       |
| 401  | `temporary_password_expired` | La contraseña temporal de quien hace el pedido venció          |
| 403  | `csrf_invalid`               | En `POST` y `PATCH`, el token CSRF falta o no coincide         |
| 403  | `password_change_required`   | Quien hace el pedido debe cambiar antes su contraseña temporal |
| 403  | `forbidden`                  | Quien hace el pedido no es Admin                               |
| 405  | `method_not_allowed`         | La ruta no acepta ese método, por ejemplo, `DELETE`            |
| 500  | `internal_error`             | Falló algo en el servidor                                      |

La sesión y los permisos se revisan primero, en el [orden de siempre](sesion.md#orden-de-las-revisiones). Después, en las rutas con `{id}`, se revisa que la cuenta exista (404), luego los datos (400 o 422) y al final el estado (409).

### Ejemplos

Respuesta 401, sin sesión:

```json
{
  "error": {
    "code": "unauthenticated",
    "message": "Inicie sesión para continuar."
  }
}
```

Respuesta 401, con la contraseña temporal vencida:

```json
{
  "error": {
    "code": "temporary_password_expired",
    "message": "Su contraseña temporal venció. Pida una nueva a un administrador."
  }
}
```

Respuesta 403, sin un token CSRF válido:

```json
{
  "error": {
    "code": "csrf_invalid",
    "message": "No se pudo verificar el pedido. Recargue la página e intente de nuevo."
  }
}
```

Respuesta 403, con el cambio de contraseña pendiente:

```json
{
  "error": {
    "code": "password_change_required",
    "message": "Debe cambiar su contraseña temporal para continuar."
  }
}
```

Respuesta 403, con otro rol:

```json
{
  "error": {
    "code": "forbidden",
    "message": "No tiene permiso para hacer esta acción."
  }
}
```

Respuesta 405, a un `DELETE /api/users/7`:

```http
HTTP/1.1 405 Method Not Allowed
Allow: GET, PATCH
Content-Type: application/json

{
  "error": {
    "code": "method_not_allowed",
    "message": "Esta acción no está disponible."
  }
}
```

Respuesta 500:

```json
{
  "error": {
    "code": "internal_error",
    "message": "Ocurrió un error en el servidor. Intente de nuevo."
  }
}
```

## `GET /api/users`

Lista las cuentas, activas e inactivas, ordenadas por nombre. Si dos nombres son iguales, va primero la de menor `id`.

**Quién puede usarla:** solo Admin.

### Filtros

Van en la dirección y todos son opcionales. Si se mandan varios, la cuenta debe cumplirlos todos.

| Filtro      | Qué hace                                             | Valores                                 |
| ----------- | ---------------------------------------------------- | --------------------------------------- |
| `role`      | Solo las cuentas con ese rol                         | `admin`, `professor` o `administration` |
| `is_active` | Solo las activas o solo las inactivas                | `true` o `false`                        |
| `q`         | Las que tienen ese texto en el nombre o en el correo | Hasta 150 caracteres                    |
| `page`      | Página que se pide                                   | Desde 1; 1 si no se indica              |
| `per_page`  | Máximo de cuentas por página                         | De 1 a 100; 50 si no se indica          |

- `q` no distingue mayúsculas ni tildes, y se usa sin espacios alrededor. `%` y `_` se buscan como texto, no como comodines.
- Un filtro vacío, como `role=`, es igual a no mandarlo.

### Respuesta

200, con una lista de [cuentas](#forma-de-una-cuenta) en `data` y la [paginación](convenciones.md#respuesta-con-éxito) en `meta`. Si ninguna cumple los filtros, o la página pasa de la última, `data` va vacío.

### Errores

| HTTP | `code`              | Cuándo                             |
| ---- | ------------------- | ---------------------------------- |
| 422  | `validation_failed` | Un filtro tiene un valor no válido |

| Campo       | Mensaje                                               |
| ----------- | ----------------------------------------------------- |
| `role`      | «Elija un rol válido.»                                |
| `is_active` | «Use true o false.»                                   |
| `q`         | «La búsqueda es muy larga. Use hasta 150 caracteres.» |
| `page`      | «La página debe ser un número desde 1.»               |
| `per_page`  | «Use un número de 1 a 100.»                           |

### Ejemplo

Pedido:

```http
GET /api/users?role=professor&is_active=true&q=ejemplo
```

Respuesta 200:

```json
{
  "data": [
    {
      "id": 4,
      "full_name": "Persona de Ejemplo",
      "email": "persona@example.com",
      "role": "professor",
      "is_active": true,
      "must_change_password": false,
      "temporary_password_expires_at": null,
      "last_login_at": "2027-01-14T14:20:00Z",
      "created_at": "2027-01-11T15:00:00Z"
    }
  ],
  "meta": { "page": 1, "per_page": 50, "total": 1 }
}
```

Respuesta 422, a `GET /api/users?role=otro&per_page=500`:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Revise los campos marcados.",
    "fields": {
      "role": "Elija un rol válido.",
      "per_page": "Use un número de 1 a 100."
    }
  }
}
```

## `POST /api/users`

Crea una cuenta activa y le genera una [contraseña temporal](#contraseña-temporal).

**Quién puede usarla:** solo Admin.

### Cuerpo

| Campo       | Tipo  | Obligatorio | Reglas                                  |
| ----------- | ----- | ----------- | --------------------------------------- |
| `full_name` | Texto | Sí          | Hasta 100 caracteres                    |
| `email`     | Texto | Sí          | Correo válido, hasta 150; no se repite  |
| `role`      | Texto | Sí          | `admin`, `professor` o `administration` |

El detalle y los mensajes están en [Datos](#datos). La contraseña no se manda: la genera el sistema.

### Respuesta

201, con la [cuenta](#forma-de-una-cuenta) y un campo más, solo en esta respuesta:

| Campo                | Qué dice                                       |
| -------------------- | ---------------------------------------------- |
| `temporary_password` | La contraseña temporal; no se vuelve a mostrar |

La cuenta nueva lleva `is_active` y `must_change_password` en `true`, y `temporary_password_expires_at` 72 horas después de crearla.

### Errores

| HTTP | `code`              | Cuándo                                                            |
| ---- | ------------------- | ----------------------------------------------------------------- |
| 400  | `bad_request`       | El cuerpo no llega como `application/json` o no es un objeto JSON |
| 422  | `validation_failed` | Falta un campo, no cumple las reglas o el correo ya se usa        |

Un correo repetido es un 422 en `email`, no un 409, también si dos pedidos con el mismo correo llegan a la vez.

### Ejemplo

Pedido:

```http
POST /api/users
Content-Type: application/json
X-CSRF-Token: token-de-ejemplo-1

{
  "full_name": "Otra Persona de Ejemplo",
  "email": "otra@example.com",
  "role": "administration"
}
```

Respuesta 201:

```json
{
  "data": {
    "id": 7,
    "full_name": "Otra Persona de Ejemplo",
    "email": "otra@example.com",
    "role": "administration",
    "is_active": true,
    "must_change_password": true,
    "temporary_password_expires_at": "2027-01-18T15:00:00Z",
    "last_login_at": null,
    "created_at": "2027-01-15T15:00:00Z",
    "temporary_password": "EjempLoTempora27"
  }
}
```

Respuesta 400:

```json
{
  "error": {
    "code": "bad_request",
    "message": "El JSON del pedido está mal formado."
  }
}
```

Respuesta 422, con un correo repetido:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Revise los campos marcados.",
    "fields": {
      "email": "Ya hay una cuenta con ese correo."
    }
  }
}
```

Respuesta 422, sin nombre y con un rol que no existe:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Revise los campos marcados.",
    "fields": {
      "full_name": "Escriba el nombre.",
      "role": "Elija un rol válido."
    }
  }
}
```

## `GET /api/users/{id}`

Devuelve una cuenta, activa o inactiva.

**Quién puede usarla:** solo Admin.

### Cuerpo

No lleva.

### Respuesta

200, con la [cuenta](#forma-de-una-cuenta).

### Errores

| HTTP | `code`      | Cuándo                                          |
| ---- | ----------- | ----------------------------------------------- |
| 404  | `not_found` | No hay una cuenta con ese id, o no es un número |

### Ejemplo

Pedido:

```http
GET /api/users/4
```

Respuesta 200:

```json
{
  "data": {
    "id": 4,
    "full_name": "Persona de Ejemplo",
    "email": "persona@example.com",
    "role": "professor",
    "is_active": true,
    "must_change_password": false,
    "temporary_password_expires_at": null,
    "last_login_at": "2027-01-14T14:20:00Z",
    "created_at": "2027-01-11T15:00:00Z"
  }
}
```

Respuesta 404:

```json
{
  "error": {
    "code": "not_found",
    "message": "No se encontró lo que busca."
  }
}
```

## `PATCH /api/users/{id}`

Cambia los datos de una cuenta, la activa o la desactiva.

**Quién puede usarla:** solo Admin, también sobre su propia cuenta.

### Cuerpo

Se mandan solo los campos que cambian, al menos uno:

| Campo       | Tipo    | Obligatorio | Reglas                                                |
| ----------- | ------- | ----------- | ----------------------------------------------------- |
| `full_name` | Texto   | No          | Hasta 100 caracteres                                  |
| `email`     | Texto   | No          | Correo válido, hasta 150; no puede ser de otra cuenta |
| `role`      | Texto   | No          | `admin`, `professor` o `administration`               |
| `is_active` | Sí o no | No          | `false` desactiva la cuenta y `true` la reactiva      |

El detalle y los mensajes están en [Datos](#datos). Un campo que se manda vacío o en `null` es un error, no se ignora.

### Respuesta

200, con la [cuenta](#forma-de-una-cuenta) ya cambiada.

- El rol nuevo y la desactivación valen desde el siguiente pedido de esa persona.
- Al desactivar una cuenta se cierran sus sesiones abiertas, aunque después se reactive; cambiar el nombre, el correo o el rol no las cierra.
- Si cambia el correo, la persona ingresa con el nuevo. La contraseña sigue igual.
- Reactivar una cuenta no genera una contraseña: sirve la que tenía, salvo que fuera temporal y ya venciera.
- Mandar los mismos valores que ya tiene responde 200.

### Errores

| HTTP | `code`              | Cuándo                                                                                                      |
| ---- | ------------------- | ----------------------------------------------------------------------------------------------------------- |
| 400  | `bad_request`       | El cuerpo no es un objeto JSON en `application/json`, o no trae ningún campo de la tabla                    |
| 404  | `not_found`         | No hay una cuenta con ese id, o no es un número                                                             |
| 409  | `last_admin`        | Se desactiva o se le cambia el rol al [último administrador activo](#siempre-queda-un-administrador-activo) |
| 422  | `validation_failed` | Un campo no cumple las reglas o el correo es de otra cuenta                                                 |

Un cuerpo sin campos es un 400 y no un 422, porque no hay ningún campo que marcar en `fields`.

Si hay un error, no se guarda ninguno de los cambios.

### Ejemplo

Pedido, para desactivar una cuenta:

```http
PATCH /api/users/4
Content-Type: application/json
X-CSRF-Token: token-de-ejemplo-1

{
  "is_active": false
}
```

Respuesta 200:

```json
{
  "data": {
    "id": 4,
    "full_name": "Persona de Ejemplo",
    "email": "persona@example.com",
    "role": "professor",
    "is_active": false,
    "must_change_password": false,
    "temporary_password_expires_at": null,
    "last_login_at": "2027-01-14T14:20:00Z",
    "created_at": "2027-01-11T15:00:00Z"
  }
}
```

Respuesta 400, sin ningún campo para cambiar:

```json
{
  "error": {
    "code": "bad_request",
    "message": "Indique al menos un dato para cambiar."
  }
}
```

Respuesta 404:

```json
{
  "error": {
    "code": "not_found",
    "message": "No se encontró lo que busca."
  }
}
```

Respuesta 409, con el último administrador activo:

```json
{
  "error": {
    "code": "last_admin",
    "message": "Debe quedar al menos un administrador activo. Active o nombre a otro antes de hacer este cambio."
  }
}
```

Respuesta 422:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Revise los campos marcados.",
    "fields": {
      "email": "El correo no es válido."
    }
  }
}
```

## `POST /api/users/{id}/password`

Genera una [contraseña temporal](#contraseña-temporal) nueva para otra persona, por ejemplo, porque olvidó la suya o se le venció la anterior.

**Quién puede usarla:** solo Admin, y no sobre su propia cuenta. Para la propia existe [`POST /api/session/password`](sesion.md#post-apisessionpassword), que pide la contraseña actual.

### Cuerpo

No lleva.

### Respuesta

200, con estos datos, una sola vez:

| Campo                           | Qué dice                                       |
| ------------------------------- | ---------------------------------------------- |
| `temporary_password`            | La contraseña temporal; no se vuelve a mostrar |
| `temporary_password_expires_at` | Cuándo vence: 72 horas después de generarla    |

Al generarla:

- la contraseña anterior deja de servir, sea temporal o no;
- `must_change_password` queda en `true`;
- `session_version` sube, y eso cierra las sesiones abiertas de esa cuenta;
- `is_active` no cambia: en una cuenta inactiva también se puede generar, pero no sirve para ingresar hasta reactivarla.

### Errores

| HTTP | `code`      | Cuándo                                          |
| ---- | ----------- | ----------------------------------------------- |
| 403  | `forbidden` | La cuenta es la de quien hace el pedido         |
| 404  | `not_found` | No hay una cuenta con ese id, o no es un número |

### Ejemplo

Pedido:

```http
POST /api/users/4/password
X-CSRF-Token: token-de-ejemplo-1
```

Respuesta 200:

```json
{
  "data": {
    "temporary_password": "EjempLoTempora27",
    "temporary_password_expires_at": "2027-01-18T15:00:00Z"
  }
}
```

Respuesta 403, sobre la cuenta propia:

```json
{
  "error": {
    "code": "forbidden",
    "message": "No puede generar una contraseña temporal para su propia cuenta. Cámbiela desde su perfil."
  }
}
```

Respuesta 404:

```json
{
  "error": {
    "code": "not_found",
    "message": "No se encontró lo que busca."
  }
}
```

## Pendiente

- La lista de cuentas activas para elegir «Procesó» al registrar una producción. Las rutas de este documento no sirven para eso, porque son solo para Admin y todos los roles registran producciones.
