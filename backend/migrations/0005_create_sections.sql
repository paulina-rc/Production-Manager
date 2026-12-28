-- Crea la tabla sections: las secciones de cada curso lectivo.
-- Todas las columnas DATETIME guardan la hora en UTC.
--
-- Sin valores por defecto a propósito: quien inserte debe indicar todas las
-- columnas obligatorias, para que un dato olvidado dé error.

CREATE TABLE sections (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- Nivel y número, por ejemplo 10-1.
    name VARCHAR(20) NOT NULL,
    -- Curso lectivo, por ejemplo 2026. No se edita: movería de año los registros.
    school_year SMALLINT UNSIGNED NOT NULL,
    -- 0 si ya no se puede elegir: las secciones no se borran.
    is_active TINYINT(1) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    -- La 10-1 de 2026 y la de 2027 son dos secciones. El año va primero para que
    -- el índice sirva también al filtrar por curso lectivo.
    UNIQUE KEY uq_sections_school_year_name (school_year, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
