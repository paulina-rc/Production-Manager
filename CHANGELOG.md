# Registro de cambios

El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/).
Las versiones llevan solo números, por ejemplo 2.0.0.

## [Sin publicar]

### Agregado

- Documentación de la versión 2 en `docs/`: alcance, requerimientos, permisos por rol, modelo de datos, privacidad, ruta y riesgos.
- Ocho decisiones técnicas documentadas, cada una con su contexto, las alternativas descartadas y sus consecuencias.
- Base del frontend con Vite, preparada para varias páginas.
- Base de `backend/`: carga de clases sin Composer, hora en UTC y pruebas con PHPUnit.
- Reglas de formato y de código con Prettier, ESLint, PHP-CS-Fixer y EditorConfig, y configuración compartida de VS Code.
- Revisión automática de cada pull request hacia `main`: formato, errores de código, compilación y pruebas de PHP.
- Plantilla de pull request, formularios para reportar errores y proponer mejoras, y responsable del código.
- Guía de contribución y política de seguridad, con un medio privado para reportar vulnerabilidades.

### Cambiado

- Git ignora también la configuración real, los respaldos, las hojas de cálculo y las cachés de las herramientas, para no subir contraseñas ni datos del negocio.

### Eliminado

- Aplicación de la versión 1, con sus dependencias de PHP, sus scripts de base de datos y su configuración de Docker. El código sigue disponible en la etiqueta `v1.0.0`.
- Documentos de contexto de la versión 1, que estaban desactualizados.

## [1.0.0] - 2026-09-01

### Agregado

- Ingreso con contraseñas cifradas con hash, tres roles y contraseña temporal asignada por un administrador, que se cambia al ingresar.
- Registro, edición, consulta y búsqueda de producciones; cada profesor edita solo las suyas.
- Productos y secciones que se crean, editan y activan o desactivan, pero no se borran.
- Reportes semanales, mensuales, semestrales y anuales, con totales por producto y por sección, sin sumar unidades distintas.
- Exportación de los reportes a Excel y PDF, con sus totales.
- Interfaz con modo claro y oscuro, tablas adaptadas al celular y gráfico de producción de 7 días.

[Sin publicar]: https://github.com/paulina-rc/Production-Manager/compare/v1.0.0...main
[1.0.0]: https://github.com/paulina-rc/Production-Manager/releases/tag/v1.0.0
