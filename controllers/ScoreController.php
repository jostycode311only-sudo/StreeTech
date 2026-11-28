<?php
declare(strict_types=1);

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../models/BattleModel.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'mensaje' => 'Método no permitido.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$action = $input['action'] ?? '';
$model = new BattleModel();

try {
    switch ($action) {
        case 'login':
            $pin = (string)($input['pin'] ?? '');
            $juez = $model->authenticateJudge($pin);

            if (!$juez) {
                http_response_code(401);
                echo json_encode(['ok' => false, 'mensaje' => 'PIN inválido o juez inactivo.']);
                exit;
            }

            $_SESSION['juez'] = $juez;
            $model->syncLiveBattleJson();

            echo json_encode(['ok' => true, 'juez' => $juez]);
            break;

        case 'logout':
            unset($_SESSION['juez']);
            session_destroy();
            echo json_encode(['ok' => true]);
            break;

        case 'submit_score':
            if (empty($_SESSION['juez'])) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'mensaje' => 'Sesión expirada. Ingresa tu PIN nuevamente.']);
                exit;
            }

            $rondaId = (int)($input['ronda_id'] ?? 0);
            $crewId  = (int)($input['crew_id'] ?? 0);
            $juezId  = (int)$_SESSION['juez']['id'];

            if ($rondaId <= 0 || $crewId <= 0) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'mensaje' => 'Debes seleccionar un equipo válido.']);
                exit;
            }

            $resultado = $model->saveHhiScore($rondaId, $juezId, $crewId, $input);

            echo json_encode([
                'ok'        => true,
                'mensaje'   => 'Calificación y recomendaciones guardadas.',
                'resultado' => $resultado
            ]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'mensaje' => 'Acción no reconocida.']);
    }
} catch (Throwable $e) {
    error_log("Error ScoreController: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'mensaje' => 'Error técnico: ' . $e->getMessage()
    ]);
}