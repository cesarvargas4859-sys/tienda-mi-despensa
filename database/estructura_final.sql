-- =============================================================================
-- ESTRUCTURA FINAL DE LA BASE DE DATOS (Sistema de Tienda - Etapas 1 y 2)
-- Motor: MariaDB 10.4+ / MySQL 8.0+ (InnoDB, utf8mb4)
-- =============================================================================

SET NAMES utf8mb4;

-- 1. Catálogo de roles del sistema
CREATE TABLE IF NOT EXISTS `roles` (
    `id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(30) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_roles_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. Tabla unificada de usuarios (Administradores, Empleados y Clientes)
CREATE TABLE IF NOT EXISTS `usuarios` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `usuario` VARCHAR(50) NOT NULL,
    `nombre` VARCHAR(80) NOT NULL,
    `clave_hash` VARCHAR(255) NOT NULL,
    `correo` VARCHAR(150) NOT NULL,
    `telefono` VARCHAR(20) DEFAULT NULL,
    `sexo` ENUM('Femenino', 'Masculino', 'Otro') DEFAULT NULL,
    `rol_id` TINYINT UNSIGNED NOT NULL,
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_usuarios_usuario` (`usuario`),
    UNIQUE KEY `uk_usuarios_correo` (`correo`),
    KEY `idx_usuarios_rol_activo` (`rol_id`, `activo`),
    CONSTRAINT `fk_usuarios_rol`
        FOREIGN KEY (`rol_id`) REFERENCES `roles` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `chk_usuarios_activo` CHECK (`activo` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. Tabla de productos
CREATE TABLE IF NOT EXISTS `productos` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `cod_barras` VARCHAR(50) NOT NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `cantidad` INT UNSIGNED NOT NULL DEFAULT 0,
    `proveedores` VARCHAR(150) DEFAULT NULL,
    `especificaciones` TEXT DEFAULT NULL,
    `fecha_caducidad` DATE DEFAULT NULL,
    `costo_compra` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
    `costo_venta` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
    `garantia_dias` INT UNSIGNED NOT NULL DEFAULT 30,
    `garantia_condiciones` VARCHAR(255) NOT NULL DEFAULT 'Cobertura contra defectos de fabricación o empaque de origen presentando ticket.',
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_productos_cod_barras` (`cod_barras`),
    KEY `idx_productos_nombre` (`nombre`),
    KEY `idx_productos_activo` (`activo`),
    CONSTRAINT `chk_productos_cantidad` CHECK (`cantidad` >= 0),
    CONSTRAINT `chk_productos_costos` CHECK (`costo_compra` >= 0 AND `costo_venta` >= 0),
    CONSTRAINT `chk_productos_activo` CHECK (`activo` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 4. Tabla compartida de operaciones (Ventas en mostrador y Compras de clientes)
CREATE TABLE IF NOT EXISTS `operaciones` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `folio` VARCHAR(30) NOT NULL,
    `tipo` ENUM('Venta', 'Compra') NOT NULL,
    `cliente_id` INT UNSIGNED DEFAULT NULL,
    `empleado_id` INT UNSIGNED DEFAULT NULL,
    `subtotal_productos` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
    `recargo_porcentaje` DECIMAL(5,2) UNSIGNED NOT NULL DEFAULT 0.00,
    `recargo_importe` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
    `total` DECIMAL(10,2) UNSIGNED NOT NULL,
    `metodo_pago` ENUM('Efectivo', 'Tarjeta', 'Transferencia bancaria') NOT NULL,
    `estado_pago` ENUM('Pagado', 'Pendiente', 'Pendiente de pago', 'En revisión', 'Rechazado', 'Confirmado') NOT NULL DEFAULT 'Pagado',
    `inventario_descontado` TINYINT(1) NOT NULL DEFAULT 1,
    `monto_recibido` DECIMAL(10,2) UNSIGNED DEFAULT NULL,
    `cambio` DECIMAL(10,2) UNSIGNED DEFAULT NULL,
    `tarjeta_banco` VARCHAR(40) DEFAULT NULL,
    `tarjeta_marca` VARCHAR(30) DEFAULT NULL,
    `tarjeta_ultimos4` CHAR(4) DEFAULT NULL,
    `referencia_pago` VARCHAR(60) DEFAULT NULL,
    `token_idempotencia` VARCHAR(64) DEFAULT NULL,
    `creado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `pagado_en` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_operaciones_folio` (`folio`),
    UNIQUE KEY `uk_operaciones_token` (`token_idempotencia`),
    KEY `idx_operaciones_cliente` (`cliente_id`, `creado_en`),
    KEY `idx_operaciones_empleado` (`empleado_id`, `creado_en`),
    KEY `idx_operaciones_estado` (`estado_pago`, `creado_en`),
    CONSTRAINT `fk_operaciones_cliente`
        FOREIGN KEY (`cliente_id`) REFERENCES `usuarios` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `fk_operaciones_empleado`
        FOREIGN KEY (`empleado_id`) REFERENCES `usuarios` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `chk_operaciones_total` CHECK (`total` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 5. Detalle de productos por operación
CREATE TABLE IF NOT EXISTS `operacion_detalles` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `operacion_id` INT UNSIGNED NOT NULL,
    `producto_id` INT UNSIGNED NOT NULL,
    `nombre_producto` VARCHAR(150) NOT NULL,
    `cantidad` INT UNSIGNED NOT NULL,
    `precio_unitario` DECIMAL(10,2) UNSIGNED NOT NULL,
    `subtotal` DECIMAL(10,2) UNSIGNED NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_detalles_operacion` (`operacion_id`),
    KEY `idx_detalles_producto` (`producto_id`),
    CONSTRAINT `fk_detalles_operacion`
        FOREIGN KEY (`operacion_id`) REFERENCES `operaciones` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_detalles_producto`
        FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `chk_detalles_cantidad` CHECK (`cantidad` > 0),
    CONSTRAINT `chk_detalles_importes` CHECK (`precio_unitario` >= 0 AND `subtotal` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 6. Tabla de devoluciones vinculadas al detalle de venta
CREATE TABLE IF NOT EXISTS `devolucion` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `folio_devolucion` VARCHAR(30) NOT NULL,
    `operacion_id` INT UNSIGNED NOT NULL,
    `operacion_detalle_id` INT UNSIGNED NOT NULL,
    `producto_id` INT UNSIGNED NOT NULL,
    `cantidad` INT UNSIGNED NOT NULL,
    `precio_unitario` DECIMAL(10,2) UNSIGNED NOT NULL,
    `importe_devuelto` DECIMAL(10,2) UNSIGNED NOT NULL,
    `motivo` VARCHAR(255) NOT NULL,
    `estado` ENUM('Pendiente', 'En revisión', 'Aprobada', 'Rechazada', 'Completada') NOT NULL DEFAULT 'Pendiente',
    `motivo_rechazo` VARCHAR(255) DEFAULT NULL,
    `observaciones_resolucion` TEXT DEFAULT NULL,
    `apto_venta` TINYINT(1) NOT NULL DEFAULT 1,
    `reincorporado_stock` TINYINT(1) NOT NULL DEFAULT 0,
    `usuario_id` INT UNSIGNED NOT NULL,
    `usuario_resolucion_id` INT UNSIGNED DEFAULT NULL,
    `fecha` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `fecha_resolucion` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_devolucion_folio` (`folio_devolucion`),
    KEY `idx_devolucion_operacion` (`operacion_id`),
    KEY `idx_devolucion_detalle` (`operacion_detalle_id`),
    KEY `idx_devolucion_estado` (`estado`),
    KEY `idx_devolucion_fecha` (`fecha`),
    CONSTRAINT `fk_devolucion_operacion`
        FOREIGN KEY (`operacion_id`) REFERENCES `operaciones` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_devolucion_detalle`
        FOREIGN KEY (`operacion_detalle_id`) REFERENCES `operacion_detalles` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_devolucion_producto`
        FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `fk_devolucion_usuario`
        FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `chk_devolucion_cantidad` CHECK (`cantidad` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 7. Historial de cambios de estado de devoluciones
CREATE TABLE IF NOT EXISTS `devolucion_historial` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `devolucion_id` INT UNSIGNED NOT NULL,
    `estado_anterior` VARCHAR(30) DEFAULT NULL,
    `estado_nuevo` ENUM('Pendiente', 'En revisión', 'Aprobada', 'Rechazada', 'Completada') NOT NULL,
    `observacion` VARCHAR(255) NOT NULL,
    `usuario_id` INT UNSIGNED NOT NULL,
    `fecha` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_dev_hist_devolucion` (`devolucion_id`),
    CONSTRAINT `fk_dev_hist_devolucion`
        FOREIGN KEY (`devolucion_id`) REFERENCES `devolucion` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_dev_hist_usuario`
        FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 8. Tabla de garantías vinculadas al detalle de venta, producto y devolución
CREATE TABLE IF NOT EXISTS `garantias` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `folio_garantia` VARCHAR(30) NOT NULL,
    `devolucion_id` INT UNSIGNED DEFAULT NULL,
    `operacion_id` INT UNSIGNED NOT NULL,
    `operacion_detalle_id` INT UNSIGNED NOT NULL,
    `producto_id` INT UNSIGNED NOT NULL,
    `cantidad` INT UNSIGNED NOT NULL DEFAULT 1,
    `fecha_compra` DATETIME NOT NULL,
    `duracion_dias` INT UNSIGNED NOT NULL,
    `fecha_vencimiento` DATE NOT NULL,
    `condiciones` TEXT NOT NULL,
    `estado` ENUM('Vigente', 'Vencida', 'Aplicada') NOT NULL DEFAULT 'Vigente',
    `tipo_resolucion` ENUM('Pendiente', 'Reposicion', 'Reembolso') NOT NULL DEFAULT 'Pendiente',
    `producto_entregado_id` INT UNSIGNED DEFAULT NULL,
    `importe_reembolsado` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
    `resolucion` VARCHAR(255) DEFAULT NULL,
    `observaciones` TEXT DEFAULT NULL,
    `usuario_registro_id` INT UNSIGNED NOT NULL,
    `usuario_atendio_id` INT UNSIGNED DEFAULT NULL,
    `fecha_registro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `fecha_aplicacion` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_garantias_folio` (`folio_garantia`),
    KEY `idx_garantias_operacion` (`operacion_id`),
    KEY `idx_garantias_detalle` (`operacion_detalle_id`),
    KEY `idx_garantias_estado` (`estado`),
    CONSTRAINT `fk_garantias_operacion`
        FOREIGN KEY (`operacion_id`) REFERENCES `operaciones` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_garantias_detalle`
        FOREIGN KEY (`operacion_detalle_id`) REFERENCES `operacion_detalles` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_garantias_producto`
        FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `fk_garantias_entregado`
        FOREIGN KEY (`producto_entregado_id`) REFERENCES `productos` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `fk_garantias_usr_reg`
        FOREIGN KEY (`usuario_registro_id`) REFERENCES `usuarios` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `fk_garantias_usr_ate`
        FOREIGN KEY (`usuario_atendio_id`) REFERENCES `usuarios` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `chk_garantias_cantidad` CHECK (`cantidad` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 9. Tabla de transferencias bancarias (pago simulado con comprobante y revisión)
CREATE TABLE IF NOT EXISTS `transferencias_bancarias` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `operacion_id` INT UNSIGNED NOT NULL,
    `beneficiario` VARCHAR(120) NOT NULL,
    `banco_receptor` VARCHAR(100) NOT NULL,
    `clabe_receptora` CHAR(18) NOT NULL,
    `monto_esperado` DECIMAL(10,2) UNSIGNED NOT NULL,
    `concepto` VARCHAR(60) NOT NULL,
    `referencia_numerica` VARCHAR(7) NOT NULL,
    `banco_emisor` VARCHAR(100) DEFAULT NULL,
    `fecha_pago` DATE DEFAULT NULL,
    `clave_rastreo` VARCHAR(80) DEFAULT NULL,
    `comprobante_archivo` VARCHAR(255) DEFAULT NULL,
    `comprobante_nombre_original` VARCHAR(150) DEFAULT NULL,
    `comprobante_mime` VARCHAR(60) DEFAULT NULL,
    `comprobante_tamano` INT UNSIGNED DEFAULT NULL,
    `estado` ENUM('Pendiente de pago', 'En revisión', 'Confirmado', 'Rechazado') NOT NULL DEFAULT 'Pendiente de pago',
    `motivo_rechazo` VARCHAR(255) DEFAULT NULL,
    `resolucion` VARCHAR(255) DEFAULT NULL,
    `revisado_por` INT UNSIGNED DEFAULT NULL,
    `revisado_en` DATETIME DEFAULT NULL,
    `enviado_en` DATETIME DEFAULT NULL,
    `creado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `actualizado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_transferencia_operacion` (`operacion_id`),
    UNIQUE KEY `uk_transferencia_referencia` (`referencia_numerica`),
    KEY `idx_transferencia_estado` (`estado`, `enviado_en`),
    KEY `idx_transferencia_rastreo` (`clave_rastreo`),
    CONSTRAINT `fk_transferencia_operacion`
        FOREIGN KEY (`operacion_id`) REFERENCES `operaciones` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_transferencia_revisor`
        FOREIGN KEY (`revisado_por`) REFERENCES `usuarios` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- INICIALIZACIÓN IDEMPOTENTE DE ROLES Y ADMINISTRADOR PREESTABLECIDO
-- =============================================================================

INSERT INTO `roles` (`id`, `nombre`) VALUES
    (1, 'Administrador'),
    (2, 'Empleado'),
    (3, 'Cliente')
ON DUPLICATE KEY UPDATE
    `nombre` = VALUES(`nombre`);

-- Administrador preestablecido:
-- Usuario: Admin | Contraseña inicial: Admin@123
INSERT INTO `usuarios` (`usuario`, `nombre`, `clave_hash`, `correo`, `telefono`, `sexo`, `rol_id`, `activo`)
SELECT
    'Admin',
    'Administrador',
    '$2y$10$Ev3Y9hXMcLBSSIE1gfBP9e4k9LHauRK5ZIjUKiexHnQLHxONle6EO',
    'cesar1234@gmail.com',
    '24324324234',
    'Masculino',
    r.`id`,
    1
FROM `roles` r
WHERE r.`nombre` = 'Administrador'
  AND NOT EXISTS (
      SELECT 1 FROM `usuarios` u WHERE u.`usuario` = 'Admin'
  );
