# 0001. API propia en PHP sin framework

- Estado: Aceptada
- Fecha: 2026-12-22

## Contexto

La versión 2 se rehace por completo. En la versión 1, los mismos archivos PHP consultaban la base y armaban el HTML, así que un cambio en la pantalla podía dañar una regla, y las reglas no se podían probar por separado.

El servidor del colegio todavía no se conoce. [POR CONFIRMAR: versión de PHP, base de datos y si tiene Apache con HTTPS.] Mientras tanto se trabaja con PHP 8.2 y Apache.

## Decisión

El sistema tiene una API propia en PHP, sin framework, en el mismo repositorio que las páginas. La API revisa los permisos, aplica las reglas y consulta la base. Las páginas solo muestran datos y le hacen pedidos.

## Alternativas descartadas

- **Laravel:** trae muchas dependencias para un sistema pequeño.
- **Seguir con PHP que mezcla SQL y HTML, como en la versión 1:** mantiene juntas la pantalla y las reglas, que es lo que se quiere separar.

## Consecuencias

Buenas:

- Corre en cualquier hosting con Apache y PHP, sin instalar un framework.
- Las reglas y los permisos están en un solo lugar y se pueden probar sin abrir una pantalla.
- Un cambio en la API y en la página que la usa puede ir en el mismo pull request.

Malas:

- Hay que escribir y mantener el enrutador, la sesión y la protección CSRF, que un framework ya trae.
- Un error en esas partes afecta la seguridad de todo el sistema, así que necesitan pruebas propias.
