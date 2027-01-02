# Levantar la API en local

Esta guía explica cómo correr la API de Control de Producciones en una computadora de desarrollo después de clonar el repositorio.

Salvo que se diga otra cosa, los comandos se corren desde la raíz del proyecto.

## 1. Requisitos

- **PHP 8.2 o más**, con dos extensiones:
  - `pdo_mysql`, para conectarse con la base;
  - `mbstring`, para contar los caracteres de contraseñas y otros textos en UTF-8, donde una ñ ocupa más de un byte.
- **MySQL o MariaDB.**
- **Composer**, solo para desarrollo: instala las herramientas de pruebas y formato. La API funciona sin él ([decisión 0003](../decisiones/0003-composer-solo-desarrollo.md)).
- **Node.js**, para el frontend con Vite. La versión está en [`.nvmrc`](../../.nvmrc).

## 2. Configuración

1. Copiar `backend/config.example.php` a `backend/config.php`:

   ```bash
   cp backend/config.example.php backend/config.php
   ```

2. Completar en `backend/config.php` los datos de la base: `name`, `user` y `password`. Si la base no usa `127.0.0.1` o el puerto `3306`, cambiar también `host` y `port`.

3. En la sección `session`, poner `cookie_secure` en `false`:

   ```php
   'session' => [
       'cookie_name' => 'pm_session',
       'cookie_secure' => false,
       'idle_minutes' => 30,
   ],
   ```

   En local se usa HTTP, sin HTTPS, y algunos navegadores no guardarían la cookie de la sesión. **En producción siempre va en `true`.**

4. Crear la base con el mismo nombre que se puso en `name`. Por ejemplo, si es `production_manager`:

   ```sql
   CREATE DATABASE production_manager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

   Queda vacía: las tablas las crea el comando del [paso 4](#4-migraciones).

Las claves de `session` son opcionales:

| Clave           | Qué hace                                               | Si falta     |
| --------------- | ------------------------------------------------------ | ------------ |
| `cookie_name`   | Nombre de la cookie de la sesión                       | `pm_session` |
| `cookie_secure` | Con `true`, la cookie solo viaja por HTTPS             | `true`       |
| `idle_minutes`  | Minutos sin pedidos después de los que vence la sesión | `30`         |

`backend/config.php` contiene una contraseña. Git lo ignora y nunca debe subirse.

## 3. Dependencias de desarrollo

Las de PHP:

```bash
cd backend && composer install
```

Las del frontend, desde la raíz:

```bash
npm ci
```

## 4. Migraciones

Las migraciones son archivos SQL numerados que crean o cambian las tablas. Están en `backend/migrations/`.

Con la base creada y `backend/config.php` completo, se aplican con este comando:

```bash
php backend/migrate.php
```

Desde `backend/` también sirve `composer migrate`.

La primera vez muestra los archivos que aplicó, uno por línea. Por ejemplo:

```text
Migraciones aplicadas:
  0001_create_users.sql
  0002_create_login_attempts.sql
  0003_create_units.sql
  0004_create_products.sql
  0005_create_sections.sql
  0006_insert_initial_units.sql
  0007_create_productions.sql
  0008_create_change_log.sql
  0009_add_void_fields_to_productions.sql
```

La `0006` carga las unidades iniciales: kilogramo, gramo, litro y unidad.

La segunda vez no cambia nada:

```text
No hay migraciones pendientes.
```

El comando anota las aplicadas en la tabla `schema_migrations`, para no repetirlas. Hay que correrlo de nuevo cuando se agrega una migración, por ejemplo después de bajar cambios: levantar el servidor **no** las aplica.

Si algo falla, muestra el error y termina con un código de salida distinto de 0:

- **«No se pudo conectar con la base de datos»:** revisar que la base esté encendida y que exista, y los datos de `db` en `backend/config.php`.
- **«Se detuvo en …»:** falló esa migración. Las anteriores quedan aplicadas; esa y las siguientes, pendientes. El número de error se busca en la documentación de MySQL o MariaDB. Antes de repetir el comando hay que revisar si el cambio quedó a medias.

Los errores no muestran la contraseña ni los demás datos de `config.php`. El comando solo funciona en la línea de comandos, no desde la web. El motivo de usar uno está en la [decisión 0006](../decisiones/0006-migraciones.md).

## 5. Primer administrador y recuperación del acceso

Una instalación nueva no tiene cuentas. La primera se crea en la terminal, con las migraciones ya aplicadas:

```bash
php backend/create-admin.php --email=persona@example.com --name="Persona de Ejemplo"
```

Muestra una contraseña temporal generada por el sistema:

```text
Cuenta de administrador creada: persona@example.com
Contraseña temporal: (16 letras y números)
Vence: 2026-12-30 14:05, hora de Costa Rica

Anótela ahora: no se vuelve a mostrar. Hay que cambiarla al entrar.
```

- La contraseña no se puede elegir ni pasar como opción: quedaría escrita en el historial de la terminal.
- Vence en 72 horas. Mientras no se cambie, la cuenta no puede usar el resto del sistema ([decisión 0004](../decisiones/0004-contrasena-temporal.md)).
- Se debe entregar por un medio seguro y no dejarla en capturas ni en archivos.
- Si ya hay una cuenta con ese correo, el comando no la cambia y termina con error.

### Recuperar el acceso de un administrador

Si ningún administrador puede entrar, por ejemplo porque se olvidó la contraseña o venció la temporal, quien tiene acceso al servidor corre:

```bash
php backend/create-admin.php --email=persona@example.com --recover
```

Muestra lo mismo, con «Acceso recuperado» en la primera línea. Además de poner una contraseña temporal nueva:

- reactiva la cuenta si estaba inactiva;
- cierra todas las sesiones que tenía abiertas.

Solo sirve para cuentas con rol Admin que ya existen, y no cambia el nombre: por eso no acepta `--name`. Si la persona acaba de fallar varios ingresos, puede tener que esperar hasta 15 minutos por el [límite de intentos](sesion.md#límite-de-intentos).

Como el de migraciones, este comando solo funciona en la línea de comandos y termina con un código distinto de 0 si algo falla. Si dice «error 1146», faltan las tablas: hay que aplicar las [migraciones](#4-migraciones).

## 6. Servidor de desarrollo

```bash
npm run dev:api
```

Levanta el servidor incluido en PHP, `php -S`, en el puerto 8000.

Para verificar que responde, en otra terminal:

```bash
curl -i http://127.0.0.1:8000/api/health
```

Debe responder `204 No Content`, sin cuerpo. En PowerShell se escribe `curl.exe` en lugar de `curl`.

Esta ruta confirma que la API recibe pedidos y que `config.php` es válido. No se conecta a la base, así que un 204 no prueba que los datos de acceso sean correctos.

Si responde 500, lo más común es que falte `backend/config.php` o que tenga un dato vacío. El motivo queda en el registro de errores de PHP; si no hay uno configurado, aparece en la terminal donde corre `php -S`.

## 7. Frontend y API juntos

Se necesitan dos terminales, las dos en la raíz del proyecto.

En la primera, la API:

```bash
npm run dev:api
```

En la segunda, el frontend:

```bash
npm run dev
```

Vite muestra la dirección que hay que abrir, normalmente `http://localhost:5173`. Los pedidos a `/api/*` los reenvía al servidor de PHP, así que las páginas y la API comparten origen y no hace falta CORS. El reenvío está en [`vite.config.js`](../../vite.config.js); si la API usa otro puerto, hay que cambiarlo ahí.

Si al ingresar sale uno de estos mensajes, el problema está en la API y no en el correo ni en la contraseña:

| Mensaje                                                       | Causa                                | Qué revisar                                                                               |
| ------------------------------------------------------------- | ------------------------------------ | ----------------------------------------------------------------------------------------- |
| «El servidor dio una respuesta inesperada. Intente de nuevo.» | PHP no está corriendo                | Que `npm run dev:api` siga abierto en su terminal                                         |
| «Ocurrió un error en el servidor. Intente de nuevo.»          | Falla la base o `backend/config.php` | Que la base esté encendida, los datos de `config.php` y las [migraciones](#4-migraciones) |

## 8. Producción con Apache

`php -S` es solo para desarrollo. En Apache, la carpeta `backend/public/` se monta en `/api/` con `Alias`, y es la única de `backend/` que debe verse desde la web.

Antes de publicar hay que confirmar con el encargado de sistemas del colegio:

- que `mod_rewrite` esté activo;
- que el servidor lea los `.htaccess`, con `AllowOverride All`;
- que `FollowSymLinks` esté encendido;
- que `/api/` se pueda montar sobre `backend/public/`.

El detalle de cada punto está en [`backend/public/.htaccess`](../../backend/public/.htaccess).

## 9. Verificación de código

Desde `backend/`:

| Comando             | Qué hace                        |
| ------------------- | ------------------------------- |
| `composer cs:check` | Revisa el formato sin cambiarlo |
| `composer cs:fix`   | Corrige el formato              |
| `composer test`     | Corre las pruebas de la API     |

Las pruebas de integración necesitan una base vacía, solo para pruebas, con un nombre que termine en `_test`. **Borran tablas, así que nunca se usa la base de trabajo.** La conexión se indica con las variables de entorno `TEST_DB_NAME`, `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_USER` y `TEST_DB_PASSWORD`, no con `config.php`. Sin `TEST_DB_NAME`, se saltan.

El usuario de esa base necesita además el permiso `PROCESS`. `LastActiveAdminConcurrencyTest` y `UnitInUseConcurrencyTest` lo usan para saber qué conexión está esperando un bloqueo, y sin él fallan con un mensaje que lo dice. `root` ya lo tiene. A otro usuario se lo da un administrador de la base; por ejemplo, si es `test_user` y se conecta desde la misma computadora:

```sql
GRANT PROCESS ON *.* TO 'test_user'@'localhost';
```

- El nombre y el host deben ser los de la cuenta. El mensaje de la prueba muestra el comando con los que reconoció la base.
- Es un permiso global: no se puede dar para una sola base, y deja ver la actividad de las demás conexiones del servidor. Se le da solo al usuario de pruebas, nunca al de `config.php`, porque la API no lo usa.

Desde la raíz:

| Comando                | Qué hace                              |
| ---------------------- | ------------------------------------- |
| `npm run format:check` | Revisa el formato sin cambiarlo       |
| `npm run lint`         | Busca errores en el código JavaScript |
| `npm run build`        | Compila el frontend en `dist/`        |
