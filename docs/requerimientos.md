# Requerimientos de la versión 2

- **Códigos:** RF es un requerimiento funcional (lo que el sistema hace) y RNF, uno no funcional (cómo debe funcionar); el número solo lo identifica.
- **Prioridades:** «Debe» es obligatorio para publicar la 2.2.0, «Debería» es importante pero no la frena y «Podría» es opcional; los RNF no llevan prioridad.

## Funcionales

| Código | Requerimiento                                             | Prioridad | Se cumple cuando                                                                                                                  | Rama                      |
| ------ | --------------------------------------------------------- | --------- | --------------------------------------------------------------------------------------------------------------------------------- | ------------------------- |
| RF-01  | Ingresar con correo y contraseña                          | Debe      | Con datos correctos entra; con datos malos el mensaje no dice cuál falló                                                          | `feat/auth`               |
| RF-02  | Frenar intentos de ingreso                                | Debe      | Después de 5 fallos en 15 minutos, el siguiente intento se rechaza                                                                | `feat/auth`               |
| RF-03  | Cambiar la contraseña propia                              | Debe      | Pide la actual y cierra las demás sesiones                                                                                        | `feat/auth`               |
| RF-04  | Crear, activar y desactivar cuentas                       | Debe      | Una cuenta desactivada pierde el acceso en su siguiente pedido                                                                    | `feat/users`              |
| RF-05  | Generar una contraseña temporal                           | Debe      | Se muestra una vez, vence en 72 horas y obliga a cambiarla al entrar                                                              | `feat/users`              |
| RF-06  | Conservar siempre un administrador activo                 | Debe      | El sistema no deja desactivar al último                                                                                           | `feat/users`              |
| RF-07  | Administrar productos con su unidad                       | Debe      | Al registrar, la unidad sale sola según el producto                                                                               | `feat/catalogs`           |
| RF-08  | Administrar unidades                                      | Debe      | Cada una tiene nombre y abreviatura, y no se repite                                                                               | `feat/catalogs`           |
| RF-09  | Administrar secciones por curso lectivo                   | Debe      | La 10-1 de 2026 y la de 2027 son dos secciones                                                                                    | `feat/catalogs`           |
| RF-10  | Registrar una producción                                  | Debe      | Se guarda con fecha, producto, sección, cantidad, materia prima, quién la registró y quién la procesó; rechaza sábados y domingos | `feat/productions`        |
| RF-11  | Asignar un código único                                   | Debe      | El código no se repite y no cambia al editar ni al anular                                                                         | `feat/productions`        |
| RF-12  | Listar y filtrar producciones                             | Debe      | Filtra por fechas, producto, sección, estado y persona (quien registró o quien procesó), con páginas                              | `feat/productions`        |
| RF-13  | Ver el detalle de una producción                          | Debe      | Muestra todos los datos, el estado y el código                                                                                    | `feat/productions`        |
| RF-14  | Editar una producción                                     | Debe      | Admin y Administración editan todas y Profesor solo las que registró; un producto o sección inactivos se conservan                | `feat/productions`        |
| RF-15  | Repetir un registro reciente                              | Debería   | Llena el formulario con los datos de uno anterior                                                                                 | `feat/productions`        |
| RF-16  | Anular con motivo                                         | Debe      | Admin y Administración anulan todas y Profesor solo las que registró; deja de contar en los reportes y sigue visible como Anulado | `feat/production-history` |
| RF-17  | Ver el historial de cambios                               | Debe      | Dice quién, con qué rol, cuándo, valor anterior y valor nuevo                                                                     | `feat/production-history` |
| RF-18  | Buscar en todo el sistema                                 | Debe      | Encuentra por producto, código, sección, responsable y fecha                                                                      | `feat/search`             |
| RF-19  | Ver reportes por periodo                                  | Debe      | Semana, mes, semestre, año o fechas propias, sin sumar unidades distintas                                                         | `feat/reports`            |
| RF-20  | Exportar a Excel y PDF                                    | Debe      | El archivo tiene los mismos totales que la pantalla                                                                               | `feat/reports`            |
| RF-21  | Cerrar un mes terminado                                   | Debe      | Después, solo Admin cambia registros de ese mes y escribe el motivo                                                               | `feat/reports`            |
| RF-22  | Ver el inicio con resumen, calendario y últimos registros | Debe      | Al tocar un día se ven sus registros                                                                                              | `feat/home`               |
| RF-23  | Probar una demostración pública                           | Podría    | Usa datos ficticios y se restablece sola                                                                                          | `feat/demo-mode`          |

## No funcionales

| Código | Tema           | Se cumple cuando                                                                                                                                               |
| ------ | -------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| RNF-01 | Permisos       | Cada ruta de la API rechaza los roles que no corresponden, con prueba automática                                                                               |
| RNF-02 | Seguridad      | La sesión usa cookie HttpOnly, Secure y SameSite; todo cambio exige token CSRF; las contraseñas se guardan con hash y el servidor envía cabeceras de seguridad |
| RNF-03 | Privacidad     | Del personal se guarda nombre, correo, autoría de los cambios e IP de los ingresos fallidos; ningún dato de estudiantes                                        |
| RNF-04 | Rendimiento    | El listado muestra 50 registros en menos de 2 segundos en un celular con 4G                                                                                    |
| RNF-05 | Accesibilidad  | Se usa completo con teclado y cumple contraste WCAG AA                                                                                                         |
| RNF-06 | Compatibilidad | Funciona desde 360 px de ancho, en Chrome, Edge, Firefox y Safari actuales                                                                                     |
| RNF-07 | Respaldo       | Una copia de la base se restaura en otra computadora siguiendo solo la guía                                                                                    |
| RNF-08 | Migración      | Una instalación nueva queda completa con un solo comando de migraciones                                                                                        |
| RNF-09 | Mantenimiento  | CI revisa formato, errores, compilación y pruebas en cada pull request                                                                                         |
