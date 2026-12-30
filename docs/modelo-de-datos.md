# Modelo de datos

Este documento dice qué guarda Control de Producciones, cómo se relacionan las tablas y qué reglas protegen los datos. La tabla central es `productions`.

## Diagrama

Muestra las llaves y las columnas principales; la lista completa está en las tablas de abajo. `login_attempts` y `schema_migrations` no se relacionan con ninguna otra.

```mermaid
erDiagram
    users ||--o{ productions : "registra"
    users ||--o{ productions : "procesa"
    users |o--o{ productions : "anula"
    users ||--o{ change_log : "hace el cambio"
    users ||--o{ month_closings : "cierra"
    units ||--o{ products : "es la unidad habitual"
    units ||--o{ productions : "mide"
    products ||--o{ productions : "se produce en"
    sections ||--o{ productions : "participa en"
    productions ||--o{ change_log : "tiene historial"

    users {
        int id PK
        varchar full_name
        varchar email UK
        enum role
        tinyint is_active
    }
    units {
        int id PK
        varchar name UK
        varchar symbol UK
        tinyint allows_decimals
        tinyint is_active
    }
    products {
        int id PK
        varchar name UK
        int default_unit_id FK
        tinyint is_active
    }
    sections {
        int id PK
        varchar name "único junto con school_year"
        smallint school_year "único junto con name"
        tinyint is_active
    }
    productions {
        int id PK
        date production_date
        int product_id FK
        int section_id FK
        decimal quantity
        int unit_id FK
        int registered_by FK
        int processed_by FK
        datetime voided_at
        int voided_by FK
    }
    change_log {
        int id PK
        int production_id FK
        int user_id FK
        varchar user_name
        enum user_role
        enum action
        longtext changes
        varchar reason
    }
    month_closings {
        smallint closing_year PK
        tinyint closing_month PK
        int closed_by FK
        datetime closed_at
    }
    login_attempts {
        int id PK
        varchar email
        varchar ip
        datetime created_at
    }
    schema_migrations {
        varchar filename PK
        datetime applied_at
    }
```

## Tablas

Los tipos funcionan igual en MySQL y en MariaDB. Los `id` los asigna la base en orden ascendente. Las columnas de sí o no usan `TINYINT(1)`: 1 es sí y 0 es no.

### `users`

Personas con cuenta en el sistema.

| Columna                         | Tipo                                         | Obligatoria | Para qué sirve                                            |
| ------------------------------- | -------------------------------------------- | ----------- | --------------------------------------------------------- |
| `id`                            | INT UNSIGNED                                 | Sí          | Llave primaria                                            |
| `full_name`                     | VARCHAR(100)                                 | Sí          | Nombre que se muestra en registros e historial            |
| `email`                         | VARCHAR(150)                                 | Sí          | Correo para ingresar; único                               |
| `password_hash`                 | VARCHAR(255)                                 | Sí          | Hash de la contraseña; la contraseña nunca se guarda      |
| `role`                          | ENUM(`admin`, `professor`, `administration`) | Sí          | Rol que define los permisos                               |
| `is_active`                     | TINYINT(1)                                   | Sí          | Si la cuenta puede usar el sistema                        |
| `must_change_password`          | TINYINT(1)                                   | Sí          | Si debe cambiar la contraseña al entrar                   |
| `temporary_password_expires_at` | DATETIME                                     | No          | Cuándo vence la contraseña temporal; vacía si no hay una  |
| `session_version`               | INT UNSIGNED                                 | Sí          | Al subir, se cierran las sesiones abiertas de esta cuenta |
| `last_login_at`                 | DATETIME                                     | No          | Último ingreso; vacía si nunca ha entrado                 |
| `created_at`                    | DATETIME                                     | Sí          | Cuándo se creó                                            |
| `updated_at`                    | DATETIME                                     | Sí          | Cuándo se modificó por última vez                         |

`session_version` sube cuando:

- la persona cambia su contraseña; la sesión desde donde la cambió sigue abierta;
- un administrador le genera una contraseña temporal nueva;
- un administrador desactiva la cuenta, si estaba activa;
- se recupera el acceso con `create-admin.php --recover`.

### `login_attempts`

Intentos fallidos de ingreso, para frenar a quien prueba contraseñas. No apunta a `users` porque también cuenta correos sin cuenta.

| Columna      | Tipo         | Obligatoria | Para qué sirve                                                                                              |
| ------------ | ------------ | ----------- | ----------------------------------------------------------------------------------------------------------- |
| `id`         | INT UNSIGNED | Sí          | Llave primaria                                                                                              |
| `email`      | VARCHAR(150) | Sí          | Correo del intento, exista o no la cuenta; sin espacios alrededor, en minúsculas y cortado a 150 caracteres |
| `ip`         | VARCHAR(45)  | Sí          | Dirección desde donde se intentó; alcanza para IPv4 e IPv6                                                  |
| `created_at` | DATETIME     | Sí          | Cuándo ocurrió; permite contar solo los recientes                                                           |

### `units`

Unidades en que se mide lo producido.

| Columna           | Tipo         | Obligatoria | Para qué sirve                                |
| ----------------- | ------------ | ----------- | --------------------------------------------- |
| `id`              | INT UNSIGNED | Sí          | Llave primaria                                |
| `name`            | VARCHAR(50)  | Sí          | Nombre de la unidad; único                    |
| `symbol`          | VARCHAR(10)  | Sí          | Abreviatura que acompaña a la cantidad; única |
| `allows_decimals` | TINYINT(1)   | Sí          | Si la cantidad puede llevar decimales         |
| `is_active`       | TINYINT(1)   | Sí          | Si se puede elegir                            |
| `created_at`      | DATETIME     | Sí          | Cuándo se creó                                |
| `updated_at`      | DATETIME     | Sí          | Cuándo se modificó por última vez             |

### `products`

Productos que se pueden registrar.

| Columna           | Tipo         | Obligatoria | Para qué sirve                          |
| ----------------- | ------------ | ----------- | --------------------------------------- |
| `id`              | INT UNSIGNED | Sí          | Llave primaria                          |
| `name`            | VARCHAR(150) | Sí          | Nombre del producto; único              |
| `default_unit_id` | INT UNSIGNED | Sí          | Unidad habitual; apunta a `units`       |
| `is_active`       | TINYINT(1)   | Sí          | Si se puede elegir en un registro nuevo |
| `created_at`      | DATETIME     | Sí          | Cuándo se creó                          |
| `updated_at`      | DATETIME     | Sí          | Cuándo se modificó por última vez       |

### `sections`

Secciones de cada curso lectivo. `name` y `school_year` son únicos juntos: la 10-1 de 2026 y la de 2027 son dos secciones.

| Columna       | Tipo              | Obligatoria | Para qué sirve                          |
| ------------- | ----------------- | ----------- | --------------------------------------- |
| `id`          | INT UNSIGNED      | Sí          | Llave primaria                          |
| `name`        | VARCHAR(20)       | Sí          | Nombre de la sección, por ejemplo 10-1  |
| `school_year` | SMALLINT UNSIGNED | Sí          | Curso lectivo, por ejemplo 2026         |
| `is_active`   | TINYINT(1)        | Sí          | Si se puede elegir en un registro nuevo |
| `created_at`  | DATETIME          | Sí          | Cuándo se creó                          |
| `updated_at`  | DATETIME          | Sí          | Cuándo se modificó por última vez       |

### `productions`

Cada producción registrada.

| Columna           | Tipo          | Obligatoria | Para qué sirve                                                |
| ----------------- | ------------- | ----------- | ------------------------------------------------------------- |
| `id`              | INT UNSIGNED  | Sí          | Llave primaria; de aquí sale el código                        |
| `production_date` | DATE          | Sí          | Día en que se produjo, sin hora                               |
| `product_id`      | INT UNSIGNED  | Sí          | Qué se produjo; apunta a `products`                           |
| `section_id`      | INT UNSIGNED  | Sí          | Con qué sección; apunta a `sections`                          |
| `quantity`        | DECIMAL(10,2) | Sí          | Cuánto se produjo; guarda el valor exacto, sin redondeos      |
| `unit_id`         | INT UNSIGNED  | Sí          | Unidad de la cantidad, copiada del producto; apunta a `units` |
| `raw_materials`   | TEXT          | Sí          | Materia prima usada                                           |
| `registered_by`   | INT UNSIGNED  | Sí          | Quién la registró; apunta a `users`                           |
| `processed_by`    | INT UNSIGNED  | Sí          | Quién la procesó; apunta a `users`                            |
| `created_at`      | DATETIME      | Sí          | Cuándo se registró                                            |
| `updated_at`      | DATETIME      | Sí          | Cuándo se modificó por última vez                             |
| `voided_at`       | DATETIME      | No          | Cuándo se anuló; vacía si no está anulada                     |
| `voided_by`       | INT UNSIGNED  | No          | Quién la anuló; apunta a `users`                              |
| `void_reason`     | VARCHAR(500)  | No          | Por qué se anuló                                              |

Las tres columnas de anulación se llenan juntas o quedan vacías las tres.

### `change_log`

Historial de cada producción: una fila por acción.

| Columna         | Tipo                                         | Obligatoria | Para qué sirve                                                            |
| --------------- | -------------------------------------------- | ----------- | ------------------------------------------------------------------------- |
| `id`            | INT UNSIGNED                                 | Sí          | Llave primaria                                                            |
| `production_id` | INT UNSIGNED                                 | Sí          | Qué producción cambió; apunta a `productions`                             |
| `user_id`       | INT UNSIGNED                                 | Sí          | Quién hizo el cambio; apunta a `users`                                    |
| `user_name`     | VARCHAR(100)                                 | Sí          | Nombre que tenía al hacer el cambio, aunque después se corrija en `users` |
| `user_role`     | ENUM(`admin`, `professor`, `administration`) | Sí          | Rol que tenía al hacer el cambio, aunque después sea otro                 |
| `action`        | ENUM(`create`, `update`, `void`)             | Sí          | Si registró, editó o anuló                                                |
| `changes`       | LONGTEXT                                     | Sí          | JSON con cada campo, su valor anterior y el nuevo                         |
| `reason`        | VARCHAR(500)                                 | No          | Motivo; obligatorio al anular y en meses cerrados                         |
| `created_at`    | DATETIME                                     | Sí          | Cuándo se hizo el cambio                                                  |

`changes` usa `LONGTEXT` porque MySQL y MariaDB no guardan igual el tipo `JSON`. La API revisa que el contenido sea válido. Es una lista con un objeto por campo: `field` es el campo, `from` el valor anterior y `to` el nuevo. Por ejemplo, al corregir la cantidad y quién procesó:

```json
[
  { "field": "quantity", "from": "12.50", "to": "15.00" },
  {
    "field": "processed_by",
    "from": { "id": 4, "name": "Persona de Ejemplo" },
    "to": { "id": 6, "name": "Otra Persona de Ejemplo" }
  }
]
```

- **Los campos son siete:** `production_date`, `product`, `section`, `quantity`, `unit`, `raw_materials` y `processed_by`.
- **`product`, `section`, `unit` y `processed_by`** guardan `id` y `name`, con el nombre de ese momento. Es por la misma razón que `user_name`: el historial no cambia aunque después se corrija el nombre.
- **Los demás** guardan el valor como texto; la cantidad, con punto y dos decimales.

Lo que lleva la lista depende de la acción:

- **Al registrar:** los siete campos, con `from` en `null`.
- **Al editar:** solo los campos que cambiaron.
- **Al anular:** una lista vacía, `[]`, porque el motivo va en `reason`.

### `month_closings`

Meses cerrados. La llave es el año más el mes, así que un mes no se puede cerrar dos veces. Si un mes no aparece, está abierto.

| Columna         | Tipo              | Obligatoria | Para qué sirve                                     |
| --------------- | ----------------- | ----------- | -------------------------------------------------- |
| `closing_year`  | SMALLINT UNSIGNED | Sí          | Año del mes cerrado; parte de la llave primaria    |
| `closing_month` | TINYINT UNSIGNED  | Sí          | Mes cerrado, de 1 a 12; parte de la llave primaria |
| `closed_by`     | INT UNSIGNED      | Sí          | Quién lo cerró; apunta a `users`                   |
| `closed_at`     | DATETIME          | Sí          | Cuándo se cerró                                    |

### `schema_migrations`

Migraciones ya aplicadas, para no correr ninguna dos veces.

| Columna      | Tipo         | Obligatoria | Para qué sirve                                     |
| ------------ | ------------ | ----------- | -------------------------------------------------- |
| `filename`   | VARCHAR(255) | Sí          | Nombre del archivo de la migración; llave primaria |
| `applied_at` | DATETIME     | Sí          | Cuándo se aplicó                                   |

## Reglas que protegen los datos

### Nada se borra

Productos, unidades, secciones y cuentas se desactivan; las producciones se anulan con motivo. Borrar uno de estos datos dejaría registros viejos sin producto, sin sección o sin responsable, y se perdería el rastro de lo que pasó.

Lo inactivo no se ofrece en registros nuevos, pero los que ya lo usan lo conservan, también al editarlos. Una producción anulada sigue visible y deja de contar en los reportes.

La excepción son los intentos fallidos de ingreso: los que tienen más de 24 horas se borran solos, porque solo importan los recientes.

### El código sale del `id`

El código es `PM-` más el `id`, con ceros a la izquierda hasta completar al menos cuatro cifras: el 7 es PM-0007, el 1171 es PM-1171 y el 12345 es PM-12345.

No se guarda aparte. Como el `id` es único y no cambia, el código tampoco se puede repetir ni cambiar, aunque la producción se edite o se anule.

Puede haber saltos en la numeración: si un registro falla al guardarse, la base puede gastar ese número. Un salto no significa que se borró una producción.

### La unidad se copia al registrar

Al registrar, `unit_id` se copia de la unidad habitual del producto. Si después cambia la unidad del producto, los registros viejos no cambian. Sin esa copia, 20 litros podrían pasar a leerse como 20 kilogramos.

Al editar, depende de si cambia el producto:

- **Si cambia,** `unit_id` pasa a la unidad habitual del producto nuevo y la cantidad se valida otra vez, porque esa unidad puede no aceptar decimales. El historial guarda los dos cambios: el producto y la unidad.
- **Si no cambia,** `unit_id` tampoco, aunque el producto ya tenga otra unidad habitual.

### Una unidad con decimales en uso los conserva

`allows_decimals` no se puede quitar si ya hay producciones con decimales en esa unidad. Si se quitara, esas cantidades quedarían contra la regla de su propia unidad.

### Una unidad en uso no se desactiva

Una unidad no se puede desactivar si algún producto activo la tiene como unidad habitual. Ese producto se seguiría registrando con una unidad que ya no se puede elegir.

### El curso lectivo de una sección no cambia

`school_year` no se edita, porque movería de año todos los registros de esa sección. Si se creó con el año equivocado, se desactiva y se crea otra.

### El estado se calcula

El estado no se guarda. Se decide en este orden:

1. **Anulado**, si tiene `voided_at`.
2. **Editado**, si el historial tiene al menos una acción `update`.
3. **Registrado**, en los demás casos.

Si se guardara en una columna, podría contradecir la anulación o el historial.

### Quien registra y quien procesa se guardan por separado

`registered_by` y `processed_by` pueden ser personas distintas o la misma. Se guardan las dos porque responden preguntas diferentes: quién escribió el dato y quién hizo el trabajo. Además, el permiso de un profesor para editar o anular depende solo de quien registró.

### Solo de lunes a viernes, y nunca en el futuro

Solo se produce de lunes a viernes, y una producción se registra cuando ya ocurrió: otra fecha sería un error. Lo revisa la API al registrar y al editar, porque un pedido puede llegar sin pasar por la pantalla.

### La fecha y la sección son del mismo año

El año de `production_date` y el `school_year` de la sección deben ser iguales. Así nadie elige por error la 10-1 del año anterior, que se llama igual. Lo revisa la API al registrar y al editar, aunque cambie solo la fecha.

### Un mes cerrado protege sus registros

Un mes se puede cerrar cuando ya terminó, y no se vuelve a abrir. Después, solo Admin registra, edita o anula producciones con fecha de ese mes, y debe escribir el motivo. Así los reportes ya entregados no cambian sin explicación.

Al cambiar la fecha de una producción se revisan los dos meses, el anterior y el nuevo. Ninguno puede estar cerrado, salvo que el cambio lo haga Admin con motivo. Si se revisara uno solo, se podría sacar una producción de un mes cerrado, o meterla en él, y cambiar sus totales.

### La producción y su historial se guardan juntos

Cada registro, edición o anulación guarda la producción y su fila de `change_log` en la misma transacción: se guardan las dos o ninguna. Así no queda un cambio sin rastro ni un rastro de algo que no pasó.

### Las horas van en UTC

Todas las columnas `DATETIME` guardan la hora en UTC, para que no dependan de la configuración del servidor. La pantalla las muestra en hora de Costa Rica.

«Hoy» se calcula con la hora de Costa Rica. Con UTC, desde las 6 p. m. el sistema creería que ya es el día siguiente y aceptaría una fecha futura. `production_date` es solo un día, sin hora, y no se convierte.

### Unidades distintas nunca se suman

Los totales se calculan por unidad: 10 kilogramos más 5 litros no son 15 de nada. Por eso la unidad es un catálogo y no un texto libre: al registrar, nadie separa un mismo total por escribir «kg» una vez y «kilos» otra.
