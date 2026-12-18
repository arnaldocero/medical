-- Estructura completa de Medical Creations (migraciones 001 a 024 incluidas) para el ambiente de DEMOSTRACIÓN.
-- Generado desde la base de pruebas; la carga scripts/demo/crear_demo.php. No contiene datos de personas.


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `articulos_inventario` (
  `id_articulo` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) DEFAULT NULL,
  `codigo` varchar(50) NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `categoria` enum('Objetos de aseo','Gafas','Insumos','Equipos','Otros artículos') NOT NULL,
  `descripcion` text DEFAULT NULL,
  `unidad_medida` varchar(50) NOT NULL DEFAULT 'Unidad',
  `stock_actual` int(11) NOT NULL DEFAULT 0,
  `stock_minimo` int(11) NOT NULL DEFAULT 5,
  `precio_compra` decimal(12,2) NOT NULL DEFAULT 0.00,
  `precio_venta` decimal(12,2) NOT NULL DEFAULT 0.00,
  `proveedor` varchar(150) DEFAULT NULL,
  `fecha_ingreso` date NOT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `estado` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = Activo, 0 = Inactivo',
  `fecha_registro` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_articulo`),
  UNIQUE KEY `unique_codigo_clinica` (`clinica_id`,`codigo`),
  KEY `idx_clinica_codigo` (`clinica_id`,`codigo`),
  KEY `idx_centro` (`centro_id`),
  CONSTRAINT `fk_arti_centro` FOREIGN KEY (`centro_id`) REFERENCES `centros_medicos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `asignacion_centros` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `centro_id` int(11) NOT NULL,
  `fecha_asignacion` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usuario_centro` (`usuario_id`,`centro_id`),
  KEY `usuario_id` (`usuario_id`),
  KEY `centro_id` (`centro_id`),
  CONSTRAINT `asignacion_centros_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios_clinicas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `asignacion_centros_ibfk_2` FOREIGN KEY (`centro_id`) REFERENCES `centros_medicos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `auditoria` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) DEFAULT NULL,
  `centro_id` int(11) DEFAULT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `usuario_nombre` varchar(150) DEFAULT NULL,
  `modulo` varchar(40) NOT NULL,
  `accion` varchar(40) NOT NULL,
  `registro_id` varchar(40) DEFAULT NULL,
  `descripcion` varchar(500) NOT NULL,
  `datos_antes` longtext DEFAULT NULL,
  `datos_despues` longtext DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_clinica_fecha` (`clinica_id`,`fecha`),
  KEY `idx_modulo` (`modulo`,`accion`),
  KEY `idx_usuario` (`usuario_id`),
  KEY `idx_registro` (`modulo`,`registro_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER IF NOT EXISTS trg_auditoria_no_update BEFORE UPDATE ON auditoria
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La auditoria no se puede modificar' */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER IF NOT EXISTS trg_auditoria_no_delete BEFORE DELETE ON auditoria
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La auditoria no se puede borrar' */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `avisos_vencimiento` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `fecha_vencimiento` date NOT NULL,
  `dias_antes` int(11) NOT NULL,
  `destino` varchar(20) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `aviso_unico` (`clinica_id`,`fecha_vencimiento`,`dias_antes`,`destino`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bitacora_admin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) DEFAULT NULL,
  `usuario_nombre` varchar(100) DEFAULT NULL,
  `accion` varchar(20) NOT NULL,
  `entidad` varchar(30) NOT NULL,
  `entidad_id` int(11) DEFAULT NULL,
  `descripcion` varchar(255) NOT NULL,
  `cambios` text DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_fecha` (`fecha`),
  KEY `idx_entidad` (`entidad`,`entidad_id`),
  KEY `idx_usuario` (`usuario_id`,`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `centros_medicos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `nombre_centro` varchar(150) NOT NULL,
  `nit` varchar(20) DEFAULT NULL,
  `codigo_habilitacion` varchar(12) DEFAULT NULL,
  `telefono` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `direccion` text DEFAULT NULL,
  `ciudad` varchar(50) DEFAULT NULL,
  `estado` tinyint(1) DEFAULT 1,
  `fecha_creacion` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `citas_medicas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `paciente_id` int(11) NOT NULL,
  `medico_id` int(11) NOT NULL,
  `centro_id` int(11) NOT NULL,
  `consultorio_id` int(11) NOT NULL,
  `servicio_id` int(11) NOT NULL,
  `fecha_cita` date NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fin` time NOT NULL,
  `motivo_consulta` text DEFAULT NULL,
  `valor_cita` decimal(10,2) DEFAULT 0.00,
  `estado` enum('Asignada','En Sala','En Consulta','Atendida','Cancelada') NOT NULL DEFAULT 'Asignada',
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `paciente_id` (`paciente_id`),
  KEY `medico_id` (`medico_id`),
  KEY `centro_id` (`centro_id`),
  KEY `consultorio_id` (`consultorio_id`),
  KEY `fk_citas_servicios` (`servicio_id`),
  CONSTRAINT `citas_medicas_ibfk_1` FOREIGN KEY (`paciente_id`) REFERENCES `usuarios_clinicas` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `citas_medicas_ibfk_2` FOREIGN KEY (`medico_id`) REFERENCES `usuarios_clinicas` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `citas_medicas_ibfk_3` FOREIGN KEY (`centro_id`) REFERENCES `centros_medicos` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `citas_medicas_ibfk_4` FOREIGN KEY (`consultorio_id`) REFERENCES `consultorios` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_citas_servicios` FOREIGN KEY (`servicio_id`) REFERENCES `servicios` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `clientes_clinicas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nit_empresa` varchar(20) DEFAULT NULL,
  `nombre_clinica` varchar(200) NOT NULL,
  `representante_legal` varchar(150) DEFAULT NULL,
  `telefono` varchar(20) DEFAULT NULL,
  `email_contacto` varchar(100) DEFAULT NULL,
  `plan_contratado` enum('Basico','Medio','Alto') DEFAULT 'Basico',
  `modo_facturacion` varchar(10) NOT NULL DEFAULT 'mixto',
  `modulos_inactivos` varchar(500) DEFAULT NULL,
  `limite_medicos` int(11) DEFAULT NULL,
  `limite_usuarios` int(11) DEFAULT NULL,
  `fecha_activacion` date DEFAULT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `estado` int(11) DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nit_empresa` (`nit_empresa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `consultorios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) NOT NULL,
  `nombre_consultorio` varchar(50) NOT NULL,
  `tipo` varchar(50) DEFAULT 'General',
  `estado` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `clinica_id` (`clinica_id`),
  KEY `centro_id` (`centro_id`),
  CONSTRAINT `consultorios_ibfk_1` FOREIGN KEY (`clinica_id`) REFERENCES `clientes_clinicas` (`id`),
  CONSTRAINT `consultorios_ibfk_2` FOREIGN KEY (`centro_id`) REFERENCES `centros_medicos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contratos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `eps_id` int(11) NOT NULL,
  `manual_id` int(11) NOT NULL,
  `numero_contrato` varchar(50) NOT NULL,
  `objeto_contrato` text DEFAULT NULL,
  `fecha_inicio` date NOT NULL,
  `fecha_fin` date NOT NULL,
  `porcentaje_cobertura` decimal(5,2) DEFAULT 100.00 COMMENT 'Porcentaje que cubre la EPS (ej: 100%)',
  `modalidad_pago` varchar(2) NOT NULL DEFAULT '04',
  `cobertura_plan` varchar(2) NOT NULL DEFAULT '01',
  `numero_poliza` varchar(50) DEFAULT NULL,
  `estado` tinyint(1) DEFAULT 1 COMMENT '1: Vigente, 0: Vencido/Inactivo',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_contratos_clinica` (`clinica_id`),
  KEY `fk_contratos_eps` (`eps_id`),
  KEY `fk_contratos_manual` (`manual_id`),
  CONSTRAINT `fk_contratos_clinica` FOREIGN KEY (`clinica_id`) REFERENCES `clientes_clinicas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_contratos_eps` FOREIGN KEY (`eps_id`) REFERENCES `eps` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_contratos_manual` FOREIGN KEY (`manual_id`) REFERENCES `manuales` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `datos_medicos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `tipo_documento` varchar(2) NOT NULL DEFAULT 'CC',
  `numero_documento` varchar(20) DEFAULT NULL,
  `licencia_medica` varchar(50) NOT NULL,
  `especialidad` varchar(100) NOT NULL,
  `universidad_egreso` varchar(150) DEFAULT NULL,
  `anos_experiencia` int(11) DEFAULT 0,
  `estado_medico` tinyint(1) DEFAULT 1,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `licencia_medica` (`licencia_medica`),
  KEY `usuario_id` (`usuario_id`),
  CONSTRAINT `datos_medicos_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios_clinicas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `diagnosticos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `codigo_cie` varchar(10) NOT NULL,
  `descripcion` varchar(255) NOT NULL,
  `version` varchar(10) DEFAULT 'CIE-10' COMMENT 'CIE-10 o CIE-11',
  `estado` tinyint(1) DEFAULT 1 COMMENT '1: Activo, 0: Inactivo',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_codigo_cie` (`codigo_cie`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dian_resoluciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) DEFAULT NULL,
  `numero_resolucion` varchar(50) NOT NULL,
  `prefijo` varchar(10) DEFAULT NULL,
  `numero_inicial` int(11) NOT NULL,
  `numero_final` int(11) NOT NULL,
  `consecutivo_actual` int(11) NOT NULL,
  `fecha_resolucion` date NOT NULL,
  `vigencia_meses` int(11) NOT NULL,
  `fecha_vencimiento` date NOT NULL,
  `clave_tecnica` varchar(255) DEFAULT NULL,
  `estado` enum('activa','inactiva','agotada','vencida') DEFAULT 'activa',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `clinica_id` (`clinica_id`),
  KEY `idx_centro` (`centro_id`),
  CONSTRAINT `dian_resoluciones_ibfk_1` FOREIGN KEY (`clinica_id`) REFERENCES `clientes_clinicas` (`id`),
  CONSTRAINT `fk_dian_centro` FOREIGN KEY (`centro_id`) REFERENCES `centros_medicos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `disponibilidad_medica` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `especialidad_id` int(11) NOT NULL,
  `centro_id` int(11) NOT NULL,
  `consultorio_id` int(11) NOT NULL,
  `dia_semana` enum('Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo') NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fin` time NOT NULL,
  `duracion_cita` int(11) DEFAULT 20,
  `estado` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `usuario_id` (`usuario_id`),
  KEY `especialidad_id` (`especialidad_id`),
  KEY `centro_id` (`centro_id`),
  KEY `consultorio_id` (`consultorio_id`),
  CONSTRAINT `disponibilidad_medica_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios_clinicas` (`id`),
  CONSTRAINT `disponibilidad_medica_ibfk_2` FOREIGN KEY (`especialidad_id`) REFERENCES `especialidades` (`id`),
  CONSTRAINT `disponibilidad_medica_ibfk_3` FOREIGN KEY (`centro_id`) REFERENCES `centros_medicos` (`id`),
  CONSTRAINT `disponibilidad_medica_ibfk_4` FOREIGN KEY (`consultorio_id`) REFERENCES `consultorios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `eps` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `codigo_minsalud` varchar(20) NOT NULL,
  `nit` varchar(20) DEFAULT NULL,
  `estado` tinyint(1) DEFAULT 1 COMMENT '1 = Activa, 0 = Inactiva',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `email` varchar(150) DEFAULT NULL COMMENT 'Correo donde recibe las facturas electrónicas',
  `direccion` varchar(200) DEFAULT NULL,
  `municipio` varchar(5) DEFAULT NULL COMMENT 'Código DANE',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_codigo_por_clinica` (`clinica_id`,`codigo_minsalud`),
  CONSTRAINT `fk_eps_clinica` FOREIGN KEY (`clinica_id`) REFERENCES `clientes_clinicas` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `especialidades` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `estado` tinyint(1) DEFAULT 1,
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `clinica_id` (`clinica_id`),
  CONSTRAINT `especialidades_ibfk_1` FOREIGN KEY (`clinica_id`) REFERENCES `clientes_clinicas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `factura_detalles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `factura_id` int(11) NOT NULL,
  `servicio_id` int(11) NOT NULL,
  `cita_id` int(11) DEFAULT NULL,
  `num_autorizacion` varchar(30) DEFAULT NULL,
  `cantidad` int(11) NOT NULL DEFAULT 1,
  `valor_unitario` decimal(12,2) NOT NULL DEFAULT 0.00,
  `valor_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `fk_detalles_factura` (`factura_id`),
  KEY `fk_detalles_servicio` (`servicio_id`),
  KEY `fk_detalles_cita` (`cita_id`),
  CONSTRAINT `fk_detalles_cita` FOREIGN KEY (`cita_id`) REFERENCES `citas_medicas` (`id`),
  CONSTRAINT `fk_detalles_factura` FOREIGN KEY (`factura_id`) REFERENCES `facturas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_detalles_servicio` FOREIGN KEY (`servicio_id`) REFERENCES `servicios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `facturas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) DEFAULT NULL,
  `dian_resolucion_id` int(11) DEFAULT NULL,
  `paciente_id` int(11) NOT NULL,
  `contrato_id` int(11) DEFAULT NULL COMMENT 'NULL si es particular',
  `numero_factura` varchar(50) NOT NULL,
  `fecha_emision` datetime DEFAULT current_timestamp(),
  `subtotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `descuento` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `metodo_pago` varchar(50) DEFAULT 'EFECTIVO' COMMENT 'EFECTIVO, TARJETA, TRANSFERENCIA, CREDITO_EPS',
  `concepto_recaudo` varchar(2) NOT NULL DEFAULT '05',
  `valor_recaudo` decimal(12,2) NOT NULL DEFAULT 0.00,
  `num_doc_recaudo` varchar(30) DEFAULT NULL,
  `modalidad_pago` varchar(2) DEFAULT NULL,
  `cobertura_plan` varchar(2) DEFAULT NULL,
  `factura_sin_contrato` varchar(2) DEFAULT NULL,
  `estado` varchar(20) DEFAULT 'EMITIDA' COMMENT 'EMITIDA, ANULADA, PAGADA',
  `cufe` varchar(150) DEFAULT NULL,
  `estado_dian` varchar(20) NOT NULL DEFAULT 'pendiente',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_factura_clinica` (`clinica_id`,`numero_factura`),
  KEY `fk_facturas_paciente` (`paciente_id`),
  KEY `fk_facturas_contrato` (`contrato_id`),
  KEY `idx_facturas_dian_resolucion` (`dian_resolucion_id`),
  KEY `idx_centro` (`centro_id`),
  CONSTRAINT `fk_fact_centro` FOREIGN KEY (`centro_id`) REFERENCES `centros_medicos` (`id`),
  CONSTRAINT `fk_facturas_clinica` FOREIGN KEY (`clinica_id`) REFERENCES `clientes_clinicas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_facturas_contrato` FOREIGN KEY (`contrato_id`) REFERENCES `contratos` (`id`),
  CONSTRAINT `fk_facturas_dian_resoluciones` FOREIGN KEY (`dian_resolucion_id`) REFERENCES `dian_resoluciones` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_facturas_paciente` FOREIGN KEY (`paciente_id`) REFERENCES `usuarios_clinicas` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fe_archivos` (
  nit VARCHAR(15) NOT NULL,
  anio SMALLINT NOT NULL,
  ultimo INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (nit, anio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fe_configuracion` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) NOT NULL,
  `proveedor` varchar(30) NOT NULL DEFAULT 'ninguno',
  `ambiente` varchar(12) NOT NULL DEFAULT 'pruebas',
  `api_url` varchar(255) DEFAULT NULL,
  `usuario` varchar(150) DEFAULT NULL,
  `credencial_cifrada` text DEFAULT NULL,
  `test_set_id` varchar(100) DEFAULT NULL,
  `envio_automatico` tinyint(1) NOT NULL DEFAULT 1,
  `actualizado_por` int(11) DEFAULT NULL,
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `razon_social` varchar(200) DEFAULT NULL COMMENT 'Como aparece en el RUT',
  `tipo_persona` tinyint(4) NOT NULL DEFAULT 1 COMMENT '1 = jurídica, 2 = natural',
  `responsabilidades` varchar(60) NOT NULL DEFAULT 'R-99-PN' COMMENT 'Códigos DIAN separados por ;',
  `tributo` varchar(2) NOT NULL DEFAULT 'ZZ' COMMENT '01 IVA, 04 INC, ZA ambos, ZZ no aplica',
  `municipio` varchar(5) DEFAULT NULL COMMENT 'Código DANE',
  `software_id` varchar(64) DEFAULT NULL,
  `software_pin_cifrado` text DEFAULT NULL,
  `certificado_cifrado` mediumtext DEFAULT NULL COMMENT 'Certificado, llave y cadena, cifrados',
  `certificado_info` text DEFAULT NULL COMMENT 'JSON con titular, emisor, serie y vigencia',
  `certificado_vence` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fe_config_centro` (`centro_id`),
  CONSTRAINT `fk_fe_config_centro` FOREIGN KEY (`centro_id`) REFERENCES `centros_medicos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fe_documentos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) NOT NULL,
  `factura_id` int(11) NOT NULL,
  `nota_id` int(11) DEFAULT NULL,
  `tipo` varchar(15) NOT NULL,
  `numero` varchar(50) NOT NULL,
  `proveedor` varchar(30) NOT NULL,
  `ambiente` varchar(12) NOT NULL,
  `estado` varchar(15) NOT NULL DEFAULT 'pendiente',
  `cufe` varchar(150) DEFAULT NULL,
  `qr_url` varchar(400) DEFAULT NULL,
  `documento` longtext DEFAULT NULL,
  `respuesta` longtext DEFAULT NULL,
  `mensaje` varchar(1000) DEFAULT NULL,
  `intentos` int(11) NOT NULL DEFAULT 0,
  `usuario_id` int(11) DEFAULT NULL,
  `fecha_envio` datetime DEFAULT NULL,
  `fecha_respuesta` datetime DEFAULT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `xml` longtext DEFAULT NULL COMMENT 'XML firmado',
  `firmado_en` datetime DEFAULT NULL,
  `archivo` varchar(30) DEFAULT NULL COMMENT 'Nombre DIAN sin prefijo: NIT + 000 + año + consecutivo hexadecimal',
  `huella` char(64) DEFAULT NULL COMMENT 'Datos con que se firmó: si no cambian, se reenvía el mismo XML',
  `track_id` varchar(100) DEFAULT NULL COMMENT 'Número de atención del set de pruebas',
  `respuesta_xml` longtext DEFAULT NULL COMMENT 'ApplicationResponse: validación de la DIAN',
  `validado_en` datetime DEFAULT NULL,
  `correo_estado` varchar(12) DEFAULT NULL COMMENT 'enviado, fallido o sin_correo',
  `correo_para` varchar(150) DEFAULT NULL,
  `correo_en` datetime DEFAULT NULL,
  `correo_intentos` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_fe_doc` (`factura_id`,`nota_id`),
  KEY `idx_fe_estado` (`estado`),
  KEY `fk_fe_doc_nota` (`nota_id`),
  CONSTRAINT `fk_fe_doc_factura` FOREIGN KEY (`factura_id`) REFERENCES `facturas` (`id`),
  CONSTRAINT `fk_fe_doc_nota` FOREIGN KEY (`nota_id`) REFERENCES `notas_credito` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `formato_campos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `formato_id` int(11) NOT NULL,
  `etiqueta` varchar(150) NOT NULL,
  `tipo` enum('texto','parrafo','numero','fecha','si_no','lista') NOT NULL DEFAULT 'texto',
  `opciones` text DEFAULT NULL,
  `obligatorio` tinyint(1) NOT NULL DEFAULT 0,
  `orden` int(11) NOT NULL DEFAULT 0,
  `estado` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_formato` (`formato_id`),
  CONSTRAINT `fk_campo_formato` FOREIGN KEY (`formato_id`) REFERENCES `formatos_historia` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `formato_medicos` (
  `formato_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  PRIMARY KEY (`formato_id`,`usuario_id`),
  KEY `idx_usuario` (`usuario_id`),
  CONSTRAINT `fk_fm_formato` FOREIGN KEY (`formato_id`) REFERENCES `formatos_historia` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fm_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios_clinicas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `formatos_historia` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `secciones` text NOT NULL,
  `es_predeterminado` tinyint(1) NOT NULL DEFAULT 0,
  `estado` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_clinica` (`clinica_id`),
  CONSTRAINT `fk_formato_clinica` FOREIGN KEY (`clinica_id`) REFERENCES `clientes_clinicas` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `formula_detalles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `formula_id` int(11) NOT NULL,
  `medicamento_id` int(11) NOT NULL,
  `cantidad_solicitada` int(11) NOT NULL,
  `cantidad_despachada` int(11) DEFAULT 0,
  `dosificacion` text NOT NULL,
  `dosis` varchar(60) DEFAULT NULL,
  `via_administracion` varchar(40) DEFAULT NULL,
  `frecuencia` varchar(60) DEFAULT NULL,
  `duracion` varchar(60) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `formula_id` (`formula_id`),
  KEY `medicamento_id` (`medicamento_id`),
  CONSTRAINT `formula_detalles_ibfk_1` FOREIGN KEY (`formula_id`) REFERENCES `formulas_medicas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `formula_detalles_ibfk_2` FOREIGN KEY (`medicamento_id`) REFERENCES `medicamentos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `formulas_medicas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) DEFAULT NULL,
  `historia_clinica_id` int(11) DEFAULT NULL,
  `paciente_id` int(11) NOT NULL,
  `medico_id` int(11) NOT NULL,
  `diagnostico_cie10` varchar(10) DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `vigencia_dias` smallint(6) DEFAULT NULL,
  `estado` enum('PENDIENTE','DESPACHADA','PARCIAL') DEFAULT 'PENDIENTE',
  `entregado_por` int(11) DEFAULT NULL,
  `fecha_entrega` datetime DEFAULT NULL,
  `fecha_prescripcion` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `clinica_id` (`clinica_id`),
  KEY `paciente_id` (`paciente_id`),
  KEY `medico_id` (`medico_id`),
  KEY `fk_formulas_entregado_por` (`entregado_por`),
  KEY `idx_centro` (`centro_id`),
  KEY `idx_formula_historia` (`historia_clinica_id`),
  CONSTRAINT `fk_form_centro` FOREIGN KEY (`centro_id`) REFERENCES `centros_medicos` (`id`),
  CONSTRAINT `fk_formulas_entregado_por` FOREIGN KEY (`entregado_por`) REFERENCES `usuarios_clinicas` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `formulas_medicas_ibfk_1` FOREIGN KEY (`clinica_id`) REFERENCES `clientes_clinicas` (`id`),
  CONSTRAINT `formulas_medicas_ibfk_2` FOREIGN KEY (`paciente_id`) REFERENCES `pacientes_datos` (`id`),
  CONSTRAINT `formulas_medicas_ibfk_3` FOREIGN KEY (`medico_id`) REFERENCES `datos_medicos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `historia_campos_valores` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `historia_id` int(11) NOT NULL,
  `campo_id` int(11) DEFAULT NULL,
  `etiqueta` varchar(150) NOT NULL,
  `valor` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_historia` (`historia_id`),
  KEY `fk_hcv_campo` (`campo_id`),
  CONSTRAINT `fk_hcv_campo` FOREIGN KEY (`campo_id`) REFERENCES `formato_campos` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_hcv_historia` FOREIGN KEY (`historia_id`) REFERENCES `historias_clinicas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `historias_antecedentes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `historia_clinica_id` int(11) NOT NULL,
  `paciente_id` int(11) NOT NULL,
  `grupo` varchar(20) NOT NULL,
  `item` varchar(30) NOT NULL,
  `presente` char(2) DEFAULT NULL,
  `detalle` varchar(1000) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_antecedentes_historia` (`historia_clinica_id`),
  KEY `idx_antecedentes_paciente` (`paciente_id`,`grupo`,`item`),
  CONSTRAINT `fk_antecedentes_historia` FOREIGN KEY (`historia_clinica_id`) REFERENCES `historias_clinicas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `historias_clinicas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cita_id` int(11) NOT NULL,
  `paciente_id` int(11) NOT NULL,
  `medico_id` int(11) NOT NULL,
  `formato_id` int(11) DEFAULT NULL,
  `motivo_consulta` text NOT NULL,
  `enfermedad_actual` text DEFAULT NULL,
  `presion_arterial` varchar(20) DEFAULT NULL,
  `frecuencia_cardiaca` varchar(20) DEFAULT NULL,
  `temperatura` varchar(10) DEFAULT NULL,
  `saturacion_oxigeno` varchar(10) DEFAULT NULL,
  `peso` decimal(5,2) DEFAULT NULL,
  `estatura` decimal(3,2) DEFAULT NULL,
  `imc` decimal(4,2) DEFAULT NULL,
  `examen_physical` text DEFAULT NULL,
  `diagnostico_id` int(11) NOT NULL,
  `finalidad` varchar(2) DEFAULT NULL,
  `causa_atencion` varchar(2) DEFAULT NULL,
  `tipo_diagnostico` varchar(2) DEFAULT NULL,
  `diagnostico_rel1_id` int(11) DEFAULT NULL,
  `diagnostico_rel2_id` int(11) DEFAULT NULL,
  `diagnostico_rel3_id` int(11) DEFAULT NULL,
  `incapacidad` varchar(2) NOT NULL DEFAULT 'NO',
  `tratamiento` text DEFAULT NULL,
  `fecha_registro` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `cita_id` (`cita_id`),
  KEY `paciente_id` (`paciente_id`),
  KEY `medico_id` (`medico_id`),
  KEY `fk_hc_diagnostico` (`diagnostico_id`),
  KEY `idx_formato` (`formato_id`),
  CONSTRAINT `fk_hc_diagnostico` FOREIGN KEY (`diagnostico_id`) REFERENCES `diagnosticos` (`id`),
  CONSTRAINT `fk_hc_formato` FOREIGN KEY (`formato_id`) REFERENCES `formatos_historia` (`id`),
  CONSTRAINT `historias_clinicas_ibfk_1` FOREIGN KEY (`cita_id`) REFERENCES `citas_medicas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `historias_clinicas_ibfk_2` FOREIGN KEY (`paciente_id`) REFERENCES `usuarios_clinicas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `historias_clinicas_ibfk_3` FOREIGN KEY (`medico_id`) REFERENCES `usuarios_clinicas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `historias_odontogramas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `historia_clinica_id` int(11) NOT NULL,
  `numero_diente` int(11) NOT NULL,
  `cara_diente` varchar(10) NOT NULL,
  `estado_diente` varchar(50) NOT NULL,
  `observaciones` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `historia_clinica_id` (`historia_clinica_id`),
  CONSTRAINT `historias_odontogramas_ibfk_1` FOREIGN KEY (`historia_clinica_id`) REFERENCES `historias_clinicas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `historias_vision` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `historia_clinica_id` int(11) NOT NULL,
  `av_lejos_od` varchar(20) DEFAULT NULL,
  `av_lejos_oi` varchar(20) DEFAULT NULL,
  `av_cerca_od` varchar(20) DEFAULT NULL,
  `av_cerca_oi` varchar(20) DEFAULT NULL,
  `ref_esfera_od` varchar(10) DEFAULT NULL,
  `ref_cilindro_od` varchar(10) DEFAULT NULL,
  `ref_eje_od` varchar(10) DEFAULT NULL,
  `ref_adicion_od` varchar(10) DEFAULT NULL,
  `ref_esfera_oi` varchar(10) DEFAULT NULL,
  `ref_cilindro_oi` varchar(10) DEFAULT NULL,
  `ref_eje_oi` varchar(10) DEFAULT NULL,
  `ref_adicion_oi` varchar(10) DEFAULT NULL,
  `presion_intraocular_od` varchar(20) DEFAULT NULL,
  `presion_intraocular_oi` varchar(20) DEFAULT NULL,
  `examen_lente_hendidura` text DEFAULT NULL,
  `examen_fondo_ojo` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `historia_clinica_id` (`historia_clinica_id`),
  CONSTRAINT `historias_vision_ibfk_1` FOREIGN KEY (`historia_clinica_id`) REFERENCES `historias_clinicas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventario_movimientos` (
  `id_movimiento` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) DEFAULT NULL,
  `articulo_id` int(11) NOT NULL,
  `tipo_movimiento` enum('ENTRADA','SALIDA') NOT NULL,
  `cantidad` int(11) NOT NULL,
  `motivo` varchar(255) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `fecha_movimiento` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_movimiento`),
  KEY `articulo_id` (`articulo_id`),
  KEY `idx_movimientos_clinica` (`clinica_id`,`articulo_id`),
  KEY `idx_centro` (`centro_id`),
  CONSTRAINT `fk_movi_centro` FOREIGN KEY (`centro_id`) REFERENCES `centros_medicos` (`id`),
  CONSTRAINT `inventario_movimientos_ibfk_1` FOREIGN KEY (`articulo_id`) REFERENCES `articulos_inventario` (`id_articulo`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `login_intentos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) DEFAULT NULL,
  `usuario_ingresado` varchar(150) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `exitoso` tinyint(1) NOT NULL DEFAULT 0,
  `motivo` varchar(50) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ip_fecha` (`ip`,`fecha`),
  KEY `idx_usuario_fecha` (`usuario_id`,`fecha`),
  CONSTRAINT `fk_login_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios_clinicas` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `login_intentos_admin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(100) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `exitoso` tinyint(1) NOT NULL DEFAULT 0,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_email_fecha` (`email`,`fecha`),
  KEY `idx_ip_fecha` (`ip`,`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `manual_tarifas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `manual_id` int(11) NOT NULL,
  `servicio_id` int(11) NOT NULL,
  `valor` decimal(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_servicio_por_manual` (`manual_id`,`servicio_id`),
  KEY `fk_tarifas_servicio` (`servicio_id`),
  CONSTRAINT `fk_tarifas_manual` FOREIGN KEY (`manual_id`) REFERENCES `manuales` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tarifas_servicio` FOREIGN KEY (`servicio_id`) REFERENCES `servicios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `manuales` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `nombre_manual` varchar(150) NOT NULL,
  `tipo_base` varchar(50) DEFAULT 'PROPIO' COMMENT 'SOAT, ISS, PROPIO',
  `año_vigencia` int(11) NOT NULL,
  `estado` tinyint(1) DEFAULT 1 COMMENT '1: Activo, 0: Inactivo',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_manuales_clinica` (`clinica_id`),
  CONSTRAINT `fk_manuales_clinica` FOREIGN KEY (`clinica_id`) REFERENCES `clientes_clinicas` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `medicamento_lotes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) DEFAULT NULL,
  `medicamento_id` int(11) NOT NULL,
  `numero_lote` varchar(50) NOT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `cantidad_inicial` int(11) NOT NULL DEFAULT 0,
  `cantidad_disponible` int(11) NOT NULL DEFAULT 0,
  `costo_unitario` decimal(12,2) NOT NULL DEFAULT 0.00,
  `proveedor` varchar(150) DEFAULT NULL,
  `observacion` varchar(255) DEFAULT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `fecha_ingreso` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_lote_medicamento` (`medicamento_id`,`fecha_vencimiento`),
  KEY `idx_lote_vence` (`centro_id`,`fecha_vencimiento`),
  CONSTRAINT `fk_lote_medicamento` FOREIGN KEY (`medicamento_id`) REFERENCES `medicamentos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `medicamento_movimientos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) DEFAULT NULL,
  `medicamento_id` int(11) NOT NULL,
  `lote_id` int(11) DEFAULT NULL,
  `tipo` varchar(20) NOT NULL,
  `entrada` int(11) NOT NULL DEFAULT 0,
  `salida` int(11) NOT NULL DEFAULT 0,
  `saldo` int(11) NOT NULL DEFAULT 0,
  `saldo_lote` int(11) NOT NULL DEFAULT 0,
  `costo_unitario` decimal(12,2) NOT NULL DEFAULT 0.00,
  `documento` varchar(80) DEFAULT NULL,
  `formula_id` int(11) DEFAULT NULL,
  `observacion` varchar(255) DEFAULT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mov_medicamento` (`medicamento_id`,`fecha`),
  KEY `idx_mov_formula` (`formula_id`),
  KEY `fk_mov_lote` (`lote_id`),
  CONSTRAINT `fk_mov_lote` FOREIGN KEY (`lote_id`) REFERENCES `medicamento_lotes` (`id`),
  CONSTRAINT `fk_mov_medicamento` FOREIGN KEY (`medicamento_id`) REFERENCES `medicamentos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `medicamentos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) DEFAULT NULL,
  `nombre_generico` varchar(150) NOT NULL,
  `nombre_comercial` varchar(150) DEFAULT NULL,
  `presentacion` varchar(100) NOT NULL,
  `stock_actual` int(11) DEFAULT 0,
  `stock_minimo` int(11) DEFAULT 10,
  `codigo_barras` varchar(50) DEFAULT NULL,
  `codigo_cum` varchar(30) DEFAULT NULL,
  `registro_invima` varchar(50) DEFAULT NULL,
  `estado` enum('activo','inactivo') DEFAULT 'activo',
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `clinica_id` (`clinica_id`),
  KEY `idx_centro` (`centro_id`),
  CONSTRAINT `fk_medi_centro` FOREIGN KEY (`centro_id`) REFERENCES `centros_medicos` (`id`),
  CONSTRAINT `medicamentos_ibfk_1` FOREIGN KEY (`clinica_id`) REFERENCES `clientes_clinicas` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `medico_especialidad` (
  `usuario_id` int(11) NOT NULL,
  `especialidad_id` int(11) NOT NULL,
  PRIMARY KEY (`usuario_id`,`especialidad_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notas_credito` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) NOT NULL,
  `factura_id` int(11) NOT NULL,
  `glosa_id` int(11) DEFAULT NULL,
  `numero_nota` varchar(50) NOT NULL,
  `consecutivo` int(11) NOT NULL,
  `concepto` tinyint(1) NOT NULL,
  `tipo` enum('total','parcial') NOT NULL,
  `motivo` varchar(500) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `usuario_id` int(11) DEFAULT NULL,
  `fecha_emision` datetime NOT NULL DEFAULT current_timestamp(),
  `estado` varchar(20) NOT NULL DEFAULT 'EMITIDA',
  `cufe` varchar(150) DEFAULT NULL,
  `estado_dian` varchar(20) NOT NULL DEFAULT 'pendiente',
  PRIMARY KEY (`id`),
  KEY `idx_nota_glosa` (`glosa_id`),
  UNIQUE KEY `uq_nota_sede` (`centro_id`,`numero_nota`),
  KEY `idx_factura` (`factura_id`),
  CONSTRAINT `fk_nc_centro` FOREIGN KEY (`centro_id`) REFERENCES `centros_medicos` (`id`),
  CONSTRAINT `fk_nc_factura` FOREIGN KEY (`factura_id`) REFERENCES `facturas` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notas_credito_detalles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nota_id` int(11) NOT NULL,
  `factura_detalle_id` int(11) NOT NULL,
  `servicio_id` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL DEFAULT 0,
  `valor_unitario` decimal(12,2) NOT NULL DEFAULT 0.00,
  `valor_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_nota` (`nota_id`),
  KEY `idx_detalle` (`factura_detalle_id`),
  CONSTRAINT `fk_ncd_detalle` FOREIGN KEY (`factura_detalle_id`) REFERENCES `factura_detalles` (`id`),
  CONSTRAINT `fk_ncd_nota` FOREIGN KEY (`nota_id`) REFERENCES `notas_credito` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `orden_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `orden_id` int(11) NOT NULL,
  `codigo_cups` varchar(10) DEFAULT NULL,
  `descripcion` varchar(300) NOT NULL,
  `cantidad` smallint(6) NOT NULL DEFAULT 1,
  `observacion` varchar(300) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_item_orden` (`orden_id`),
  CONSTRAINT `fk_item_orden` FOREIGN KEY (`orden_id`) REFERENCES `ordenes_medicas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ordenes_medicas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) DEFAULT NULL,
  `historia_clinica_id` int(11) DEFAULT NULL,
  `paciente_id` int(11) NOT NULL,
  `medico_id` int(11) NOT NULL,
  `tipo` enum('ORDEN','REMISION') NOT NULL,
  `categoria` varchar(20) NOT NULL,
  `servicio_destino` varchar(150) DEFAULT NULL,
  `prioridad` enum('PRIORITARIA','NO PRIORITARIA') DEFAULT NULL,
  `motivo` text DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `fecha_registro` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_orden_historia` (`historia_clinica_id`),
  KEY `idx_orden_paciente` (`paciente_id`),
  KEY `idx_orden_clinica` (`clinica_id`,`fecha_registro`),
  CONSTRAINT `fk_orden_historia` FOREIGN KEY (`historia_clinica_id`) REFERENCES `historias_clinicas` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pacientes_adjuntos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `paciente_id` int(11) NOT NULL,
  `medico_id` int(11) NOT NULL,
  `historia_id` int(11) DEFAULT NULL,
  `nombre_personalizado` varchar(150) NOT NULL,
  `tipo_archivo` varchar(50) NOT NULL,
  `ruta_archivo` varchar(255) NOT NULL,
  `fecha_registro` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `paciente_id` (`paciente_id`),
  KEY `historia_id` (`historia_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pacientes_datos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `fecha_nacimiento` date NOT NULL,
  `genero` enum('Masculino','Femenino','Otro') NOT NULL,
  `tipo_sangre` enum('A+','A-','B+','B-','AB+','AB-','O+','O-') DEFAULT NULL,
  `documento_identidad` varchar(20) NOT NULL,
  `tipo_documento` varchar(2) NOT NULL DEFAULT 'CC',
  `tipo_usuario` varchar(2) DEFAULT NULL,
  `telefono_contacto` varchar(20) DEFAULT NULL,
  `direccion` text DEFAULT NULL,
  `pais_residencia` varchar(3) NOT NULL DEFAULT '170',
  `municipio_residencia` varchar(5) DEFAULT NULL,
  `zona_residencia` varchar(2) DEFAULT NULL,
  `pais_origen` varchar(3) NOT NULL DEFAULT '170',
  `eps_id` int(11) DEFAULT NULL,
  `contacto_emergencia_nombre` varchar(100) DEFAULT NULL,
  `contacto_emergencia_telefono` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `documento_identidad` (`documento_identidad`),
  KEY `usuario_id` (`usuario_id`),
  CONSTRAINT `pacientes_datos_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios_clinicas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `perfiles_usuarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `tipo_documento` enum('CC','TI','CE','Pasaporte') NOT NULL,
  `documento_identidad` varchar(20) NOT NULL,
  `telefono` varchar(20) DEFAULT NULL,
  `direccion` text DEFAULT NULL,
  `cargo` varchar(100) DEFAULT NULL,
  `fecha_nacimiento` date DEFAULT NULL,
  `genero` enum('Masculino','Femenino','Otro') DEFAULT NULL,
  `especialidad_id` int(11) DEFAULT NULL,
  `registro_medico` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `documento_identidad` (`documento_identidad`),
  KEY `usuario_id` (`usuario_id`),
  CONSTRAINT `perfiles_usuarios_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios_clinicas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permisos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `slug` varchar(100) NOT NULL,
  `descripcion` varchar(255) NOT NULL,
  `categoria` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `planes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `codigo` varchar(20) NOT NULL,
  `nombre` varchar(50) NOT NULL,
  `precio_mensual` decimal(12,2) NOT NULL DEFAULT 0.00,
  `max_medicos` int(11) DEFAULT NULL,
  `max_usuarios` int(11) DEFAULT NULL,
  `orden` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `recuperacion_password` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) DEFAULT NULL,
  `email` varchar(100) NOT NULL,
  `token_hash` char(64) DEFAULT NULL,
  `ip` varchar(45) NOT NULL,
  `expira` datetime DEFAULT NULL,
  `usado` tinyint(1) NOT NULL DEFAULT 0,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `idx_email_fecha` (`email`,`fecha`),
  KEY `idx_ip_fecha` (`ip`,`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `rips_catalogos` (
  `tabla` varchar(50) NOT NULL,
  `codigo` varchar(20) NOT NULL,
  `nombre` varchar(255) NOT NULL,
  `extra` varchar(100) DEFAULT NULL,
  `habilitado` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`tabla`,`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `rips_generados` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `centro_id` int(11) NOT NULL,
  `factura_id` int(11) NOT NULL,
  `nota_id` int(11) DEFAULT NULL,
  `numero_documento` varchar(50) NOT NULL,
  `contenido` longtext NOT NULL,
  `hash_sha256` char(64) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  `cuv` varchar(120) DEFAULT NULL,
  `estado_muv` varchar(20) NOT NULL DEFAULT 'pendiente',
  PRIMARY KEY (`id`),
  KEY `idx_rips_factura` (`factura_id`),
  KEY `idx_rips_nota` (`nota_id`),
  CONSTRAINT `fk_rips_factura` FOREIGN KEY (`factura_id`) REFERENCES `facturas` (`id`),
  CONSTRAINT `fk_rips_nota` FOREIGN KEY (`nota_id`) REFERENCES `notas_credito` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `rol_permisos` (
  `rol_id` int(11) NOT NULL,
  `permiso_id` int(11) NOT NULL,
  PRIMARY KEY (`rol_id`,`permiso_id`),
  KEY `permiso_id` (`permiso_id`),
  CONSTRAINT `rol_permisos_ibfk_1` FOREIGN KEY (`rol_id`) REFERENCES `roles_clinicas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `rol_permisos_ibfk_2` FOREIGN KEY (`permiso_id`) REFERENCES `permisos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles_clinicas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre_rol` varchar(50) NOT NULL,
  `descripcion` varchar(100) DEFAULT NULL,
  `clinica_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_rol_clinica` (`clinica_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE cajas (
  id INT NOT NULL AUTO_INCREMENT,
  clinica_id INT NOT NULL,
  centro_id INT NOT NULL,
  usuario_id INT NOT NULL,
  abierta TINYINT(1) NULL DEFAULT 1,
  fecha_apertura DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  base DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  fecha_cierre DATETIME NULL,
  cerrada_por INT NULL,
  esperado_efectivo DECIMAL(12,2) NULL,
  esperado_tarjeta DECIMAL(12,2) NULL,
  esperado_transferencia DECIMAL(12,2) NULL,
  contado_efectivo DECIMAL(12,2) NULL,
  contado_tarjeta DECIMAL(12,2) NULL,
  contado_transferencia DECIMAL(12,2) NULL,
  observaciones VARCHAR(500) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_caja_abierta (usuario_id, centro_id, abierta),
  KEY idx_caja_lista (clinica_id, centro_id, fecha_apertura),
  CONSTRAINT fk_caja_clinica FOREIGN KEY (clinica_id) REFERENCES clientes_clinicas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE caja_movimientos (
  id INT NOT NULL AUTO_INCREMENT,
  caja_id INT NOT NULL,
  tipo ENUM('cobro','devolucion','entrada','salida') NOT NULL,
  medio ENUM('EFECTIVO','TARJETA','TRANSFERENCIA') NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  factura_id INT NULL,
  nota_id INT NULL,
  concepto VARCHAR(200) NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cajamov_caja (caja_id),
  KEY idx_cajamov_factura (factura_id),
  CONSTRAINT fk_cajamov_caja FOREIGN KEY (caja_id) REFERENCES cajas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE citas_cambios (
  id INT NOT NULL AUTO_INCREMENT,
  cita_id INT NOT NULL,
  tipo ENUM('cancelada','reprogramada') NOT NULL,
  solicitado_por ENUM('paciente','clinica') NOT NULL,
  motivo VARCHAR(300) NOT NULL,
  fecha_anterior DATE NOT NULL,
  hora_anterior TIME NOT NULL,
  medico_anterior INT NOT NULL,
  fecha_nueva DATE NULL,
  hora_nueva TIME NULL,
  medico_nuevo INT NULL,
  usuario_id INT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_citacambio_cita (cita_id),
  CONSTRAINT fk_citacambio_cita FOREIGN KEY (cita_id) REFERENCES citas_medicas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE avisos_cita (
  id INT NOT NULL AUTO_INCREMENT,
  cita_id INT NOT NULL,
  tipo ENUM('agendada','reprogramada','cancelada','recordatorio') NOT NULL,
  email VARCHAR(100) NOT NULL,
  fecha_cita DATE NOT NULL,
  hora TIME NOT NULL,
  estado ENUM('pendiente','enviado','fallido') NOT NULL DEFAULT 'pendiente',
  intentos TINYINT NOT NULL DEFAULT 0,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  enviado DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_avisocita_cita (cita_id),
  KEY idx_avisocita_estado (estado, creado),
  CONSTRAINT fk_avisocita_cita FOREIGN KEY (cita_id) REFERENCES citas_medicas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE radicaciones (
  id INT NOT NULL AUTO_INCREMENT,
  clinica_id INT NOT NULL,
  centro_id INT NOT NULL,
  eps_id INT NOT NULL,
  consecutivo INT NOT NULL,
  estado ENUM('preparada','radicada','anulada') NOT NULL DEFAULT 'preparada',
  numero_radicado VARCHAR(60) NULL,
  fecha_radicacion DATE NULL,
  observaciones VARCHAR(500) NULL,
  usuario_id INT NOT NULL,
  creada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_radicacion (centro_id, consecutivo),
  KEY idx_radicacion_eps (clinica_id, eps_id),
  CONSTRAINT fk_radicacion_centro FOREIGN KEY (centro_id) REFERENCES centros_medicos (id),
  CONSTRAINT fk_radicacion_eps FOREIGN KEY (eps_id) REFERENCES eps (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE radicacion_facturas (
  id INT NOT NULL AUTO_INCREMENT,
  radicacion_id INT NOT NULL,
  factura_id INT NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  activa TINYINT(1) NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_factura_radicada (factura_id, activa),
  KEY idx_radfac_radicacion (radicacion_id),
  CONSTRAINT fk_radfac_radicacion FOREIGN KEY (radicacion_id) REFERENCES radicaciones (id) ON DELETE CASCADE,
  CONSTRAINT fk_radfac_factura FOREIGN KEY (factura_id) REFERENCES facturas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE glosas (
  id INT NOT NULL AUTO_INCREMENT,
  clinica_id INT NOT NULL,
  factura_id INT NOT NULL,
  radicacion_id INT NOT NULL,
  tipo ENUM('devolucion','glosa') NOT NULL,
  numero_registro VARCHAR(60) NULL,
  fecha_recepcion DATE NOT NULL,
  estado ENUM('pendiente','respondida','ratificada','cerrada','anulada') NOT NULL DEFAULT 'pendiente',
  fecha_respuesta DATE NULL,
  fecha_decision DATE NULL,
  fecha_conciliacion DATE NULL,
  acta_conciliacion VARCHAR(500) NULL,
  usuario_id INT NOT NULL,
  creada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_glosa_factura (factura_id),
  KEY idx_glosa_lista (clinica_id, estado),
  CONSTRAINT fk_glosa_factura FOREIGN KEY (factura_id) REFERENCES facturas (id),
  CONSTRAINT fk_glosa_radicacion FOREIGN KEY (radicacion_id) REFERENCES radicaciones (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE glosa_items (
  id INT NOT NULL AUTO_INCREMENT,
  glosa_id INT NOT NULL,
  factura_detalle_id INT NULL,
  codigo CHAR(6) NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  detalle VARCHAR(1000) NULL,
  codigo_respuesta CHAR(6) NULL,
  valor_aceptado DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  justificacion VARCHAR(2000) NULL,
  valor_levantado DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  valor_conciliado DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Lo que la clínica acepta en la conciliación',
  PRIMARY KEY (id),
  KEY idx_glosaitem_glosa (glosa_id),
  CONSTRAINT fk_glosaitem_glosa FOREIGN KEY (glosa_id) REFERENCES glosas (id) ON DELETE CASCADE,
  CONSTRAINT fk_glosaitem_detalle FOREIGN KEY (factura_detalle_id) REFERENCES factura_detalles (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE pagos_eps (
  id INT NOT NULL AUTO_INCREMENT,
  clinica_id INT NOT NULL,
  centro_id INT NULL COMMENT 'NULL: pago de varias sedes',
  eps_id INT NOT NULL,
  fecha DATE NOT NULL,
  valor DECIMAL(14,2) NOT NULL COMMENT 'Lo que entró al banco',
  retenciones DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  referencia VARCHAR(80) NOT NULL,
  observaciones VARCHAR(500) NULL,
  anulado TINYINT(1) NOT NULL DEFAULT 0,
  motivo_anulacion VARCHAR(500) NULL,
  usuario_id INT NOT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pagoeps_lista (clinica_id, eps_id, fecha),
  CONSTRAINT fk_pagoeps_eps FOREIGN KEY (eps_id) REFERENCES eps (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE pagos_eps_facturas (
  id INT NOT NULL AUTO_INCREMENT,
  pago_id INT NOT NULL,
  factura_id INT NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_pagofac_pago (pago_id),
  KEY idx_pagofac_factura (factura_id),
  CONSTRAINT fk_pagofac_pago FOREIGN KEY (pago_id) REFERENCES pagos_eps (id) ON DELETE CASCADE,
  CONSTRAINT fk_pagofac_factura FOREIGN KEY (factura_id) REFERENCES facturas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS consentimiento_plantillas (
  id INT NOT NULL AUTO_INCREMENT,
  clinica_id INT NOT NULL,
  nombre VARCHAR(150) NOT NULL,
  contenido TEXT NOT NULL,
  estado TINYINT(1) NOT NULL DEFAULT 1,
  actualizada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_plantilla_nombre (clinica_id, nombre),
  CONSTRAINT fk_plantilla_clinica FOREIGN KEY (clinica_id) REFERENCES clientes_clinicas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS consentimientos (
  id INT NOT NULL AUTO_INCREMENT,
  clinica_id INT NOT NULL,
  centro_id INT NOT NULL,
  paciente_id INT NOT NULL,
  medico_id INT NOT NULL,
  cita_id INT NULL,
  titulo VARCHAR(200) NOT NULL,
  contenido MEDIUMTEXT NOT NULL,
  estado ENUM('pendiente','firmado','rechazado','revocado','anulado') NOT NULL DEFAULT 'pendiente',
  motivo_cierre VARCHAR(500) NULL COMMENT 'Motivo de la revocatoria o de la anulación',
  fecha_cierre DATETIME NULL,
  token_hash CHAR(64) NULL,
  token_canal ENUM('pantalla','enlace') NULL,
  token_expira DATETIME NULL,
  token_intentos TINYINT NOT NULL DEFAULT 0,
  creado_por INT NOT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_consentimiento_token (token_hash),
  KEY idx_consentimiento_lista (clinica_id, centro_id, estado),
  KEY idx_consentimiento_paciente (paciente_id),
  CONSTRAINT fk_consentimiento_centro FOREIGN KEY (centro_id) REFERENCES centros_medicos (id),
  CONSTRAINT fk_consentimiento_paciente FOREIGN KEY (paciente_id) REFERENCES usuarios_clinicas (id),
  CONSTRAINT fk_consentimiento_medico FOREIGN KEY (medico_id) REFERENCES usuarios_clinicas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS consentimiento_firmas (
  id INT NOT NULL AUTO_INCREMENT,
  consentimiento_id INT NOT NULL,
  parte ENUM('paciente','profesional') NOT NULL,
  decision ENUM('acepta','rechaza') NOT NULL DEFAULT 'acepta',
  firmante_nombre VARCHAR(150) NOT NULL,
  firmante_documento VARCHAR(40) NOT NULL,
  representa VARCHAR(250) NULL COMMENT 'Parentesco y motivo, si firma un representante',
  motivo VARCHAR(500) NULL COMMENT 'Por qué no acepta',
  canal ENUM('pantalla','enlace','sistema') NOT NULL,
  firma MEDIUMTEXT NOT NULL COMMENT 'PNG en base64',
  fecha DATETIME NOT NULL,
  ip VARCHAR(45) NOT NULL,
  navegador VARCHAR(255) NOT NULL,
  huella CHAR(64) NOT NULL COMMENT 'SHA-256 del documento, la firma y estos datos',
  PRIMARY KEY (id),
  UNIQUE KEY uq_firma_parte (consentimiento_id, parte),
  CONSTRAINT fk_firma_consentimiento FOREIGN KEY (consentimiento_id) REFERENCES consentimientos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS consentimiento_envios (
  id INT NOT NULL AUTO_INCREMENT,
  consentimiento_id INT NOT NULL,
  medio ENUM('correo','whatsapp') NOT NULL,
  destino VARCHAR(150) NOT NULL,
  usuario_id INT NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_envio_consentimiento (consentimiento_id),
  CONSTRAINT fk_envio_consentimiento FOREIGN KEY (consentimiento_id) REFERENCES consentimientos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER IF NOT EXISTS trg_firmas_no_update BEFORE UPDATE ON consentimiento_firmas
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las firmas no se pueden modificar';

CREATE TRIGGER IF NOT EXISTS trg_firmas_no_delete BEFORE DELETE ON consentimiento_firmas
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las firmas no se pueden borrar';

CREATE TABLE clinica_roles (
  clinica_id INT NOT NULL,
  rol_id INT NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (clinica_id, rol_id),
  CONSTRAINT fk_clinrol_clinica FOREIGN KEY (clinica_id) REFERENCES clientes_clinicas (id) ON DELETE CASCADE,
  CONSTRAINT fk_clinrol_rol FOREIGN KEY (rol_id) REFERENCES roles_clinicas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE clinica_rol_permisos (
  clinica_id INT NOT NULL,
  rol_id INT NOT NULL,
  permiso_id INT NOT NULL,
  PRIMARY KEY (clinica_id, rol_id, permiso_id),
  CONSTRAINT fk_clinrolperm_rol FOREIGN KEY (clinica_id, rol_id) REFERENCES clinica_roles (clinica_id, rol_id) ON DELETE CASCADE,
  CONSTRAINT fk_clinrolperm_permiso FOREIGN KEY (permiso_id) REFERENCES permisos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `servicios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `codigo_cups` varchar(20) NOT NULL,
  `nombre_servicio` varchar(255) NOT NULL,
  `tipo_rips` varchar(15) NOT NULL DEFAULT 'consulta',
  `grupo_servicios` varchar(2) NOT NULL DEFAULT '01',
  `cod_servicio` varchar(4) DEFAULT NULL,
  `modalidad` varchar(2) NOT NULL DEFAULT '01',
  `via_ingreso` varchar(2) NOT NULL DEFAULT '02',
  `tipo_os` varchar(2) DEFAULT NULL,
  `precio_base` decimal(12,2) NOT NULL DEFAULT 0.00,
  `estado` tinyint(1) DEFAULT 1 COMMENT '1: Activo, 0: Inactivo',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_cups_por_clinica` (`clinica_id`,`codigo_cups`),
  CONSTRAINT `fk_servicios_clinica` FOREIGN KEY (`clinica_id`) REFERENCES `clientes_clinicas` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `usuarios_admin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `rol` enum('superadmin','admin') DEFAULT 'admin',
  `estado` tinyint(4) DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `usuarios_clinicas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clinica_id` int(11) NOT NULL,
  `rol_id` int(11) NOT NULL,
  `medico_asistido_id` int(11) DEFAULT NULL,
  `nombre` varchar(150) NOT NULL,
  `usuario` varchar(50) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `remember_token` varchar(255) DEFAULT NULL,
  `token_recuperacion` varchar(255) DEFAULT NULL,
  `expira_recuperacion` datetime DEFAULT NULL,
  `intentos_fallidos` int(11) NOT NULL DEFAULT 0,
  `bloqueado_hasta` datetime DEFAULT NULL,
  `estado` int(11) DEFAULT 1,
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `clinica_id` (`clinica_id`),
  KEY `rol_id` (`rol_id`),
  KEY `idx_medico_asistido` (`medico_asistido_id`),
  CONSTRAINT `usuarios_clinicas_ibfk_1` FOREIGN KEY (`clinica_id`) REFERENCES `clientes_clinicas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `usuarios_clinicas_ibfk_2` FOREIGN KEY (`rol_id`) REFERENCES `roles_clinicas` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

