-- Agrega las unidades con que empieza el sistema.
--
-- Va como migración para que una instalación nueva quede lista con un solo
-- comando, y para que corra una sola vez: si un administrador después cambia o
-- desactiva una unidad, esto no la devuelve a como estaba.
-- UTC_TIMESTAMP() porque las columnas DATETIME guardan la hora en UTC.

INSERT INTO units (name, symbol, allows_decimals, is_active, created_at, updated_at) VALUES
    ('Kilogramo', 'kg', 1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('Gramo', 'g', 1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('Litro', 'L', 1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
    ('Unidad', 'unidades', 0, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP());
