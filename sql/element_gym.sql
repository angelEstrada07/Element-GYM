-- ============================================================================
-- ELEMENT GYM - Esquema de Base de Datos (MySQL 8.0)
-- Charset: utf8mb4_unicode_ci
-- ============================================================================

CREATE DATABASE IF NOT EXISTS element_gym
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE element_gym;

-- 1. Usuarios del sistema (Autenticación y Roles RBAC)
CREATE TABLE IF NOT EXISTS usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('ADMIN', 'ENTRENADOR') NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Entrenadores personalizados
CREATE TABLE IF NOT EXISTS entrenadores (
    id_entrenador INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    especialidad VARCHAR(100) NOT NULL,
    turno ENUM('Matutino', 'Vespertino', 'Ambos') NOT NULL DEFAULT 'Matutino',
    id_usuario INT NULL UNIQUE,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_entrenadores_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Miembros del gimnasio
CREATE TABLE IF NOT EXISTS miembros (
    id_miembro INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    telefono VARCHAR(15) NOT NULL UNIQUE,
    fecha_inscripcion DATE NOT NULL,
    nivel ENUM('Principiante', 'Intermedio', 'Avanzado') NOT NULL DEFAULT 'Principiante',
    solicita_entrenador TINYINT(1) NOT NULL DEFAULT 0,
    id_entrenador INT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_miembros_entrenador
        FOREIGN KEY (id_entrenador) REFERENCES entrenadores(id_entrenador)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Lesiones de miembros
CREATE TABLE IF NOT EXISTS lesiones (
    id_lesion INT AUTO_INCREMENT PRIMARY KEY,
    id_miembro INT NOT NULL,
    tipo_lesion VARCHAR(120) NOT NULL,
    observaciones TEXT NULL,
    fecha_registro DATE NOT NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_lesiones_miembro
        FOREIGN KEY (id_miembro) REFERENCES miembros(id_miembro)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Catálogo de promociones
CREATE TABLE IF NOT EXISTS promociones (
    id_promocion INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    descuento_pct DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    descripcion VARCHAR(255) NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Promociones asignadas a miembros
CREATE TABLE IF NOT EXISTS miembro_promociones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_miembro INT NOT NULL,
    id_promocion INT NOT NULL,
    observaciones TEXT NULL,
    fecha_asignacion DATE NOT NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_mp_miembro
        FOREIGN KEY (id_miembro) REFERENCES miembros(id_miembro)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_mp_promocion
        FOREIGN KEY (id_promocion) REFERENCES promociones(id_promocion)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Historial de pagos (controla vigencia de membresía)
CREATE TABLE IF NOT EXISTS pagos (
    id_pago INT AUTO_INCREMENT PRIMARY KEY,
    id_miembro INT NOT NULL,
    fecha_pago DATE NOT NULL,
    fecha_vencimiento DATE NOT NULL,
    monto DECIMAL(10,2) NOT NULL,
    metodo_pago ENUM('Efectivo', 'Transferencia', 'Tarjeta') NOT NULL DEFAULT 'Efectivo',
    id_promocion INT NULL,
    id_usuario INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pagos_miembro
        FOREIGN KEY (id_miembro) REFERENCES miembros(id_miembro)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pagos_promocion
        FOREIGN KEY (id_promocion) REFERENCES promociones(id_promocion)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_pagos_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catálogo base de promociones
INSERT INTO promociones (id_promocion, nombre, descuento_pct, descripcion, activa) VALUES
    (1, 'Descuento Estudiante', 15.00, '15% de descuento en mensualidad con credencial escolar vigente.', 1),
    (2, 'Pago Anual Anticipado', 20.00, '20% de descuento por pago anticipado o tarifa anual.', 1),
    (3, 'Plan Pareja / Dúo', 10.00, '10% de descuento para socios inscritos en plan dúo.', 1),
    (4, 'Inscripción Gratis', 0.00, 'Beneficio en cuota de inscripción; mensualidad regular.', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    descuento_pct = VALUES(descuento_pct),
    descripcion = VALUES(descripcion),
    activa = VALUES(activa);
