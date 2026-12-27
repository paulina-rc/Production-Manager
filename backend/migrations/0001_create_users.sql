-- Crea la tabla users: las personas con cuenta en el sistema.
-- Todas las columnas DATETIME guardan la hora en UTC.
--
-- Sin valores por defecto a propósito: quien inserte debe indicar todas las
-- columnas obligatorias, para que un dato olvidado dé error.
-- session_version empieza en 1 y lo asigna el código que crea la cuenta.
-- El correo se compara sin distinguir mayúsculas, minúsculas ni tildes, por
-- utf8mb4_unicode_ci.

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    -- Correo para ingresar.
    email VARCHAR(150) NOT NULL,
    -- Solo el hash, nunca la contraseña. El largo deja espacio por si PHP
    -- cambia a un algoritmo con un hash más largo.
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'professor', 'administration') NOT NULL,
    -- 0 si la cuenta está desactivada: las cuentas no se borran.
    is_active TINYINT(1) NOT NULL,
    -- 1 si debe cambiar la contraseña al entrar, porque tiene una temporal.
    must_change_password TINYINT(1) NOT NULL,
    -- Cuándo vence la contraseña temporal; vacía si no hay una.
    temporary_password_expires_at DATETIME NULL,
    -- Sube al cambiar la contraseña, y eso cierra las demás sesiones.
    session_version INT UNSIGNED NOT NULL,
    -- Vacía si la persona nunca ha entrado.
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
