-- ============================================================================
-- SCRIPT MAESTRO DEFINITIVO: StreeTech (MariaDB 10.4 - 10.11 / MySQL 8)
-- Flujo Equipo por Equipo (Showcase) + Rúbrica Oficial HHI (10 Criterios)
-- ============================================================================

DROP DATABASE IF EXISTS streetech_db;

CREATE DATABASE streetech_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE streetech_db;

-- 1. EVENTOS (Base Multi-Evento / SaaS Ready)
CREATE TABLE eventos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    organizador VARCHAR(150) NOT NULL,
    lugar VARCHAR(150) NOT NULL,
    fecha_evento DATE NOT NULL,
    color_primario VARCHAR(7) DEFAULT '#E50914',
    estado ENUM('inscripciones', 'en_vivo', 'finalizado') DEFAULT 'inscripciones',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. CREWS / PARTICIPANTES (Pasaporte Cultural Digital)
CREATE TABLE crews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    evento_id INT NOT NULL,
    nombre_crew VARCHAR(120) NOT NULL,
    categoria ENUM('infantil', 'juvenil', 'adultos', 'all_styles') NOT NULL,
    estilo_principal VARCHAR(80) NOT NULL,
    ciudad VARCHAR(80) DEFAULT 'Puerto Boyacá',
    biografia TEXT NULL,
    logo_url VARCHAR(255) DEFAULT 'assets/img/default-crew.png',
    qr_token VARCHAR(64) NOT NULL UNIQUE,
    xp_acumulado INT UNSIGNED DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_crews_evento FOREIGN KEY (evento_id)
        REFERENCES eventos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. BAILARINES POR CREW
CREATE TABLE bailarines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    crew_id INT NOT NULL,
    nombre_completo VARCHAR(120) NOT NULL,
    aka VARCHAR(80) NULL,
    documento VARCHAR(30) NOT NULL,
    edad TINYINT UNSIGNED NOT NULL,
    CONSTRAINT fk_bailarines_crew FOREIGN KEY (crew_id)
        REFERENCES crews(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. JUECES (En Somos de Calle todos califican los 10 criterios)
CREATE TABLE jueces (
    id INT AUTO_INCREMENT PRIMARY KEY,
    evento_id INT NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    aka VARCHAR(80) NULL,
    rol ENUM('juez_completo', 'juez_performance', 'juez_skill') DEFAULT 'juez_completo',
    pin_acceso VARCHAR(10) NOT NULL,
    activo TINYINT(1) DEFAULT 1,
    CONSTRAINT fk_jueces_evento FOREIGN KEY (evento_id)
        REFERENCES eventos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. RONDAS / TURNOS EN TARIMA (Showcase por defecto + soporte opcional Batalla)
CREATE TABLE rondas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    evento_id INT NOT NULL,
    modalidad ENUM('showcase', 'batalla') NOT NULL DEFAULT 'showcase',
    fase VARCHAR(60) NOT NULL,
    crew_a_id INT NOT NULL,
    crew_b_id INT NULL,
    estado ENUM('pendiente', 'en_tarima', 'evaluada') DEFAULT 'pendiente',
    ganador_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rondas_evento FOREIGN KEY (evento_id)
        REFERENCES eventos(id) ON DELETE CASCADE,
    CONSTRAINT fk_rondas_crew_a FOREIGN KEY (crew_a_id)
        REFERENCES crews(id) ON DELETE RESTRICT,
    CONSTRAINT fk_rondas_crew_b FOREIGN KEY (crew_b_id)
        REFERENCES crews(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 6. CALIFICACIONES HHI (10 Criterios Oficiales de 0.00 a 1.00 c/u = 10.00 pts)
CREATE TABLE calificaciones_hhi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ronda_id INT NOT NULL,
    juez_id INT NOT NULL,
    crew_id INT NOT NULL,
    -- 1. Hoja de Performance (5.00 pts / 50%)
    creatividad DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    puesta_escena DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    espectacularidad DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    estilo_vestuario DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    valor_entretenimiento DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    -- 2. Hoja de Skill / Habilidad (5.00 pts / 50%)
    musicalidad DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    sincronizacion DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    ejecucion DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    dificultad DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    variedad_estilos DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    -- Subtotales y Total General
    subtotal_performance DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    subtotal_skill DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    puntaje_total DECIMAL(4,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_voto_juez_ronda (ronda_id, juez_id, crew_id),
    CONSTRAINT fk_calif_ronda FOREIGN KEY (ronda_id)
        REFERENCES rondas(id) ON DELETE CASCADE,
    CONSTRAINT fk_calif_juez FOREIGN KEY (juez_id)
        REFERENCES jueces(id) ON DELETE RESTRICT,
    CONSTRAINT fk_calif_crew FOREIGN KEY (crew_id)
        REFERENCES crews(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 7. DEDUCCIONES OPCIONALES (Para escalabilidad futura SaaS)
CREATE TABLE deducciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ronda_id INT NOT NULL,
    crew_id INT NOT NULL,
    head_judge_id INT NOT NULL,
    motivo VARCHAR(150) NOT NULL,
    puntos_restados DECIMAL(3,2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_deduc_ronda FOREIGN KEY (ronda_id)
        REFERENCES rondas(id) ON DELETE CASCADE,
    CONSTRAINT fk_deduc_crew FOREIGN KEY (crew_id)
        REFERENCES crews(id) ON DELETE RESTRICT,
    CONSTRAINT fk_deduc_juez FOREIGN KEY (head_judge_id)
        REFERENCES jueces(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 8. VOTACIÓN DEL PÚBLICO VÍA QR (Equipo Favorito del Público)
CREATE TABLE votos_publico (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ronda_id INT NOT NULL,
    crew_id INT NOT NULL,
    device_hash VARCHAR(64) NOT NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_voto_dispositivo (ronda_id, device_hash),
    CONSTRAINT fk_votos_ronda FOREIGN KEY (ronda_id)
        REFERENCES rondas(id) ON DELETE CASCADE,
    CONSTRAINT fk_votos_crew FOREIGN KEY (crew_id)
        REFERENCES crews(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================================
-- DATOS DE PRUEBA: Somos de Calle Somos Futuro (Fundación Sky Dancers)
-- ============================================================================

INSERT INTO eventos (nombre, slug, organizador, lugar, fecha_evento, color_primario, estado)
VALUES (
    'Somos de Calle Somos Futuro',
    'somos-de-calle-2026',
    'Fundación Sky Dancers',
    'Biblioteca Pública Municipal Luis Carlos Galán Sarmiento - Puerto Boyacá',
    '2026-12-12',
    '#E50914',
    'en_vivo'
);

INSERT INTO crews (evento_id, nombre_crew, categoria, estilo_principal, ciudad, biografia, qr_token, xp_acumulado)
VALUES
(1, 'Sky Boys Crew', 'adultos', 'Hip Hop / Locking', 'Puerto Boyacá', 'Colectivo insignia de la Fundación Sky Dancers con 20 años de trayectoria en la escena urbana.', 'qr-skyboys-001', 1200),
(1, 'Magdalena Breakers', 'juvenil', 'Breaking / All Styles', 'Puerto Boyacá', 'Nueva generación de bailarines urbanos del Magdalena Medio.', 'qr-magdalena-002', 850);

INSERT INTO jueces (evento_id, nombre, aka, rol, pin_acceso)
VALUES
(1, 'Juez Uno Demo', 'B-Boy Pulse', 'juez_completo', '1010'),
(1, 'Juez Dos Demo', 'Lady Funk', 'juez_completo', '2020'),
(1, 'Juez Tres Demo', 'Krump Master', 'juez_completo', '3030');

INSERT INTO rondas (evento_id, modalidad, fase, crew_a_id, crew_b_id, estado)
VALUES
(1, 'showcase', 'Ronda Oficial - Categoría Única', 1, NULL, 'en_tarima'),
(1, 'showcase', 'Ronda Oficial - Categoría Única', 2, NULL, 'pendiente');

USE streetech_db;
ALTER TABLE calificaciones_hhi ADD COLUMN observaciones TEXT NULL AFTER puntaje_total;