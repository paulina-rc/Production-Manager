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

3. En la sección `session`, poner `cookie_secure` en `false`. En local se usa HTTP, sin HTTPS, y algunos navegadores no guardarían la cookie de la sesión. **En producción siempre va en `true`.**

4. Crear la base con el mismo nombre que se puso en `name`. Por ejemplo, si es `production_manager`:

   ```sql
   CREATE DATABASE production_manager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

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

Las migraciones son archivos SQL numerados que crean o cambian las tablas. Van en `backend/migrations/`. **Por ahora no hay ninguna**, así que no hay que hacer nada en este paso.

Las aplica la clase `Migrator` (`backend/src/Database/Migrator.php`): corre en orden las pendientes y anota las aplicadas en la tabla `schema_migrations`, para no repetirlas.

Levantar el servidor **no** corre las migraciones. Se aplican solo cuando se llama a `Migrator`, y todavía no existe el comando que lo hace: [POR DECIDIR: en qué commit se agrega `backend/migrate.php`]. El motivo de usar un comando está en la [decisión 0006](../decisiones/0006-migraciones.md).

## 5. Servidor de desarrollo

Desde la raíz del proyecto, no desde `backend/`:

```bash
php -S 127.0.0.1:8000 -t backend/public backend/public/router.php
```

Para verificar que responde, en otra terminal:

```bash
curl -i http://127.0.0.1:8000/api/health
```

Debe responder `204 No Content`, sin cuerpo. En PowerShell se escribe `curl.exe` en lugar de `curl`.

Esta ruta confirma que la API recibe pedidos y que `config.php` es válido. No se conecta a la base, así que un 204 no prueba que los datos de acceso sean correctos.

Si responde 500, lo más común es que falte `backend/config.php` o que tenga un dato vacío. El motivo queda en el registro de errores de PHP; si no hay uno configurado, aparece en la terminal donde corre `php -S`.

## 6. Frontend y API juntos

Se necesitan dos terminales, las dos en la raíz del proyecto.

En la primera, la API:

```bash
php -S 127.0.0.1:8000 -t backend/public backend/public/router.php
```

En la segunda, el frontend:

```bash
npm run dev
```

Vite muestra la dirección que hay que abrir, normalmente `http://localhost:5173`. Los pedidos a `/api/*` los reenvía al servidor de PHP, así que las páginas y la API comparten origen y no hace falta CORS. El reenvío está en [`vite.config.js`](../../vite.config.js); si la API usa otro puerto, hay que cambiarlo ahí.

## 7. Producción con Apache

`php -S` es solo para desarrollo. En Apache, la carpeta `backend/public/` se monta en `/api/` con `Alias`, y es la única de `backend/` que debe verse desde la web.

Antes de publicar hay que confirmar con el encargado de sistemas del colegio:

- que `mod_rewrite` esté activo;
- que el servidor lea los `.htaccess`, con `AllowOverride All`;
- que `FollowSymLinks` esté encendido;
- que `/api/` se pueda montar sobre `backend/public/`.

El detalle de cada punto está en [`backend/public/.htaccess`](../../backend/public/.htaccess).

## 8. Verificación de código

Desde `backend/`:

| Comando             | Qué hace                        |
| ------------------- | ------------------------------- |
| `composer cs:check` | Revisa el formato sin cambiarlo |
| `composer cs:fix`   | Corrige el formato              |
| `composer test`     | Corre las pruebas de la API     |

Las pruebas de integración necesitan una base vacía, solo para pruebas, con un nombre que termine en `_test`. **Borran tablas, así que nunca se usa la base de trabajo.** La conexión se indica con las variables de entorno `TEST_DB_NAME`, `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_USER` y `TEST_DB_PASSWORD`, no con `config.php`. Sin `TEST_DB_NAME`, se saltan.

Desde la raíz:

| Comando                | Qué hace                              |
| ---------------------- | ------------------------------------- |
| `npm run format:check` | Revisa el formato sin cambiarlo       |
| `npm run lint`         | Busca errores en el código JavaScript |
| `npm run build`        | Compila el frontend en `dist/`        |
