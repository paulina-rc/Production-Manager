# Sesión

Este documento describe las rutas para iniciar sesión, saber quién la tiene abierta, cerrarla y cambiar la contraseña propia.

La forma de los pedidos, las respuestas y los errores está en las [convenciones de la API](convenciones.md). Aquí solo va lo propio de este módulo.

## Rutas

| Método | Ruta                    | Qué hace                    | Quién puede usarla  | Token CSRF |
| ------ | ----------------------- | --------------------------- | ------------------- | ---------- |
| `POST` | `/api/session`          | Inicia sesión               | Cualquiera          | No         |
| `GET`  | `/api/session`          | Devuelve el usuario actual  | Todo rol con sesión | No         |
| `POST` | `/api/session/logout`   | Cierra la sesión            | Todo rol con sesión | Sí         |
| `POST` | `/api/session/password` | Cambia la contraseña propia | Todo rol con sesión | Sí         |

Las cuatro se pueden usar aunque la persona tenga pendiente cambiar su [contraseña temporal](#contraseña-temporal).

## Reglas de la sesión

### Cookie

La sesión viaja en una cookie que el navegador envía solo. Las páginas no la leen ni la guardan.

| Propiedad      | Para qué sirve                                                  |
| -------------- | --------------------------------------------------------------- |
| `HttpOnly`     | El JavaScript de las páginas no puede leerla                    |
| `SameSite=Lax` | El navegador no la envía en los `POST` que vienen de otro sitio |
| `Secure`       | Solo viaja por HTTPS; es obligatoria en producción              |

- **`Secure` según la configuración.** Solo se apaga en desarrollo local, donde no hay HTTPS, y hay que hacerlo de forma expresa en la configuración de la API. Si no se indica nada, va encendida.
- **Id nuevo al ingresar.** El id de la sesión se regenera al iniciar sesión y el anterior deja de servir. Así nadie puede usar un id que conocía desde antes.
- **Vencimiento por inactividad.** La sesión vence a los 30 minutos sin pedidos, contados desde el último. Cada pedido con sesión válida reinicia la cuenta. El plazo sale de la configuración de la API y lo controla el servidor, no la cookie.

### Revisión en cada pedido

La API lee la cuenta de la base en cada pedido. Responde 401 `unauthenticated` si:

- no hay sesión o venció por inactividad;
- la cuenta está inactiva;
- `session_version` ya no coincide con la que tenía esta sesión, porque después de abrirla la contraseña se cambió desde otra, un administrador generó una temporal o desactivó la cuenta (aunque ya esté activa de nuevo), o se recuperó el acceso con `create-admin.php --recover`.

### Token CSRF

El token demuestra que el pedido sale de las páginas del sistema y no de otro sitio.

- Va en el encabezado `X-CSRF-Token`.
- Se recibe en `csrf_token`, en la respuesta de iniciar sesión, de `GET /api/session` y de cambiar la contraseña.
- Cambia cada vez que se inicia sesión y al cambiar la contraseña. El anterior deja de servir.
- Todo `POST` y `PATCH` con sesión lo exige, en todos los módulos.
- Iniciar sesión está exento, porque todavía no hay token. En su lugar, la API solo acepta sus datos [como `application/json`](#tipo-de-contenido).

Si falta o no coincide, la API responde 403 con `csrf_invalid` y no cambia nada:

```json
{
  "error": {
    "code": "csrf_invalid",
    "message": "No se pudo verificar el pedido. Recargue la página e intente de nuevo."
  }
}
```

Al recargar, la página pide `GET /api/session` y recibe el token vigente.

### Límite de intentos

Hay dos límites. Los dos cuentan solo los ingresos fallidos de los últimos 15 minutos:

| Se cuenta por               | Fallos permitidos | Qué frena                                  |
| --------------------------- | ----------------- | ------------------------------------------ |
| La pareja de correo e IP    | 5                 | Probar muchas contraseñas en una cuenta    |
| La IP sola, con todo correo | 30                | Probar pocas contraseñas en muchas cuentas |

Al llegar a cualquiera de los dos, el siguiente intento se rechaza con 429 `too_many_requests`, aunque la contraseña sea correcta.

- Los dos usan la tabla [`login_attempts`](../modelo-de-datos.md#login_attempts). Cada fallo es una sola fila y cuenta para ambos, exista o no una cuenta con ese correo.
- El correo se compara y se guarda sin espacios alrededor, en minúsculas y cortado a 150 caracteres.
- Cuentan los que responden `invalid_credentials`. Un 400, un 422 o un 429 no suma.
- El encabezado `Retry-After` dice cuántos segundos faltan para poder intentar de nuevo. Si se alcanzaron los dos límites, lleva la espera más larga.
- Un ingreso correcto no borra los fallos anteriores: dejan de contar a los 15 minutos y se borran después de 24 horas.
- Con muchos intentos simultáneos el límite es aproximado: varios pueden revisarse antes de que se guarde el primer fallo.
- Los máximos y los 15 minutos salen de la configuración de la API. La ventana puede ser de 1440 minutos como máximo, porque los fallos se borran a las 24 horas.

### Contraseña temporal

Quien olvida su contraseña recibe una temporal de un administrador ([decisión 0004](../decisiones/0004-contrasena-temporal.md)). Vence en 72 horas, en la fecha que guarda `temporary_password_expires_at`.

**Si está vigente,** la persona inicia sesión y recibe `must_change_password` en `true`. Hasta que la cambie, solo puede usar:

- `GET /api/session`
- `POST /api/session/logout`
- `POST /api/session/password`

Cualquier otra ruta con sesión, de cualquier módulo, responde 403 con `password_change_required`:

```json
{
  "error": {
    "code": "password_change_required",
    "message": "Debe cambiar su contraseña temporal para continuar."
  }
}
```

**Si ya venció,** no sirve para ingresar ni para cambiarla por otra, y hay que pedir una nueva a un administrador. La API responde 401 con `temporary_password_expired`:

```json
{
  "error": {
    "code": "temporary_password_expired",
    "message": "Su contraseña temporal venció. Pida una nueva a un administrador."
  }
}
```

- Vence en el instante exacto de `temporary_password_expires_at`: ingresar en ese instante o después responde 401 `temporary_password_expired`.
- Al iniciar sesión, este error solo aparece si la cuenta está activa y la contraseña temporal es la correcta. En otro caso la respuesta es `invalid_credentials`, así que no revela nada a quien no la conoce.
- Si vence con la sesión abierta y sin haberla cambiado, el siguiente pedido recibe este error y la sesión se cierra.

### Orden de las revisiones

En un pedido con sesión, la API revisa en este orden y responde con la primera falla:

1. Sesión y cuenta: 401.
2. Token CSRF, en `POST` y `PATCH`: 403 `csrf_invalid`.
3. Cambio de contraseña pendiente: 403 `password_change_required`.
4. Permiso del rol: 403 `forbidden`.
5. Datos del pedido: 422.

## Códigos propios

| HTTP | `code`                       | Cuándo se usa                                                    |
| ---- | ---------------------------- | ---------------------------------------------------------------- |
| 401  | `invalid_credentials`        | El correo o la contraseña no sirven para ingresar                |
| 401  | `temporary_password_expired` | La contraseña temporal es correcta, pero ya venció               |
| 403  | `csrf_invalid`               | El token CSRF falta o no coincide                                |
| 403  | `password_change_required`   | Falta cambiar la contraseña temporal y la ruta no está permitida |

Los errores de cada ruta que aparecen abajo se suman a los generales de las [convenciones](convenciones.md#error): 400, 405 y 500.

## `POST /api/session`

Inicia sesión.

**Quién puede usarla:** cualquiera, sin sesión y sin token CSRF. Si ya había una sesión en ese navegador, la nueva la reemplaza.

### Cuerpo

| Campo      | Tipo  | Obligatorio | Reglas                 |
| ---------- | ----- | ----------- | ---------------------- |
| `email`    | Texto | Sí          | Hasta 150 caracteres   |
| `password` | Texto | Sí          | Solo que no esté vacía |

Al ingresar no se revisan las reglas de contraseña: solo si es la correcta.

### Tipo de contenido

El cuerpo debe llegar con `Content-Type: application/json`. Con otro tipo, o sin ninguno, la API responde 400 `bad_request` y no revisa las credenciales. Es la misma regla de todo pedido con cuerpo, pero aquí además protege: un formulario de otro sitio no puede enviar ese tipo, así que no puede iniciar una sesión en el navegador de la persona.

Un pedido sin cuerpo responde 422, porque faltan los dos campos.

### Respuesta

200, con la cookie de sesión y estos datos:

| Campo                       | Qué dice                                            |
| --------------------------- | --------------------------------------------------- |
| `user.id`                   | Id de la cuenta                                     |
| `user.full_name`            | Nombre de la persona                                |
| `user.email`                | Correo con que ingresa                              |
| `user.role`                 | `admin`, `professor` o `administration`             |
| `user.must_change_password` | `true` si debe cambiar la contraseña para continuar |
| `csrf_token`                | Token para los `POST` y `PATCH` de esta sesión      |

También actualiza `last_login_at`.

### Errores

| HTTP | `code`                       | Cuándo                                                                      |
| ---- | ---------------------------- | --------------------------------------------------------------------------- |
| 400  | `bad_request`                | El cuerpo no llega como `application/json` o no es un objeto JSON           |
| 401  | `invalid_credentials`        | El correo no existe, la contraseña no es correcta o la cuenta está inactiva |
| 401  | `temporary_password_expired` | La contraseña temporal es correcta, pero ya venció                          |
| 422  | `validation_failed`          | Falta el correo o la contraseña, o el correo es muy largo                   |
| 429  | `too_many_requests`          | Se alcanzó uno de los [límites de intentos](#límite-de-intentos)            |

Los tres casos de `invalid_credentials` responden exactamente lo mismo, para no revelar qué correos tienen cuenta. La API también comprueba una contraseña cuando el correo no existe, para que el tiempo de respuesta no lo delate.

### Ejemplo

Pedido:

```http
POST /api/session
Content-Type: application/json

{
  "email": "persona@example.com",
  "password": "ejemplo2026"
}
```

Respuesta 200:

```json
{
  "data": {
    "user": {
      "id": 4,
      "full_name": "Persona de Ejemplo",
      "email": "persona@example.com",
      "role": "professor",
      "must_change_password": false
    },
    "csrf_token": "token-de-ejemplo-1"
  }
}
```

Respuesta 400, si no llega como `application/json`:

```json
{
  "error": {
    "code": "bad_request",
    "message": "El pedido debe enviarse como application/json."
  }
}
```

Respuesta 401:

```json
{
  "error": {
    "code": "invalid_credentials",
    "message": "El correo o la contraseña no son correctos."
  }
}
```

Respuesta 429, con 540 segundos de espera:

```http
HTTP/1.1 429 Too Many Requests
Retry-After: 540
Content-Type: application/json

{
  "error": {
    "code": "too_many_requests",
    "message": "Hubo demasiados intentos. Espere un momento e intente de nuevo."
  }
}
```

## `GET /api/session`

Devuelve el usuario actual y el token CSRF vigente. Las páginas la usan al cargar, para saber quién ingresó y recuperar el token.

**Quién puede usarla:** todo rol con sesión.

### Cuerpo

No lleva.

### Respuesta

200, con los mismos campos que [iniciar sesión](#respuesta). No cambia el token.

### Errores

| HTTP | `code`                       | Cuándo                                              |
| ---- | ---------------------------- | --------------------------------------------------- |
| 401  | `unauthenticated`            | No hay una sesión válida                            |
| 401  | `temporary_password_expired` | La contraseña temporal venció con la sesión abierta |

### Ejemplo

Pedido:

```http
GET /api/session
```

Respuesta 200, de alguien que ingresó con una contraseña temporal:

```json
{
  "data": {
    "user": {
      "id": 4,
      "full_name": "Persona de Ejemplo",
      "email": "persona@example.com",
      "role": "professor",
      "must_change_password": true
    },
    "csrf_token": "token-de-ejemplo-1"
  }
}
```

Respuesta 401:

```json
{
  "error": {
    "code": "unauthenticated",
    "message": "Inicie sesión para continuar."
  }
}
```

## `POST /api/session/logout`

Cierra la sesión de este navegador. Las que la persona tenga abiertas en otros equipos siguen activas.

**Quién puede usarla:** todo rol con sesión.

### Cuerpo

No lleva.

### Respuesta

204, sin cuerpo. La sesión y su token CSRF dejan de servir, y el navegador borra la cookie.

### Errores

| HTTP | `code`                       | Cuándo                                              |
| ---- | ---------------------------- | --------------------------------------------------- |
| 401  | `unauthenticated`            | No hay una sesión válida                            |
| 401  | `temporary_password_expired` | La contraseña temporal venció con la sesión abierta |
| 403  | `csrf_invalid`               | El token CSRF falta o no coincide                   |

En los dos casos de 401 ya no queda una sesión abierta en este navegador.

### Ejemplo

Pedido:

```http
POST /api/session/logout
X-CSRF-Token: token-de-ejemplo-1
```

Respuesta:

```http
HTTP/1.1 204 No Content
```

## `POST /api/session/password`

Cambia la contraseña de quien tiene la sesión. Sirve para el cambio voluntario y para reemplazar una temporal.

**Quién puede usarla:** todo rol con sesión, solo para su propia cuenta.

### Cuerpo

| Campo              | Tipo  | Obligatorio | Reglas                                                                                                     |
| ------------------ | ----- | ----------- | ---------------------------------------------------------------------------------------------------------- |
| `current_password` | Texto | Sí          | Debe ser la contraseña actual; si es temporal, la temporal                                                 |
| `new_password`     | Texto | Sí          | Mínimo 10 caracteres y máximo 72 bytes, con letras y números, sin caracteres nulos y distinta de la actual |

### Reglas de la contraseña nueva

Se revisan en este orden, y `new_password` lleva el mensaje de la primera que no se cumple:

| Regla                 | Mensaje                                                                                   |
| --------------------- | ----------------------------------------------------------------------------------------- |
| Sin caracteres nulos  | «La contraseña contiene caracteres no permitidos.»                                        |
| Mínimo 10 caracteres  | «La contraseña debe tener al menos 10 caracteres.»                                        |
| Máximo 72 bytes       | «La contraseña es muy larga. Use hasta 72 caracteres; las tildes y la ñ cuentan por dos.» |
| Al menos una letra    | «La contraseña debe tener al menos una letra.»                                            |
| Al menos un número    | «La contraseña debe tener al menos un número.»                                            |
| Distinta de la actual | «La contraseña nueva debe ser distinta de la actual.»                                     |

- El máximo se mide en bytes porque bcrypt, el algoritmo del hash, ignora lo que pasa de 72. Una letra con tilde o una ñ ocupa dos.
- bcrypt también corta la contraseña en un carácter nulo; por eso no se acepta.
- Los espacios cuentan y no se recortan, tampoco al inicio ni al final.

### Respuesta

200, con los mismos campos que [iniciar sesión](#respuesta), `must_change_password` en `false` y un `csrf_token` nuevo. La página debe reemplazar el token que tenía.

Al cambiarla:

- se guarda el hash nuevo;
- `must_change_password` queda en `false` y `temporary_password_expires_at`, vacía;
- `session_version` sube, y eso cierra las demás sesiones de la persona;
- la sesión actual sigue abierta, con un id y un token CSRF nuevos.

### Errores

| HTTP | `code`                       | Cuándo                                                                                                                                             |
| ---- | ---------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| 401  | `unauthenticated`            | No hay una sesión válida                                                                                                                           |
| 401  | `temporary_password_expired` | La contraseña temporal venció con la sesión abierta                                                                                                |
| 403  | `csrf_invalid`               | El token CSRF falta o no coincide                                                                                                                  |
| 422  | `validation_failed`          | Falta una de las dos contraseñas, la actual no es correcta, la nueva no cumple las [reglas](#reglas-de-la-contraseña-nueva) o es igual a la actual |

Si falta alguna de las dos contraseñas, o llega vacía, cada campo lleva su mensaje:

| Campo              | Mensaje                         |
| ------------------ | ------------------------------- |
| `current_password` | «Escriba su contraseña actual.» |
| `new_password`     | «Escriba la contraseña nueva.»  |

Una contraseña actual incorrecta es un 422 en el campo `current_password`, no un 401: la sesión sigue siendo válida y la página no debe enviar a la persona al ingreso.

Una contraseña nueva igual a la actual es un 422 en el campo `new_password`, con el mensaje «La contraseña nueva debe ser distinta de la actual.».

### Ejemplo

Pedido:

```http
POST /api/session/password
Content-Type: application/json
X-CSRF-Token: token-de-ejemplo-1

{
  "current_password": "ejemplo2026",
  "new_password": "otroejemplo2027"
}
```

Respuesta 200:

```json
{
  "data": {
    "user": {
      "id": 4,
      "full_name": "Persona de Ejemplo",
      "email": "persona@example.com",
      "role": "professor",
      "must_change_password": false
    },
    "csrf_token": "token-de-ejemplo-2"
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
      "current_password": "La contraseña actual no es correcta."
    }
  }
}
```
