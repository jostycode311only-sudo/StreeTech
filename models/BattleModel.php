<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

class BattleModel {
    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /**
     * Valida el PIN del juez para el evento activo.
     */
    public function authenticateJudge(string $pin, int $eventoId = 1): ?array {
        $sql = "SELECT id, evento_id, nombre, aka, rol 
                FROM jueces 
                WHERE pin_acceso = :pin AND evento_id = :evento_id AND activo = 1 
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':pin' => trim($pin), ':evento_id' => $eventoId]);
        $juez = $stmt->fetch();

        return $juez ?: null;
    }

    /**
     * Obtiene el equipo/ronda que el Administrador tiene actualmente 'en_tarima'.
     */
    public function getActiveRound(int $eventoId = 1): ?array {
        $sql = "SELECT r.id, r.evento_id, r.modalidad, r.fase, r.estado,
                       r.crew_a_id, ca.nombre_crew AS crew_a_nombre, ca.categoria AS crew_a_categoria,
                       ca.estilo_principal AS crew_a_estilo, ca.ciudad AS crew_a_ciudad
                FROM rondas r
                INNER JOIN crews ca ON r.crew_a_id = ca.id
                WHERE r.evento_id = :evento_id AND r.estado = 'en_tarima'
                ORDER BY r.id DESC
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':evento_id' => $eventoId]);
        $ronda = $stmt->fetch();

        return $ronda ?: null;
    }

    /**
     * Obtiene una ronda específica (usado cuando un juez pulsa 'Corregir' en su historial).
     */
    public function getRoundById(int $rondaId, int $eventoId = 1): ?array {
        $sql = "SELECT r.id, r.evento_id, r.modalidad, r.fase, r.estado,
                       r.crew_a_id, ca.nombre_crew AS crew_a_nombre, ca.categoria AS crew_a_categoria,
                       ca.estilo_principal AS crew_a_estilo, ca.ciudad AS crew_a_ciudad
                FROM rondas r
                INNER JOIN crews ca ON r.crew_a_id = ca.id
                WHERE r.id = :ronda_id AND r.evento_id = :evento_id
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':ronda_id' => $rondaId, ':evento_id' => $eventoId]);
        $ronda = $stmt->fetch();

        return $ronda ?: null;
    }

    /**
     * Lista todos los turnos del evento junto con la nota EXCLUSIVA del juez conectado.
     */
    public function getJudgePersonalHistory(int $juezId, int $eventoId = 1): array {
        $sql = "SELECT r.id AS ronda_id, r.estado AS estado_ronda, r.fase,
                       c.id AS crew_id, c.nombre_crew, c.categoria, c.estilo_principal,
                       ch.subtotal_performance, ch.subtotal_skill, ch.puntaje_total, ch.observaciones
                FROM rondas r
                INNER JOIN crews c ON r.crew_a_id = c.id
                LEFT JOIN calificaciones_hhi ch 
                       ON ch.ronda_id = r.id AND ch.crew_id = c.id AND ch.juez_id = :juez_id
                WHERE r.evento_id = :evento_id AND r.modalidad = 'showcase'
                ORDER BY r.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':juez_id' => $juezId, ':evento_id' => $eventoId]);
        return $stmt->fetchAll();
    }

    /**
     * Obtiene la calificación previa de un juez para una ronda y crew específicos.
     */
    public function getSingleJudgeScore(int $rondaId, int $juezId, int $crewId): ?array {
        $sql = "SELECT * FROM calificaciones_hhi 
                WHERE ronda_id = :ronda_id AND juez_id = :juez_id AND crew_id = :crew_id 
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':ronda_id' => $rondaId, ':juez_id' => $juezId, ':crew_id' => $crewId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Guarda o actualiza los 10 criterios HHI + comentarios del juez y sincroniza el JSON.
     */
    public function saveHhiScore(int $rondaId, int $juezId, int $crewId, array $data): array {
        // 1. Hoja de Performance (5 criterios x 1.00 pt = 5.00 pts)
        $creatividad          = $this->clampCriterion((float)($data['creatividad'] ?? 0));
        $puestaEscena         = $this->clampCriterion((float)($data['puesta_escena'] ?? 0));
        $espectacularidad     = $this->clampCriterion((float)($data['espectacularidad'] ?? 0));
        $estiloVestuario      = $this->clampCriterion((float)($data['estilo_vestuario'] ?? 0));
        $valorEntretenimiento = $this->clampCriterion((float)($data['valor_entretenimiento'] ?? 0));

        // 2. Hoja de Skill / Habilidad (5 criterios x 1.00 pt = 5.00 pts)
        $musicalidad     = $this->clampCriterion((float)($data['musicalidad'] ?? 0));
        $sincronizacion  = $this->clampCriterion((float)($data['sincronizacion'] ?? 0));
        $ejecucion       = $this->clampCriterion((float)($data['ejecucion'] ?? 0));
        $dificultad      = $this->clampCriterion((float)($data['dificultad'] ?? 0));
        $variedadEstilos = $this->clampCriterion((float)($data['variedad_estilos'] ?? 0));

        $subPerformance = round($creatividad + $puestaEscena + $espectacularidad + $estiloVestuario + $valorEntretenimiento, 2);
        $subSkill       = round($musicalidad + $sincronizacion + $ejecucion + $dificultad + $variedadEstilos, 2);
        $puntajeTotal   = round($subPerformance + $subSkill, 2);
        $observaciones  = trim((string)($data['observaciones'] ?? ''));

        $sql = "INSERT INTO calificaciones_hhi 
                (ronda_id, juez_id, crew_id, 
                 creatividad, puesta_escena, espectacularidad, estilo_vestuario, valor_entretenimiento,
                 musicalidad, sincronizacion, ejecucion, dificultad, variedad_estilos,
                 subtotal_performance, subtotal_skill, puntaje_total, observaciones)
                VALUES 
                (:ronda_id, :juez_id, :crew_id,
                 :creatividad, :puesta_escena, :espectacularidad, :estilo_vestuario, :valor_entretenimiento,
                 :musicalidad, :sincronizacion, :ejecucion, :dificultad, :variedad_estilos,
                 :sub_perf, :sub_skill, :total, :observaciones)
                ON DUPLICATE KEY UPDATE
                 creatividad = VALUES(creatividad),
                 puesta_escena = VALUES(puesta_escena),
                 espectacularidad = VALUES(espectacularidad),
                 estilo_vestuario = VALUES(estilo_vestuario),
                 valor_entretenimiento = VALUES(valor_entretenimiento),
                 musicalidad = VALUES(musicalidad),
                 sincronizacion = VALUES(sincronizacion),
                 ejecucion = VALUES(ejecucion),
                 dificultad = VALUES(dificultad),
                 variedad_estilos = VALUES(variedad_estilos),
                 subtotal_performance = VALUES(subtotal_performance),
                 subtotal_skill = VALUES(subtotal_skill),
                 puntaje_total = VALUES(puntaje_total),
                 observaciones = VALUES(observaciones)";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':ronda_id'              => $rondaId,
            ':juez_id'               => $juezId,
            ':crew_id'               => $crewId,
            ':creatividad'           => $creatividad,
            ':puesta_escena'         => $puestaEscena,
            ':espectacularidad'      => $espectacularidad,
            ':estilo_vestuario'      => $estiloVestuario,
            ':valor_entretenimiento' => $valorEntretenimiento,
            ':musicalidad'           => $musicalidad,
            ':sincronizacion'        => $sincronizacion,
            ':ejecucion'             => $ejecucion,
            ':dificultad'            => $dificultad,
            ':variedad_estilos'      => $variedadEstilos,
            ':sub_perf'              => $subPerformance,
            ':sub_skill'             => $subSkill,
            ':total'                 => $puntajeTotal,
            ':observaciones'         => $observaciones !== '' ? $observaciones : null
        ]);

        $this->syncLiveBattleJson();

        return [
            'subtotal_performance' => $subPerformance,
            'subtotal_skill'       => $subSkill,
            'puntaje_total'        => $puntajeTotal
        ];
    }

    /**
     * Tabla general de posiciones (Sin operaciones sobre alias en ORDER BY para evitar Error 1247).
     */
    public function getEventLeaderboard(int $eventoId = 1): array {
        $sql = "SELECT 
                    c.id AS crew_id,
                    c.nombre_crew,
                    c.categoria,
                    c.estilo_principal,
                    c.ciudad,
                    r.id AS ronda_id,
                    r.estado AS estado_ronda,
                    COALESCE(ROUND(AVG(ch.subtotal_performance), 2), 0.00) AS prom_performance,
                    COALESCE(ROUND(AVG(ch.subtotal_skill), 2), 0.00) AS prom_skill,
                    COALESCE(ROUND(AVG(ch.puntaje_total), 2), 0.00) AS promedio_hhi,
                    COALESCE((SELECT SUM(d.puntos_restados) FROM deducciones d WHERE d.ronda_id = r.id AND d.crew_id = c.id), 0.00) AS deducciones,
                    (SELECT COUNT(*) FROM votos_publico vp WHERE vp.crew_id = c.id) AS votos_publico
                FROM crews c
                INNER JOIN rondas r ON r.crew_a_id = c.id AND r.modalidad = 'showcase'
                LEFT JOIN calificaciones_hhi ch ON ch.ronda_id = r.id AND ch.crew_id = c.id
                WHERE c.evento_id = :evento_id
                GROUP BY c.id, c.nombre_crew, c.categoria, c.estilo_principal, c.ciudad, r.id, r.estado
                ORDER BY r.id ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':evento_id' => $eventoId]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['puntaje_final'] = max(0.00, round((float)$row['promedio_hhi'] - (float)$row['deducciones'], 2));
            $row['votos_publico'] = (int)$row['votos_publico'];
        }
        unset($row);

        // Ordenar en PHP de mayor a menor puntaje final y desempatar por votos del público
        usort($rows, static function (array $a, array $b): int {
            if ($b['puntaje_final'] !== $a['puntaje_final']) {
                return $b['puntaje_final'] <=> $a['puntaje_final'];
            }
            return $b['votos_publico'] <=> $a['votos_publico'];
        });

        return $rows;
    }

    /**
     * Compila el estado completo de tarima + tabla general en live_battle.json.
     */
    public function syncLiveBattleJson(int $eventoId = 1): array {
        $ronda = $this->getActiveRound($eventoId);
        $rondaPayload = null;

        if ($ronda) {
            $stmtJueces = $this->db->prepare("SELECT id, nombre, aka FROM jueces WHERE evento_id = :ev AND activo = 1");
            $stmtJueces->execute([':ev' => $eventoId]);
            $juecesPanel = $stmtJueces->fetchAll();

            $activeRondaId = (int)$ronda['id'];
            $crewAId       = (int)$ronda['crew_a_id'];
            $statsCrewA    = $this->buildCrewMetrics($activeRondaId, $crewAId, $juecesPanel);

            $rondaPayload = [
                'id'        => $activeRondaId,
                'modalidad' => $ronda['modalidad'],
                'fase'      => $ronda['fase'],
                'estado'    => $ronda['estado'],
                'crew_a'    => [
                    'id'        => $crewAId,
                    'nombre'    => $ronda['crew_a_nombre'],
                    'categoria' => $ronda['crew_a_categoria'],
                    'estilo'    => $ronda['crew_a_estilo'],
                    'ciudad'    => $ronda['crew_a_ciudad'],
                    'stats'     => $statsCrewA
                ],
                'crew_b'    => null
            ];
        }

        $payload = [
            'updated_at'  => date('Y-m-d H:i:s'),
            'timestamp'   => microtime(true),
            'leaderboard' => $this->getEventLeaderboard($eventoId),
            'ronda'       => $rondaPayload
        ];

        $dir = dirname(STORAGE_PATH);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents(
            STORAGE_PATH,
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );

        return $payload;
    }

    private function buildCrewMetrics(int $rondaId, int $crewId, array $juecesPanel): array {
        $sqlScores = "SELECT c.*, j.aka AS juez_aka, j.nombre AS juez_nombre
                      FROM calificaciones_hhi c
                      INNER JOIN jueces j ON c.juez_id = j.id
                      WHERE c.ronda_id = :ronda_id AND c.crew_id = :crew_id";
        $stmt = $this->db->prepare($sqlScores);
        $stmt->execute([':ronda_id' => $rondaId, ':crew_id' => $crewId]);
        $scores = $stmt->fetchAll();

        $votosRecibidos = [];
        $sumaTotal = 0.0;
        $sumaPerf  = 0.0;
        $sumaSkill = 0.0;

        foreach ($scores as $s) {
            $votosRecibidos[(int)$s['juez_id']] = [
                'juez_aka' => $s['juez_aka'] ?: $s['juez_nombre'],
                'perf'     => (float)$s['subtotal_performance'],
                'skill'    => (float)$s['subtotal_skill'],
                'total'    => (float)$s['puntaje_total']
            ];
            $sumaTotal += (float)$s['puntaje_total'];
            $sumaPerf  += (float)$s['subtotal_performance'];
            $sumaSkill += (float)$s['subtotal_skill'];
        }

        $count = count($scores);
        $promedioBruto = $count > 0 ? round($sumaTotal / $count, 2) : 0.00;
        $promPerf      = $count > 0 ? round($sumaPerf / $count, 2) : 0.00;
        $promSkill     = $count > 0 ? round($sumaSkill / $count, 2) : 0.00;

        $stmtDed = $this->db->prepare("SELECT COALESCE(SUM(puntos_restados), 0) FROM deducciones WHERE ronda_id = :r AND crew_id = :c");
        $stmtDed->execute([':r' => $rondaId, ':c' => $crewId]);
        $totalDeducciones = round((float)$stmtDed->fetchColumn(), 2);

        $puntajeFinal = max(0.00, round($promedioBruto - $totalDeducciones, 2));

        $stmtPub = $this->db->prepare("SELECT COUNT(*) FROM votos_publico WHERE crew_id = :c");
        $stmtPub->execute([':c' => $crewId]);
        $votosPublico = (int)$stmtPub->fetchColumn();

        $estadoJueces = [];
        foreach ($juecesPanel as $jp) {
            $jid = (int)$jp['id'];
            $estadoJueces[] = [
                'juez_id'    => $jid,
                'aka'        => $jp['aka'] ?: $jp['nombre'],
                'completado' => isset($votosRecibidos[$jid]),
                'perf'       => $votosRecibidos[$jid]['perf'] ?? null,
                'skill'      => $votosRecibidos[$jid]['skill'] ?? null,
                'puntaje'    => $votosRecibidos[$jid]['total'] ?? null
            ];
        }

        return [
            'jueces_evaluaron' => $count,
            'jueces_totales'   => count($juecesPanel),
            'promedio_perf'    => $promPerf,
            'promedio_skill'   => $promSkill,
            'promedio_bruto'   => $promedioBruto,
            'deducciones'      => $totalDeducciones,
            'puntaje_final'    => $puntajeFinal,
            'votos_publico'    => $votosPublico,
            'detalle_jueces'   => $estadoJueces
        ];
    }

    private function clampCriterion(float $val): float {
        return max(0.00, min(1.00, round($val, 2)));
    }
}