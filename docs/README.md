# Documentación de Control de Producciones

Esta carpeta explica qué hace la versión 2 del sistema, qué reglas y datos maneja, y por qué se construye así.

## Documentos

En el orden en que conviene leerlos:

| Documento                                      | Qué responde                                                                           |
| ---------------------------------------------- | -------------------------------------------------------------------------------------- |
| [Alcance](alcance.md)                          | ¿Qué problema resuelve, para quién, y qué entra y qué no?                              |
| [Requerimientos](requerimientos.md)            | ¿Qué debe hacer el sistema, con qué prioridad y cuándo se da por cumplido?             |
| [Permisos por rol](permisos.md)                | ¿Qué puede hacer cada rol y quién lo decide?                                           |
| [Modelo de datos](modelo-de-datos.md)          | ¿Qué se guarda, cómo se relaciona y qué reglas lo protegen?                            |
| [Convenciones de la API](api/convenciones.md)  | ¿Cómo se piden los datos, cómo responde la API y qué forma tiene un error?             |
| [Sesión](api/sesion.md)                        | ¿Cómo se inicia y se cierra la sesión, y cómo se cambia la contraseña propia?          |
| [Cuentas](api/cuentas.md)                      | ¿Cómo se crean, editan y desactivan las cuentas, y cómo se da una contraseña temporal? |
| [Catálogos](api/catalogos.md)                  | ¿Cómo se crean, editan y desactivan las unidades, los productos y las secciones?       |
| [Producciones](api/producciones.md)            | ¿Cómo se registran, listan y editan las producciones, y de dónde salen las personas?   |
| [Levantar la API en local](api/setup-local.md) | ¿Cómo se corre la API en una computadora de desarrollo?                                |
| [Privacidad y datos personales](privacidad.md) | ¿Qué datos personales se guardan, para qué, quién los ve y por cuánto tiempo?          |
| [Ruta y riesgos](ruta-y-riesgos.md)            | ¿En qué orden se construye y qué se hace si algo sale mal?                             |
| [Guía de la interfaz](interface-guide.md)      | ¿Con qué estilos, íconos, rutas y pedidos se construye una página?                     |

## Decisiones

Cada una explica el contexto, lo que se decidió, lo que se descartó y sus consecuencias.

| Decisión                                                                                          | Qué se decidió                                                                              |
| ------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| [0001. API propia en PHP sin framework](decisiones/0001-api-php-sin-framework.md)                 | La API aplica las reglas y los permisos; las páginas solo muestran datos y le hacen pedidos |
| [0002. Vite con varias páginas](decisiones/0002-vite-varias-paginas.md)                           | Las pantallas usan HTML, CSS y JavaScript, y se suben ya compiladas                         |
| [0003. Composer solo para desarrollo](decisiones/0003-composer-solo-desarrollo.md)                | En el servidor no se instala ninguna librería de PHP                                        |
| [0004. Contraseña temporal generada por un administrador](decisiones/0004-contrasena-temporal.md) | Al olvidarla, se da una temporal de 72 horas, sin correo; hay recuperación en el servidor   |
| [0005. Excel en el navegador y PDF desde la impresión](decisiones/0005-excel-y-pdf.md)            | Los dos archivos salen de los mismos datos que muestra la pantalla                          |
| [0006. Migraciones numeradas y con registro](decisiones/0006-migraciones.md)                      | Un comando aplica los cambios pendientes de la base y anota los ya aplicados                |
| [0007. Cierre de mes sin reapertura](decisiones/0007-cierre-de-mes.md)                            | En un mes cerrado solo Admin cambia registros, y debe escribir el motivo                    |
| [0008. Código de producción a partir del id](decisiones/0008-codigo-de-produccion.md)             | El código es `PM-` más el `id`; no se repite ni cambia                                      |
