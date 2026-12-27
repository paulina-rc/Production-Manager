-- Crea la tabla login_attempts: los intentos fallidos de ingreso, para frenar a
-- quien prueba contraseñas. Los de más de 24 horas se borran solos.
-- La columna DATETIME guarda la hora en UTC.
--
-- Sin valores por defecto a propósito: quien inserte debe indicar todas las
-- columnas obligatorias, para que un dato olvidado dé error.
-- No lleva clave foránea hacia users porque también cuenta correos sin cuenta.

CREATE TABLE login_attempts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- El correo del intento, exista o no la cuenta: sin espacios alrededor, en
    -- minúsculas y cortado a 150 caracteres.
    email VARCHAR(150) NOT NULL,
    -- Dirección desde donde se intentó; 45 caracteres alcanzan para IPv6.
    ip VARCHAR(45) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    -- Para el límite por pareja: cuenta los fallos recientes de un correo desde
    -- una IP.
    KEY idx_login_attempts_email_ip_created_at (email, ip, created_at),
    -- Para el límite por IP sola: cuenta los fallos recientes de una IP con
    -- cualquier correo. El índice anterior no sirve, porque empieza por email.
    KEY idx_login_attempts_ip_created_at (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
