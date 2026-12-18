-- 023: Factura electrónica con software propio: XML oficial de la DIAN y firma digital.
-- EJECUTAR ANTES de actualizar el código de HMS. Se puede ejecutar más de una vez.
--
-- * fe_configuracion: datos fiscales del facturador (los del RUT), software registrado en la DIAN y certificado digital.
--   El PIN y el certificado con su llave se guardan cifrados (FE_CLAVE_CIFRADO del .env). La contraseña del certificado no se guarda.
-- * fe_documentos: XML firmado de cada factura o nota.
-- * eps: correo y dirección, que la DIAN pide del adquiriente.

ALTER TABLE fe_configuracion
  ADD COLUMN IF NOT EXISTS razon_social VARCHAR(200) NULL COMMENT 'Como aparece en el RUT',
  ADD COLUMN IF NOT EXISTS tipo_persona TINYINT NOT NULL DEFAULT 1 COMMENT '1 = jurídica, 2 = natural',
  ADD COLUMN IF NOT EXISTS responsabilidades VARCHAR(60) NOT NULL DEFAULT 'R-99-PN' COMMENT 'Códigos DIAN separados por ;',
  ADD COLUMN IF NOT EXISTS tributo VARCHAR(2) NOT NULL DEFAULT 'ZZ' COMMENT '01 IVA, 04 INC, ZA ambos, ZZ no aplica',
  ADD COLUMN IF NOT EXISTS municipio VARCHAR(5) NULL COMMENT 'Código DANE',
  ADD COLUMN IF NOT EXISTS software_id VARCHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS software_pin_cifrado TEXT NULL,
  ADD COLUMN IF NOT EXISTS certificado_cifrado MEDIUMTEXT NULL COMMENT 'Certificado, llave y cadena, cifrados',
  ADD COLUMN IF NOT EXISTS certificado_info TEXT NULL COMMENT 'JSON con titular, emisor, serie y vigencia',
  ADD COLUMN IF NOT EXISTS certificado_vence DATETIME NULL;

ALTER TABLE fe_documentos
  ADD COLUMN IF NOT EXISTS xml LONGTEXT NULL COMMENT 'XML firmado',
  ADD COLUMN IF NOT EXISTS firmado_en DATETIME NULL;

ALTER TABLE eps
  ADD COLUMN IF NOT EXISTS email VARCHAR(150) NULL COMMENT 'Correo donde recibe las facturas electrónicas',
  ADD COLUMN IF NOT EXISTS direccion VARCHAR(200) NULL,
  ADD COLUMN IF NOT EXISTS municipio VARCHAR(5) NULL COMMENT 'Código DANE';
