-- =============================================================================
-- SCRIPT DE MIGRACIÓN Y ACTUALIZACIÓN (Idempotente - Etapas 1 y 2)
-- Actualiza tanto la estructura original (empleados + usuarios + productos)
-- como la estructura de la Etapa 1, agregando las tablas de operaciones y
-- detalles para ventas y compras sin perder ningún registro existente.
-- =============================================================================

SET NAMES utf8mb4;

-- 1. Crear tabla de roles e insertar los tres roles obligatorios
CREATE TABLE IF NOT EXISTS `roles` (
    `id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(30) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_roles_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `roles` (`id`, `nombre`) VALUES
    (1, 'Administrador'),
    (2, 'Empleado'),
    (3, 'Cliente')
ON DUPLICATE KEY UPDATE
    `nombre` = VALUES(`nombre`);

DELIMITER $$

DROP PROCEDURE IF EXISTS `migrar_sistema_tienda`$$

CREATE PROCEDURE `migrar_sistema_tienda`()
BEGIN
    -- -------------------------------------------------------------------------
    -- A. Migrar tabla usuarios si todavía tiene la estructura antigua
    -- -------------------------------------------------------------------------
    IF EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'usuarios'
          AND COLUMN_NAME = 'alias'
    ) THEN
        ALTER TABLE `usuarios`
            CHANGE COLUMN `alias` `nombre` VARCHAR(80) NOT NULL,
            CHANGE COLUMN `clave` `clave_hash` VARCHAR(255) NOT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'usuarios'
          AND COLUMN_NAME = 'rol_id'
    ) THEN
        ALTER TABLE `usuarios`
            ADD COLUMN `rol_id` TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER `sexo`,
            ADD COLUMN `activo` TINYINT(1) NOT NULL DEFAULT 1 AFTER `rol_id`,
            ADD COLUMN `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `activo`;
    END IF;

    -- -------------------------------------------------------------------------
    -- B. Trasladar registros desde `empleados` hacia `usuarios` (si existe `empleados`)
    -- -------------------------------------------------------------------------
    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'empleados'
    ) THEN
        UPDATE `usuarios` u
        INNER JOIN `empleados` e ON LOWER(u.`correo`) = LOWER(e.`correo`)
           AND LOWER(u.`usuario`) <> LOWER(e.`usuario`)
        SET u.`correo` = CONCAT(LOWER(u.`usuario`), '+', u.`correo`);

        INSERT INTO `usuarios` (`usuario`, `nombre`, `clave_hash`, `correo`, `telefono`, `sexo`, `rol_id`, `activo`)
        SELECT
            e.`usuario`,
            e.`alias`,
            e.`clave`,
            CASE
                WHEN EXISTS (
                    SELECT 1 FROM `usuarios` u2
                    WHERE LOWER(u2.`correo`) = LOWER(e.`correo`)
                ) THEN CONCAT(LOWER(e.`usuario`), '+', e.`correo`)
                ELSE e.`correo`
            END,
            NULLIF(TRIM(e.`telefono`), ''),
            CASE WHEN e.`sexo` IN ('Femenino', 'Masculino', 'Otro') THEN e.`sexo` ELSE NULL END,
            CASE WHEN e.`rol` = 'Administrador' THEN 1 ELSE 2 END,
            1
        FROM `empleados` e
        WHERE NOT EXISTS (
            SELECT 1 FROM `usuarios` u WHERE LOWER(u.`usuario`) = LOWER(e.`usuario`)
        );

        DROP TABLE `empleados`;
    END IF;

    -- -------------------------------------------------------------------------
    -- C. Normalizar tipos, índices y restricciones en `usuarios`
    -- -------------------------------------------------------------------------
    ALTER TABLE `usuarios`
        MODIFY COLUMN `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        MODIFY COLUMN `usuario` VARCHAR(50) NOT NULL,
        MODIFY COLUMN `nombre` VARCHAR(80) NOT NULL,
        MODIFY COLUMN `clave_hash` VARCHAR(255) NOT NULL,
        MODIFY COLUMN `correo` VARCHAR(150) NOT NULL,
        MODIFY COLUMN `telefono` VARCHAR(20) DEFAULT NULL,
        MODIFY COLUMN `sexo` ENUM('Femenino', 'Masculino', 'Otro') DEFAULT NULL,
        MODIFY COLUMN `rol_id` TINYINT UNSIGNED NOT NULL,
        MODIFY COLUMN `activo` TINYINT(1) NOT NULL DEFAULT 1;

    IF EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND INDEX_NAME = 'usuario'
    ) THEN
        ALTER TABLE `usuarios` DROP INDEX `usuario`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND INDEX_NAME = 'uk_usuarios_usuario'
    ) THEN
        ALTER TABLE `usuarios` ADD UNIQUE KEY `uk_usuarios_usuario` (`usuario`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND INDEX_NAME = 'uk_usuarios_correo'
    ) THEN
        ALTER TABLE `usuarios` ADD UNIQUE KEY `uk_usuarios_correo` (`correo`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND INDEX_NAME = 'idx_usuarios_rol_activo'
    ) THEN
        ALTER TABLE `usuarios` ADD KEY `idx_usuarios_rol_activo` (`rol_id`, `activo`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'usuarios'
          AND CONSTRAINT_NAME = 'fk_usuarios_rol'
    ) THEN
        ALTER TABLE `usuarios`
            ADD CONSTRAINT `fk_usuarios_rol`
            FOREIGN KEY (`rol_id`) REFERENCES `roles` (`id`)
            ON UPDATE CASCADE
            ON DELETE RESTRICT;
    END IF;

    -- -------------------------------------------------------------------------
    -- D. Actualizar estructura de `productos` conservando sus datos
    -- -------------------------------------------------------------------------
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'productos'
          AND COLUMN_NAME = 'activo'
    ) THEN
        ALTER TABLE `productos`
            ADD COLUMN `activo` TINYINT(1) NOT NULL DEFAULT 1 AFTER `costo_venta`,
            ADD COLUMN `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `activo`;
    END IF;

    ALTER TABLE `productos`
        MODIFY COLUMN `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        MODIFY COLUMN `cod_barras` VARCHAR(50) NOT NULL,
        MODIFY COLUMN `nombre` VARCHAR(150) NOT NULL,
        MODIFY COLUMN `cantidad` INT UNSIGNED NOT NULL DEFAULT 0,
        MODIFY COLUMN `proveedores` VARCHAR(150) DEFAULT NULL,
        MODIFY COLUMN `especificaciones` TEXT DEFAULT NULL,
        MODIFY COLUMN `fecha_caducidad` DATE DEFAULT NULL,
        MODIFY COLUMN `costo_compra` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
        MODIFY COLUMN `costo_venta` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
        MODIFY COLUMN `activo` TINYINT(1) NOT NULL DEFAULT 1;

    IF EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productos' AND INDEX_NAME = 'cod_barras'
    ) THEN
        ALTER TABLE `productos` DROP INDEX `cod_barras`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productos' AND INDEX_NAME = 'uk_productos_cod_barras'
    ) THEN
        ALTER TABLE `productos` ADD UNIQUE KEY `uk_productos_cod_barras` (`cod_barras`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productos' AND INDEX_NAME = 'idx_productos_nombre'
    ) THEN
        ALTER TABLE `productos` ADD KEY `idx_productos_nombre` (`nombre`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productos' AND INDEX_NAME = 'idx_productos_activo'
    ) THEN
        ALTER TABLE `productos` ADD KEY `idx_productos_activo` (`activo`);
    END IF;

    -- -------------------------------------------------------------------------
    -- E. Asegurar administrador preestablecido (sin duplicarlo)
    -- -------------------------------------------------------------------------
    IF NOT EXISTS (
        SELECT 1 FROM `usuarios` WHERE `usuario` = 'Admin'
    ) THEN
        INSERT INTO `usuarios` (`usuario`, `nombre`, `clave_hash`, `correo`, `telefono`, `sexo`, `rol_id`, `activo`)
        VALUES (
            'Admin',
            'Administrador',
            '$2y$10$Ev3Y9hXMcLBSSIE1gfBP9e4k9LHauRK5ZIjUKiexHnQLHxONle6EO',
            'cesar1234@gmail.com',
            '24324324234',
            'Masculino',
            1,
            1
        );
    ELSE
        UPDATE `usuarios`
        SET `rol_id` = 1,
            `activo` = 1,
            `clave_hash` = CASE
                WHEN `clave_hash` = '$2y$10$PuwXiJKekvckjJX5e1gIHevgDH/.9AqwZLnNoPMrxLcppH..NR.ii'
                THEN '$2y$10$Ev3Y9hXMcLBSSIE1gfBP9e4k9LHauRK5ZIjUKiexHnQLHxONle6EO'
                ELSE `clave_hash`
            END
        WHERE `usuario` = 'Admin';
    END IF;
END$$

DELIMITER ;

CALL `migrar_sistema_tienda`();
DROP PROCEDURE IF EXISTS `migrar_sistema_tienda`;

-- 2. Crear tablas de la Segunda Etapa (operaciones y operacion_detalles)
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
    `metodo_pago` ENUM('Efectivo', 'Tarjeta') NOT NULL,
    `estado_pago` ENUM('Pagado', 'Pendiente') NOT NULL DEFAULT 'Pagado',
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

-- 3. Asegurar columnas de desglose de recargo y banco en `operaciones` si la tabla ya existía
DELIMITER $$

DROP PROCEDURE IF EXISTS `migrar_recargo_operaciones`$$

CREATE PROCEDURE `migrar_recargo_operaciones`()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'operaciones'
          AND COLUMN_NAME = 'subtotal_productos'
    ) THEN
        ALTER TABLE `operaciones`
            ADD COLUMN `subtotal_productos` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00 AFTER `empleado_id`,
            ADD COLUMN `recargo_porcentaje` DECIMAL(5,2) UNSIGNED NOT NULL DEFAULT 0.00 AFTER `subtotal_productos`,
            ADD COLUMN `recargo_importe` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00 AFTER `recargo_porcentaje`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'operaciones'
          AND COLUMN_NAME = 'tarjeta_banco'
    ) THEN
        ALTER TABLE `operaciones`
            ADD COLUMN `tarjeta_banco` VARCHAR(40) DEFAULT NULL AFTER `cambio`;
    END IF;

    UPDATE `operaciones`
       SET `subtotal_productos` = `total`
     WHERE `subtotal_productos` = 0.00 AND `total` > 0.00;

    UPDATE `operaciones`
       SET `tarjeta_banco` = `tarjeta_marca`
     WHERE `tarjeta_banco` IS NULL AND `tarjeta_marca` IS NOT NULL;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'productos'
          AND COLUMN_NAME = 'garantia_dias'
    ) THEN
        ALTER TABLE `productos`
            ADD COLUMN `garantia_dias` INT UNSIGNED NOT NULL DEFAULT 30 AFTER `costo_venta`,
            ADD COLUMN `garantia_condiciones` VARCHAR(255) NOT NULL DEFAULT 'Cobertura contra defectos de fabricación o empaque de origen presentando ticket.' AFTER `garantia_dias`;
    END IF;
END$$

DELIMITER ;

CALL `migrar_recargo_operaciones`();
DROP PROCEDURE IF EXISTS `migrar_recargo_operaciones`;

-- 4. Tablas de la Tercera Etapa: Devoluciones (`devolucion`) y Garantías (`garantias`)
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
    `apto_venta` TINYINT(1) NOT NULL DEFAULT 1,
    `reincorporado_stock` TINYINT(1) NOT NULL DEFAULT 1,
    `usuario_id` INT UNSIGNED NOT NULL,
    `fecha` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_devolucion_folio` (`folio_devolucion`),
    KEY `idx_devolucion_operacion` (`operacion_id`),
    KEY `idx_devolucion_detalle` (`operacion_detalle_id`),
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

CREATE TABLE IF NOT EXISTS `garantias` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `folio_garantia` VARCHAR(30) NOT NULL,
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

-- 5. Actualización idempotente para flujo de estados de devoluciones y vínculo con garantías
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

DELIMITER $$

DROP PROCEDURE IF EXISTS `migrar_flujo_devoluciones_garantias`$$

CREATE PROCEDURE `migrar_flujo_devoluciones_garantias`()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'devolucion'
          AND COLUMN_NAME = 'estado'
    ) THEN
        ALTER TABLE `devolucion`
            ADD COLUMN `estado` ENUM('Pendiente', 'En revisión', 'Aprobada', 'Rechazada', 'Completada') NOT NULL DEFAULT 'Pendiente' AFTER `motivo`,
            ADD COLUMN `motivo_rechazo` VARCHAR(255) DEFAULT NULL AFTER `estado`,
            ADD COLUMN `observaciones_resolucion` TEXT DEFAULT NULL AFTER `motivo_rechazo`,
            ADD COLUMN `usuario_resolucion_id` INT UNSIGNED DEFAULT NULL AFTER `usuario_id`,
            ADD COLUMN `fecha_resolucion` DATETIME DEFAULT NULL AFTER `fecha`,
            ADD KEY `idx_devolucion_estado` (`estado`);

        UPDATE `devolucion`
           SET `estado` = 'Completada',
               `usuario_resolucion_id` = `usuario_id`,
               `fecha_resolucion` = `fecha`
         WHERE `reincorporado_stock` = 1;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'garantias'
          AND COLUMN_NAME = 'devolucion_id'
    ) THEN
        ALTER TABLE `garantias`
            ADD COLUMN `devolucion_id` INT UNSIGNED DEFAULT NULL AFTER `folio_garantia`,
            ADD KEY `idx_garantias_devolucion` (`devolucion_id`);
    END IF;
END$$

DELIMITER ;

CALL `migrar_flujo_devoluciones_garantias`();
DROP PROCEDURE IF EXISTS `migrar_flujo_devoluciones_garantias`;

-- 6. Actualización idempotente para pago por «Transferencia bancaria»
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

DELIMITER $$

DROP PROCEDURE IF EXISTS `migrar_transferencias_bancarias`$$

CREATE PROCEDURE `migrar_transferencias_bancarias`()
BEGIN
    ALTER TABLE `operaciones`
        MODIFY COLUMN `metodo_pago` ENUM('Efectivo', 'Tarjeta', 'Transferencia bancaria') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
        MODIFY COLUMN `estado_pago` ENUM('Pagado', 'Pendiente', 'Pendiente de pago', 'En revisión', 'Rechazado', 'Confirmado') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'Pagado';

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'operaciones'
          AND COLUMN_NAME = 'inventario_descontado'
    ) THEN
        ALTER TABLE `operaciones`
            ADD COLUMN `inventario_descontado` TINYINT(1) NOT NULL DEFAULT 1 AFTER `estado_pago`;
    END IF;
END$$

DELIMITER ;

CALL `migrar_transferencias_bancarias`();
DROP PROCEDURE IF EXISTS `migrar_transferencias_bancarias`;
