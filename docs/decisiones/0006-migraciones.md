# 0006. Migraciones numeradas y con registro

- Estado: Aceptada
- Fecha: 2026-12-22

## Contexto

La base cambia junto con el código, y cada copia del sistema debe tener la misma estructura: la de desarrollo, la de pruebas y la del colegio.

En la versión 1 los cambios se corrían a mano y nada anotaba cuáles ya estaban aplicados. Además, `schema.sql` quedó incompleto: le falta una columna de `users` que se agregó después, así que una instalación nueva no funcionaba bien.

## Decisión

Cada cambio de la base es un archivo SQL numerado. Un comando corre en orden los pendientes y anota los aplicados en la tabla `schema_migrations`.

Una migración aplicada no se edita: para corregirla se crea otra.

## Alternativas descartadas

- **Pegar SQL a mano en phpMyAdmin:** es fácil saltarse un archivo o correrlo dos veces, y no queda registro.
- **Mantener un solo `schema.sql`:** sirve para instalar desde cero, pero no para actualizar una base con datos. En la versión 1 quedó incompleto.

## Consecuencias

Buenas:

- Una instalación nueva queda completa con un solo comando.
- Actualizar una base con datos usa el mismo comando y corre solo lo que falta.
- La tabla `schema_migrations` dice qué cambios tiene cada base.

Malas:

- MySQL y MariaDB no deshacen un `CREATE TABLE` si la migración falla a la mitad. La base puede quedar con una parte del cambio, y hay que arreglarla a mano antes de volver a correr el comando.
- Por eso conviene que cada migración sea pequeña y que se haga un respaldo antes de correrlas en el colegio.
- Un error pequeño en una migración aplicada también necesita un archivo nuevo.
