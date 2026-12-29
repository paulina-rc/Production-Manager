-- Crea la tabla units: las unidades en que se mide lo producido.
-- Todas las columnas DATETIME guardan la hora en UTC.
--
-- Sin valores por defecto a propósito: quien inserte debe indicar todas las
-- columnas obligatorias, para que un dato olvidado dé error.
-- El nombre y la abreviatura se comparan sin distinguir mayúsculas, minúsculas
-- ni tildes, y la ñ cuenta como n, por utf8mb4_unicode_ci.

CREATE TABLE units (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(50) NOT NULL,
    -- Abreviatura que acompaña a la cantidad, por ejemplo kg.
    symbol VARCHAR(10) NOT NULL,
    -- 0 si solo se cuentan enteros, como en unidades sueltas.
    allows_decimals TINYINT(1) NOT NULL,
    -- 0 si ya no se puede elegir: las unidades no se borran.
    is_active TINYINT(1) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_units_name (name),
    UNIQUE KEY uq_units_symbol (symbol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
