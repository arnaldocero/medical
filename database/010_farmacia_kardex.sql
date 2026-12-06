-- =====================================================================
--  Migración 010: Farmacia con lotes, vencimientos y kardex
--  MariaDB 10.4+ · Se puede ejecutar más de una vez.
--
--  - medicamento_lotes: cada compra entra con número de lote y fecha de vencimiento.
--  - medicamento_movimientos: el KARDEX. Toda entrada, despacho, ajuste o baja queda registrado
--    con el lote, la cantidad, el saldo resultante, el documento y el usuario.
--  - medicamentos.stock_actual se mantiene como el total de sus lotes (lo actualiza el sistema
--    en la misma transacción del movimiento).
--  - Las existencias actuales pasan a un lote "SIN LOTE" con un movimiento de saldo inicial,
--    para que el kardex arranque cuadrado. Luego se puede corregir su número y vencimiento.
-- =====================================================================

ALTER TABLE medicamentos ADD COLUMN IF NOT EXISTS codigo_cum VARCHAR(30) NULL AFTER codigo_barras;
ALTER TABLE medicamentos ADD COLUMN IF NOT EXISTS registro_invima VARCHAR(50) NULL AFTER codigo_cum;

CREATE TABLE IF NOT EXISTS medicamento_lotes (
    id                   INT(11) NOT NULL AUTO_INCREMENT,
    clinica_id           INT(11) NOT NULL,
    centro_id            INT(11) NULL,
    medicamento_id       INT(11) NOT NULL,
    numero_lote          VARCHAR(50) NOT NULL,
    fecha_vencimiento    DATE NULL,
    cantidad_inicial     INT(11) NOT NULL DEFAULT 0,
    cantidad_disponible  INT(11) NOT NULL DEFAULT 0,
    costo_unitario       DECIMAL(12,2) NOT NULL DEFAULT 0,
    proveedor            VARCHAR(150) NULL,
    observacion          VARCHAR(255) NULL,
    usuario_id           INT(11) NULL,
    fecha_ingreso        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_lote_medicamento (medicamento_id, fecha_vencimiento),
    KEY idx_lote_vence (centro_id, fecha_vencimiento),
    CONSTRAINT fk_lote_medicamento FOREIGN KEY (medicamento_id) REFERENCES medicamentos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medicamento_movimientos (
    id               INT(11) NOT NULL AUTO_INCREMENT,
    clinica_id       INT(11) NOT NULL,
    centro_id        INT(11) NULL,
    medicamento_id   INT(11) NOT NULL,
    lote_id          INT(11) NULL,
    tipo             VARCHAR(20) NOT NULL,
    entrada          INT(11) NOT NULL DEFAULT 0,
    salida           INT(11) NOT NULL DEFAULT 0,
    saldo            INT(11) NOT NULL DEFAULT 0,
    saldo_lote       INT(11) NOT NULL DEFAULT 0,
    costo_unitario   DECIMAL(12,2) NOT NULL DEFAULT 0,
    documento        VARCHAR(80) NULL,
    formula_id       INT(11) NULL,
    observacion      VARCHAR(255) NULL,
    usuario_id       INT(11) NULL,
    fecha            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mov_medicamento (medicamento_id, fecha),
    KEY idx_mov_formula (formula_id),
    CONSTRAINT fk_mov_medicamento FOREIGN KEY (medicamento_id) REFERENCES medicamentos (id),
    CONSTRAINT fk_mov_lote FOREIGN KEY (lote_id) REFERENCES medicamento_lotes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Existencias actuales → lote "SIN LOTE" (solo medicamentos que aún no tienen lotes)
INSERT INTO medicamento_lotes (clinica_id, centro_id, medicamento_id, numero_lote, fecha_vencimiento, cantidad_inicial, cantidad_disponible, observacion)
SELECT m.clinica_id, m.centro_id, m.id, 'SIN LOTE', NULL, m.stock_actual, m.stock_actual,
       'Existencias anteriores al kardex: actualice el número de lote y el vencimiento'
FROM medicamentos m
WHERE m.stock_actual > 0
  AND NOT EXISTS (SELECT 1 FROM medicamento_lotes l WHERE l.medicamento_id = m.id);

-- Movimiento de saldo inicial de esos lotes
INSERT INTO medicamento_movimientos (clinica_id, centro_id, medicamento_id, lote_id, tipo, entrada, saldo, saldo_lote, documento, observacion)
SELECT l.clinica_id, l.centro_id, l.medicamento_id, l.id, 'SALDO_INICIAL', l.cantidad_inicial, l.cantidad_inicial, l.cantidad_inicial,
       'MIGRACIÓN 010', 'Saldo existente al iniciar el kardex'
FROM medicamento_lotes l
WHERE l.numero_lote = 'SIN LOTE'
  AND NOT EXISTS (SELECT 1 FROM medicamento_movimientos mv WHERE mv.lote_id = l.id);
