-- Agrega a productions quién la anuló, cuándo y por qué.
-- voided_at guarda la hora en UTC.
--
-- Una producción sin anular lleva las tres columnas en NULL; una anulada, las
-- tres con valor. Las que ya existen quedan sin anular.

ALTER TABLE productions
    ADD COLUMN voided_at DATETIME NULL,
    ADD COLUMN voided_by INT UNSIGNED NULL,
    ADD COLUMN void_reason VARCHAR(500) NULL,
    -- Lo pide la clave foránea.
    ADD KEY idx_productions_voided_by (voided_by),
    ADD CONSTRAINT fk_productions_voided_by FOREIGN KEY (voided_by) REFERENCES users (id),
    -- Las tres se llenan juntas o quedan vacías las tres. MySQL anterior a 8.0.16
    -- no revisa los CHECK: ahí solo lo cuida la API.
    ADD CONSTRAINT ck_productions_void CHECK (
        (voided_at IS NULL AND voided_by IS NULL AND void_reason IS NULL)
        OR (voided_at IS NOT NULL AND voided_by IS NOT NULL AND void_reason IS NOT NULL)
    );
