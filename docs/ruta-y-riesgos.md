# Ruta y riesgos de la versión 2

Este documento dice en qué orden se construye la versión 2, qué es lo primero que hay que cumplir y qué se hace si algo sale mal.

## Ruta

La versión 1 es la etiqueta `v1.0.0`. La versión 2 se construye en 14 ramas, en este orden. Cada una se une a `main` con un pull request.

| #   | Rama                      | Qué entrega                                                                       | Versión  |
| --- | ------------------------- | --------------------------------------------------------------------------------- | -------- |
| 1   | `docs/v2-planning`        | Alcance, requerimientos, modelo de datos y decisiones                             | —        |
| 2   | `chore/v2-setup`          | Retiro de la versión 1, Vite, estándares de código, pruebas y revisión automática | —        |
| 3   | `feat/api-core`           | Entrada de la API, base de datos, migraciones y errores                           | —        |
| 4   | `feat/app-shell`          | Estilos del diseño, menús de computadora y celular, y mensajes                    | —        |
| 5   | `feat/auth`               | Ingreso, sesión, roles, perfil y cambio de contraseña                             | —        |
| 6   | `feat/users`              | Cuentas y contraseñas temporales                                                  | —        |
| 7   | `feat/catalogs`           | Productos, unidades y secciones                                                   | —        |
| 8   | `feat/productions`        | Registrar, listar, filtrar, ver y editar producciones                             | `v2.0.0` |
| 9   | `feat/production-history` | Anulación con motivo e historial                                                  | —        |
| 10  | `feat/search`             | Buscador general                                                                  | —        |
| 11  | `feat/reports`            | Reportes por periodo, cierre de mes, Excel y PDF                                  | —        |
| 12  | `feat/home`               | Resumen, calendario y últimos registros                                           | `v2.1.0` |
| 13  | `docs/production-hosting` | Publicación en el servidor del colegio, respaldos, privacidad y accesibilidad     | `v2.2.0` |
| 14  | `feat/demo-mode`          | Demostración pública con datos ficticios                                          | `v2.3.0` |

La etiqueta de cada versión se crea en `main` después de unir su rama. La `v2.2.0` es la que se publica en el colegio.

## Qué es el núcleo

El núcleo es todo lo que tiene prioridad «Debe» en los [requerimientos](requerimientos.md), hasta la 2.2.0. **Ninguna mejora lo atrasa.** Si falta tiempo, lo «Debería» y lo «Podría» esperan:

- Repetir un registro reciente (RF-15) entra en la rama 8 solo si no la demora.
- La demostración pública (RF-23) empieza después de la 2.2.0.
- La comparación con el periodo anterior y el registro sin conexión no tienen rama todavía; también van después de la 2.2.0.

## Cuándo está terminada una rama

- Pasa las revisiones de formato, errores y compilación, y las pruebas.
- Se probó con los tres roles: Admin, Profesor y Administración.
- Se probó en celular y solo con teclado.
- La documentación de la API y el estado del proyecto están al día.

En cada rama se aplica lo que ya existe: la primera, por ejemplo, solo tiene documentos.

## Riesgos

| Qué puede pasar                                  | Cómo se nota a tiempo                                                                                             | Plan B                                                                                                                                                                                                                                                       |
| ------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| El servidor tiene una versión vieja de PHP       | Se pide la versión al encargado de sistemas antes de la rama 13                                                   | Pedir que la actualicen a 8.2 o más. Si no se puede, proponer otro servidor al colegio; no se adapta el código a una versión vieja                                                                                                                           |
| El servidor no tiene HTTPS                       | Se abre la dirección del servidor con `https://` y se revisa que el navegador no dé advertencias                  | Pedir que instalen un certificado; los hay gratuitos. Sin HTTPS no se publica, porque las contraseñas viajarían sin protección                                                                                                                               |
| No hay forma de subir archivos o correr comandos | Se pide un acceso de prueba, se sube un archivo y se corre un comando                                             | Subir los archivos con el panel del servidor o por medio del encargado. Para la primera instalación, correr las migraciones en otra computadora e importar esa base. Las actualizaciones necesitan quien corra el comando; si no hay, proponer otro servidor |
| Las preguntas al colegio siguen sin respuesta    | Al terminar cada rama se revisan las [preguntas abiertas](alcance.md#preguntas-abiertas)                          | Seguir con lo supuesto: PHP 8.2, SQL compatible con las dos bases y el nombre sin escudo. Las del servidor sí frenan la publicación: se insiste con la docente a cargo                                                                                       |
| El alcance crece                                 | Se pide algo que no está en los requerimientos, o una rama entrega más de lo que dice la tabla                    | Anotarlo para después de la 2.2.0. Solo entra antes si sin eso no se puede publicar                                                                                                                                                                          |
| Se pierden datos por falta de respaldo           | Antes de publicar, se restaura una copia en otra computadora; después, se revisa que la última copia sea reciente | Restaurar la última copia y volver a registrar lo que falte. Mientras no haya respaldo automático, hacer uno a mano, siempre antes de una migración, y guardarlo fuera del servidor                                                                          |
