-- Crea la tabla change_log: el historial de cada producción, una fila por acción.
-- Todas las columnas DATETIME guardan la hora en UTC.
--
-- Sin valores por defecto a propósito: quien inserte debe indicar todas las
-- columnas obligatorias, para que un dato olvidado dé error.

CREATE TABLE change_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    production_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    -- Nombre y rol de ese momento, aunque después cambien en users.
    user_name VARCHAR(100) NOT NULL,
    user_role ENUM('admin', 'professor', 'administration') NOT NULL,
    action ENUM('create', 'update', 'void') NOT NULL,
    -- JSON con cada campo, su valor anterior y el nuevo. Es LONGTEXT porque MySQL
    -- y MariaDB no guardan igual el tipo JSON; la API revisa que sea válido.
    changes LONGTEXT NOT NULL,
    -- Obligatorio al anular y en meses cerrados; lo revisa la API.
    reason VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    -- Para saber si una producción tiene ediciones, que es lo que decide su
    -- estado, y para leer su historial.
    KEY idx_change_log_production_id_action (production_id, action),
    KEY idx_change_log_user_id (user_id),
    CONSTRAINT fk_change_log_production_id FOREIGN KEY (production_id) REFERENCES productions (id),
    CONSTRAINT fk_change_log_user_id FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
