# Alcance de la versión 2

Este documento dice qué problema resuelve Control de Producciones, para quién, y qué entra y qué no entra en la versión 2.2.0, que es la que se publica en el colegio.

## Qué problema resuelve

El Colegio de Aguas Zarcas necesita registrar sus producciones agroindustriales y consultarlas después: qué se produjo, cuánto, qué día, con qué sección y quién lo hizo. El sistema reemplaza el registro en papel por uno solo, con permisos por rol y reportes por periodo.

La versión 1 ya cubría lo básico, pero tenía fallas que podían dejar datos falsos en los reportes. La versión 2 se rehace por completo en el mismo repositorio. No hay datos que importar, porque la versión 1 no tiene datos reales.

## Para quién

| Rol            | Para qué lo usa                                                                       |
| -------------- | ------------------------------------------------------------------------------------- |
| Admin          | Tiene todos los permisos; solo este rol administra cuentas y catálogos y cierra meses |
| Profesor       | Registra producciones, las consulta todas y corrige o anula las que registró          |
| Administración | Registra, corrige y anula cualquier producción; consulta y exporta reportes           |

Habrá dos personas con el rol Admin: la docente a cargo y el encargado de sistemas del colegio.

## Qué corrige de la versión 1

| Problema en la versión 1                                                                      | Qué hace la versión 2                                                               |
| --------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| Editar un registro con un producto o una sección inactivos los cambiaba por otros, sin avisar | Conserva los originales                                                             |
| No se podía anular un registro, y editarlo borraba el valor anterior                          | Anula con motivo y guarda quién cambió qué y cuándo                                 |
| La unidad personalizada salía como «Otro»                                                     | Usa un catálogo de unidades                                                         |
| Desactivar una cuenta o cambiar su rol no tenía efecto hasta el siguiente ingreso             | Revisa el estado y el rol en cada pedido                                            |
| El ingreso no renovaba la sesión ni limitaba los intentos                                     | Renueva la sesión y frena los intentos después de 5 fallos en 15 minutos            |
| Los errores técnicos salían en pantalla y todo el proyecto estaba en la carpeta pública       | Guarda los errores en el servidor y publica solo las páginas y la entrada de la API |
| Una instalación nueva quedaba incompleta                                                      | Se completa con un solo comando                                                     |
| Había cuatro reportes casi iguales                                                            | Un solo reporte sirve para todo periodo                                             |
| El README y el código no coincidían sobre qué puede editar Administración                     | Administración edita cualquier registro, y el cambio queda en el historial          |
| No había pruebas automáticas                                                                  | Prueba reglas y permisos en cada cambio                                             |

## Qué incluye la versión 2.2.0

- **Cuentas:** ingreso con correo y contraseña, cambio de contraseña, contraseñas temporales y activación o desactivación de cuentas.
- **Catálogos:** productos con su unidad habitual, unidades y secciones por curso lectivo.
- **Producciones:** registrar, listar, filtrar, ver, editar y anular con motivo. Se filtran por fechas, producto, sección, estado y persona (quien registró o quien procesó). Cada una tiene un código único, por ejemplo PM-1171, y guarda quién la registró y quién la procesó. Solo se aceptan fechas de lunes a viernes, y la sección debe ser del mismo año que la fecha.
- **Registro rápido:** «Guardar y registrar otro» y repetir un registro reciente.
- **Historial:** quién hizo cada cambio, con qué rol, cuándo, y los valores anterior y nuevo.
- **Buscador general:** por producto, código, sección, responsable o fecha.
- **Reportes:** por semana, mes, semestre, año o fechas propias, con salida a Excel y PDF. Nunca suman unidades distintas.
- **Cierre de mes:** después de cerrarlo, solo Admin cambia sus registros y debe escribir el motivo.
- **Inicio:** resumen, calendario y últimos registros.
- **Publicación:** instalación en el servidor del colegio, página de privacidad y guías de despliegue, de respaldo y de uso por rol.

Funciona en celular y computadora, y se puede usar completo con teclado.

## Qué queda para después

- **Demostración pública con datos ficticios (2.3.0):** sirve al portafolio; el colegio no la necesita para trabajar.
- **Comparación con el periodo anterior:** es útil, pero no corrige un problema de la versión 1.
- **Registro sin conexión:** ayudaría si la señal es mala en la planta, pero tampoco corrige un problema de la versión 1.

## Qué queda fuera

- **Inventario y ventas:** son otro sistema.
- **Nombres u otros datos de estudiantes:** son datos de menores y el registro no los necesita.
- **Borrar información:** se perdería el rastro. Las producciones se anulan; productos, unidades, secciones y cuentas se desactivan.
- **Recuperar la contraseña por correo:** un administrador genera una temporal.
- **Modo oscuro:** el diseño aprobado no lo incluye.

## Preguntas abiertas

Ninguna frena el desarrollo. Las del servidor deben responderse antes de publicar.

- [POR CONFIRMAR: versión de PHP y base de datos (MySQL o MariaDB) del servidor del colegio. Responde: encargado de sistemas. Mientras tanto: PHP 8.2 y SQL compatible con las dos bases.]
- [POR CONFIRMAR: si el servidor tiene Apache y HTTPS, y cómo se suben los archivos. Responde: encargado de sistemas. Mientras tanto: Apache con HTTPS.]
- [POR CONFIRMAR: nombre oficial del colegio y permiso para usar su escudo. Responde: docente a cargo. Mientras tanto: solo el nombre, sin escudo.]
