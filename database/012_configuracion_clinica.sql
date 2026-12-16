-- =====================================================================
--  Migración 012: Configuración por clínica (feature flags)
--  MariaDB 10.4+ · Se puede ejecutar más de una vez.
--
--  - modo_facturacion: 'particular' (solo cobra a particulares), 'eps' (solo a EPS) o 'mixto' (ambos).
--    En modo particular se ocultan EPS, contratos y manuales tarifarios; en modo EPS, la caja particular.
--  - modulos_inactivos: lista separada por comas de módulos apagados para la clínica
--    (farmacia, inventario, rips, factura_electronica). Vacío = todos activos.
--  Lo configura el proveedor del software con scripts/configurar_clinica.php (no la clínica).
-- =====================================================================

ALTER TABLE clientes_clinicas ADD COLUMN IF NOT EXISTS modo_facturacion VARCHAR(10) NOT NULL DEFAULT 'mixto' AFTER plan_contratado;
ALTER TABLE clientes_clinicas ADD COLUMN IF NOT EXISTS modulos_inactivos VARCHAR(500) NULL AFTER modo_facturacion;
