-- Crea la tabla productions: cada producción registrada.
-- Todas las columnas DATETIME guardan la hora en UTC.
--
-- Sin valores por defecto a propósito: quien inserte debe indicar todas las
-- columnas obligatorias, para que un dato olvidado dé error.
-- El código (PM-0007) no se guarda: sale del id. El estado tampoco: se calcula.

CREATE TABLE productions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- Solo el día, sin hora: no se convierte de zona horaria.
    production_date DATE NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    section_id INT UNSIGNED NOT NULL,
    -- DECIMAL guarda el valor exacto, sin redondeos.
    quantity DECIMAL(10,2) NOT NULL,
    -- Copia de la unidad del producto al registrar: si el producto cambia de
    -- unidad después, este registro no cambia.
    unit_id INT UNSIGNED NOT NULL,
    raw_materials TEXT NOT NULL,
    -- Quien escribió el dato. Decide qué puede editar un profesor.
    registered_by INT UNSIGNED NOT NULL,
    -- Quien hizo el trabajo. Puede ser otra persona.
    processed_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    -- La lista filtra por fechas y ordena por fecha y luego por id, que InnoDB
    -- ya agrega al final de cada índice.
    KEY idx_productions_production_date (production_date),
    -- Los piden las claves foráneas, y sirven para los filtros de la lista.
    KEY idx_productions_product_id (product_id),
    KEY idx_productions_section_id (section_id),
    KEY idx_productions_unit_id (unit_id),
    KEY idx_productions_registered_by (registered_by),
    KEY idx_productions_processed_by (processed_by),
    -- La base rechaza un id que no existe. Que esté activo lo revisa la API.
    CONSTRAINT fk_productions_product_id FOREIGN KEY (product_id) REFERENCES products (id),
    CONSTRAINT fk_productions_section_id FOREIGN KEY (section_id) REFERENCES sections (id),
    CONSTRAINT fk_productions_unit_id FOREIGN KEY (unit_id) REFERENCES units (id),
    CONSTRAINT fk_productions_registered_by FOREIGN KEY (registered_by) REFERENCES users (id),
    CONSTRAINT fk_productions_processed_by FOREIGN KEY (processed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
