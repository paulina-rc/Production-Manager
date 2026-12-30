# Registro de cambios

El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/).
Las versiones llevan solo números, por ejemplo 2.0.0.

## [Sin publicar]

## [2.0.0] - 2026-12-30

Sistema reescrito desde cero, que ya permite registrar, consultar y editar producciones. Todavía no incluye todo lo que tenía la versión 1: faltan, entre otras cosas, el buscador, los reportes y la exportación.

### Agregado

- Documentación de la versión 2 en `docs/`: alcance, requerimientos, permisos por rol, modelo de datos, privacidad, ruta y riesgos.
- Ocho decisiones técnicas documentadas, cada una con su contexto, las alternativas descartadas y sus consecuencias.
- Base del frontend con Vite, preparada para varias páginas.
- Base de `backend/`: carga de clases sin Composer, hora en UTC y pruebas con PHPUnit.
- Reglas de formato y de código con Prettier, ESLint, PHP-CS-Fixer y EditorConfig, y configuración compartida de VS Code.
- Revisión automática de cada pull request hacia `main`: formato, errores de código, compilación, migraciones y pruebas de PHP con una base MariaDB.
- Plantilla de pull request, formularios para reportar errores y proponer mejoras, y responsable del código.
- Guía de contribución y política de seguridad, con un medio privado para reportar vulnerabilidades.
- API en PHP sin framework, con respuestas y errores en JSON de forma fija y mensajes en español.
- Migraciones numeradas: un comando crea las tablas y aplica solo las que faltan.
- Guías para levantar la API en una computadora y para construir páginas, y la documentación de cada ruta en `docs/api/`.
- Diseño «Oliva y maíz», con letra e íconos instalados en el proyecto, sin servicios externos.
- Menú lateral en computadora y menú abajo en celular, con Producciones, Registrar y «Más», que abre las demás páginas y el botón de cerrar sesión. Cada persona ve solo los enlaces de su rol.
- Páginas de ingreso, de contraseña nueva y de perfil, donde cada persona cambia su contraseña.
- Protección del ingreso: límite de intentos fallidos, cierre de la sesión a los 30 minutos sin uso y token CSRF en cada cambio.
- Contraseñas de 10 caracteres o más, con letras y números. Cambiarla cierra las otras sesiones de esa cuenta.
- Comando para crear el primer administrador y para recuperar el acceso desde el servidor.
- Página de cuentas, solo para Admin: crearlas, activarlas o desactivarlas y generar contraseñas temporales, que vencen a las 72 horas. Siempre queda al menos un administrador activo.
- Tarjeta de cada cuenta: al tocar una persona se ven su estado y su último ingreso, y se editan su nombre, su correo y su rol. El perfil muestra la misma tarjeta, solo para leer.
- Página de productos y unidades: cada unidad indica si acepta decimales, y no se puede desactivar mientras la use un producto activo. Empieza con kilogramo, gramo, litro y unidad.
- Página de secciones por curso lectivo: la 10-1 de un año y la del siguiente son dos secciones distintas. El nombre se escribe libremente, hasta 20 caracteres.
- Página para registrar una producción: la unidad sale del producto, la cantidad se escribe con coma o con punto y se puede repetir una de las últimas cuatro.
- Lista de producciones, de 20 en 20, con filtros por fecha, producto, sección, estado y persona. Es la primera página que se ve al ingresar.
- Página de cada producción: al tocar una en la lista se ven todos sus datos, y quien tiene permiso la edita ahí mismo.
- Historial de cada producción: al registrarla o editarla se guarda quién lo hizo, con qué rol, cuándo y qué cambió. Todavía no hay una pantalla para verlo.
- Columna «Registros» en productos y en secciones: dice cuántas producciones usan cada uno.

### Cambiado

- Git ignora también la configuración real, los respaldos, las hojas de cálculo y las cachés de las herramientas, para no subir contraseñas ni datos del negocio.

### Eliminado

- Aplicación de la versión 1, con sus dependencias de PHP, sus scripts de base de datos y su configuración de Docker. El código sigue disponible en la etiqueta `v1.0.0`.
- Documentos de contexto de la versión 1, que estaban desactualizados.

### Corregido

- La contraseña ya no queda en la dirección ni en el historial si un formulario se envía antes de que la página termine de cargar.

## [1.0.0] - 2026-09-01

### Agregado

- Ingreso con contraseñas cifradas con hash, tres roles y contraseña temporal asignada por un administrador, que se cambia al ingresar.
- Registro, edición, consulta y búsqueda de producciones; cada profesor edita solo las suyas.
- Productos y secciones que se crean, editan y activan o desactivan, pero no se borran.
- Reportes semanales, mensuales, semestrales y anuales, con totales por producto y por sección, sin sumar unidades distintas.
- Exportación de los reportes a Excel y PDF, con sus totales.
- Interfaz con modo claro y oscuro, tablas adaptadas al celular y gráfico de producción de 7 días.

[Sin publicar]: https://github.com/paulina-rc/Production-Manager/compare/v2.0.0...main
[2.0.0]: https://github.com/paulina-rc/Production-Manager/compare/v1.0.0...v2.0.0
[1.0.0]: https://github.com/paulina-rc/Production-Manager/releases/tag/v1.0.0
