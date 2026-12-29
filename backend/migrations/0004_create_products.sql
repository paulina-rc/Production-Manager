-- Crea la tabla products: los productos que se pueden registrar.
-- Todas las columnas DATETIME guardan la hora en UTC.
--
-- Sin valores por defecto a propósito: quien inserte debe indicar todas las
-- columnas obligatorias, para que un dato olvidado dé error.
-- El nombre se compara sin distinguir mayúsculas, minúsculas ni tildes, y la ñ
-- cuenta como n, por utf8mb4_unicode_ci.

CREATE TABLE products (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    -- Unidad habitual. Cada producción guarda su propia copia, así que
    -- cambiarla no afecta los registros anteriores.
    default_unit_id INT UNSIGNED NOT NULL,
    -- 0 si ya no se puede elegir: los productos no se borran.
    is_active TINYINT(1) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_products_name (name),
    -- Lo pide la clave foránea, y sirve para contar los productos de una unidad.
    KEY idx_products_default_unit_id (default_unit_id),
    -- La base rechaza una unidad que no existe. Que esté activa lo revisa la API.
    CONSTRAINT fk_products_default_unit_id FOREIGN KEY (default_unit_id) REFERENCES units (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
