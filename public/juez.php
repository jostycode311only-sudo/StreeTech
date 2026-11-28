<?php
declare(strict_types=1);
session_start();

require_once __DIR__ . '/../models/BattleModel.php';

$model = new BattleModel();
$juez = $_SESSION['juez'] ?? null;

$rondaEnTarima = $juez ? $model->getActiveRound((int)$juez['evento_id']) : null;
$editRondaId = isset($_GET['edit_ronda']) ? (int)$_GET['edit_ronda'] : 0;

// Determinar qué ronda se carga en el formulario (en tarima por defecto, o corrección explícita)
$modoCorreccion = false;
$rondaEvaluar = $rondaEnTarima;

if ($juez && $editRondaId > 0) {
    $rondaBuscada = $model->getRoundById($editRondaId, (int)$juez['evento_id']);
    if ($rondaBuscada) {
        $rondaEvaluar = $rondaBuscada;
        $modoCorreccion = (!$rondaEnTarima || (int)$rondaBuscada['id'] !== (int)$rondaEnTarima['id']);
    }
}

$votoPrevio = ($juez && $rondaEvaluar)
    ? $model->getSingleJudgeScore((int)$rondaEvaluar['id'], (int)$juez['id'], (int)$rondaEvaluar['crew_a_id'])
    : null;

$miHistorial = $juez
    ? $model->getJudgePersonalHistory((int)$juez['id'], (int)$juez['evento_id'])
    : [];
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>StreeTech | Hoja Oficial de Jurado HHI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --st-red: #E50914;
            --st-dark: #0B0D10;
            --st-card: #151921;
            --st-border: #262C3A;
        }
        body {
            background-color: var(--st-dark);
            color: #F3F4F6;
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            padding-bottom: 4rem;
        }
        .brand-bar {
            background: linear-gradient(90deg, #111318 0%, #1d1014 100%);
            border-bottom: 2px solid var(--st-red);
        }
        .st-card {
            background-color: var(--st-card);
            border: 1px solid var(--st-border);
            border-radius: 14px;
        }
        .btn-st {
            background-color: var(--st-red);
            border-color: var(--st-red);
            color: #fff;
            font-weight: 700;
            letter-spacing: 0.5px;
        }
        .btn-st:hover {
            background-color: #c20710;
            border-color: #c20710;
            color: #fff;
        }
        .score-badge {
            font-variant-numeric: tabular-nums;
            font-size: 1.05rem;
            font-weight: 800;
            min-width: 62px;
            text-align: center;
        }
        .criterion-item {
            background-color: #10131a;
            border: 1px solid #222836;
            border-radius: 10px;
            padding: 12px;
            margin-bottom: 12px;
        }
        .criterion-desc {
            font-size: 0.78rem;
            color: #9CA3AF;
            line-height: 1.3;
        }
        .quick-btn {
            font-size: 0.75rem;
            padding: 3px 8px;
            border-radius: 6px;
        }
        .feedback-chip {
            font-size: 0.76rem;
            border-radius: 999px;
            padding: 4px 10px;
        }
        input[type="range"].form-range::-webkit-slider-thumb {
            background: var(--st-red);
            width: 22px;
            height: 22px;
        }
        .total-box {
            background: radial-gradient(circle at top right, rgba(229,9,20,0.28), rgba(21,25,33,0.98));
            border: 1px solid var(--st-red);
            border-radius: 14px;
        }
    </style>
</head>
<body>

<nav class="navbar brand-bar px-3 py-2 mb-3 sticky-top">
    <div class="container-fluid d-flex justify-content-between align-items-center">
        <div>
            <span class="fw-bold text-uppercase" style="letter-spacing:1px;">
                STREET<span style="color:var(--st-red);">TECH</span>
            </span>
            <small class="d-block text-secondary" style="font-size:0.72rem;">Rúbrica HHI (10 Criterios) • Sky Dancers</small>
        </div>
        <?php if ($juez): ?>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-dark border border-secondary">
                    <?= htmlspecialchars($juez['aka'] ?: $juez['nombre']) ?>
                </span>
                <button id="btnLogout" class="btn btn-sm btn-outline-danger">Salir</button>
            </div>
        <?php endif; ?>
    </div>
</nav>

<div class="container" style="max-width: 680px;">

<?php if (!$juez): ?>
    <!-- ACCESO POR PIN -->
    <div class="st-card p-4 mt-4 text-center shadow">
        <h4 class="fw-bold mb-1">Acceso de Jurado</h4>
        <p class="text-secondary small mb-4">Ingresa tu PIN asignado por la mesa técnica</p>
        <form id="loginForm">
            <div class="mb-3">
                <input type="password" inputmode="numeric" pattern="[0-9]*" maxlength="10"
                       id="pinInput" class="form-control form-control-lg text-center fw-bold fs-2 bg-dark text-white border-secondary"
                       placeholder="••••" required autofocus>
            </div>
            <div id="loginError" class="alert alert-danger py-2 small d-none"></div>
            <button type="submit" class="btn btn-st btn-lg w-100 py-3">INGRESAR A TARIMA</button>
        </form>
        <div class="mt-4 pt-3 border-top border-secondary text-start small text-secondary">
            <strong>PINs de prueba (Panel Completo):</strong><br>
            • Juez 1 (B-Boy Pulse): <code>1010</code><br>
            • Juez 2 (Lady Funk): <code>2020</code><br>
            • Juez 3 (Krump Master): <code>3030</code>
        </div>
    </div>

<?php else: ?>
    <!-- BANNER DE CAMBIO DE TURNO EN VIVO (PROTECCIÓN DE CAMBIOS SIN GUARDAR) -->
    <div id="stageChangeBanner" class="alert alert-warning d-none justify-content-between align-items-center shadow mb-3">
        <div class="small">
            <strong>¡Cambio en tarima!</strong> El Administrador activó a <span id="newStageCrewName" class="fw-bold"></span>.
        </div>
        <a href="juez.php" class="btn btn-sm btn-dark fw-bold ms-2">Cargar ahora</a>
    </div>

    <?php if (!$rondaEvaluar): ?>
        <!-- ESPERANDO QUE EL ADMINISTRADOR SUBA UN EQUIPO A TARIMA -->
        <div class="st-card p-4 text-center my-4">
            <h5 class="fw-bold text-warning mb-2">Esperando turno en escenario</h5>
            <p class="text-secondary small mb-3">
                El Administrador de Mesa Técnica aún no ha subido el siguiente equipo a tarima. Esta pantalla se actualizará automáticamente.
            </p>
            <button onclick="location.reload()" class="btn btn-outline-light btn-sm">Verificar ahora</button>
        </div>

    <?php else: ?>
        <!-- TARJETA BLOQUEADA AL EQUIPO ACTIVO (O EN CORRECCIÓN CONTROLADA) -->
        <?php if ($modoCorreccion): ?>
            <div class="alert alert-warning d-flex justify-content-between align-items-center py-2 mb-3">
                <span class="small fw-bold">⚠ MODO CORRECCIÓN DE NOTA ANTERIOR</span>
                <a href="juez.php" class="btn btn-sm btn-dark">Volver a Tarima</a>
            </div>
        <?php endif; ?>

        <div class="st-card p-3 mb-3 <?= $modoCorreccion ? 'border-warning' : 'border-danger' ?>">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="badge <?= $modoCorreccion ? 'bg-warning text-dark' : 'bg-danger' ?> text-uppercase">
                    <?= $modoCorreccion ? 'EDITANDO REGISTRO PREVIO' : '🔴 EQUIPO EN TARIMA (ASIGNADO POR ADMIN)' ?>
                </span>
                <span class="text-secondary small"><?= htmlspecialchars($rondaEvaluar['fase']) ?></span>
            </div>
            <h3 class="fw-bold mb-1 text-white"><?= htmlspecialchars($rondaEvaluar['crew_a_nombre']) ?></h3>
            <div class="small text-secondary">
                Categoría: <span class="text-light text-capitalize"><?= htmlspecialchars($rondaEvaluar['crew_a_categoria']) ?></span> • 
                Estilo: <span class="text-light"><?= htmlspecialchars($rondaEvaluar['crew_a_estilo']) ?></span> • 
                <?= htmlspecialchars($rondaEvaluar['crew_a_ciudad']) ?>
            </div>
        </div>

        <?php
        $hojaPerformance = [
            'creatividad' => [
                'titulo' => 'Creatividad (Creativity)',
                'desc'   => 'Originalidad de pasos, signature moves, entradas/salidas del suelo y transiciones novedosas.'
            ],
            'puesta_escena' => [
                'titulo' => 'Puesta en escena y formaciones (Staging)',
                'desc'   => 'Uso del espacio (profundidad y amplitud), fluidez de formaciones, líneas y niveles de altura.'
            ],
            'espectacularidad' => [
                'titulo' => 'Espectacularidad (Showmanship)',
                'desc'   => 'Proyección escénica, confianza, actitud, expresiones faciales, energía y conexión visual.'
            ],
            'estilo_vestuario' => [
                'titulo' => 'Presencia de estilo y vestuario (Style & Attire)',
                'desc'   => 'Autenticidad de los estilos urbanos (sin verse forzados) y coherencia del vestuario con la rutina.'
            ],
            'valor_entretenimiento' => [
                'titulo' => 'Valor de entretenimiento (Entertainment)',
                'desc'   => 'Capacidad para mantener el interés, sorprender, generar impacto emocional y conectar.'
            ]
        ];

        $hojaSkill = [
            'musicalidad' => [
                'titulo' => 'Musicalidad (Musicality)',
                'desc'   => 'Interpretación de tiempos, cambios de ritmo, acentos, melodías, letras y matices ocultos.'
            ],
            'sincronizacion' => [
                'titulo' => 'Sincronización (Synchronization)',
                'desc'   => 'Precisión grupal, limpieza al unísono, control del tiempo en conjunto y uniformidad en ángulos.'
            ],
            'ejecucion' => [
                'titulo' => 'Ejecución (Execution)',
                'desc'   => 'Técnica individual y grupal, control corporal, fuerza, limpieza al iniciar/terminar y groove.'
            ],
            'dificultad' => [
                'titulo' => 'Dificultad (Difficulty)',
                'desc'   => 'Complejidad técnica, velocidad, cambios de peso, exigencia física y riesgo controlado.'
            ],
            'variedad_estilos' => [
                'titulo' => 'Variedad de estilos (Variety of Styles)',
                'desc'   => 'Dominio y mezcla de estilos callejeros auténticos (Locking, Popping, Breaking, House, Krump, etc.).'
            ]
        ];
        ?>

        <form id="hhiForm">
            <input type="hidden" id="rondaId" value="<?= (int)$rondaEvaluar['id'] ?>">
            <input type="hidden" id="crewId" value="<?= (int)$rondaEvaluar['crew_a_id'] ?>">

            <!-- SECCIÓN 1: HOJA DE PERFORMANCE (5.00 PTS) -->
            <div class="st-card p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom border-secondary">
                    <div>
                        <h6 class="text-danger fw-bold text-uppercase mb-0">1. Hoja de Performance</h6>
                        <small class="text-secondary">5 criterios • 1.00 pt c/u (50%)</small>
                    </div>
                    <span class="badge bg-danger fs-6" id="badgeSubPerf">3.75 / 5.00</span>
                </div>

                <?php foreach ($hojaPerformance as $campo => $info):
                    $val = $votoPrevio ? (float)$votoPrevio[$campo] : 0.75;
                ?>
                    <div class="criterion-item">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <div>
                                <label for="<?= $campo ?>" class="fw-bold small text-white d-block"><?= $info['titulo'] ?></label>
                                <div class="criterion-desc"><?= $info['desc'] ?></div>
                            </div>
                            <span class="badge bg-dark border border-danger score-badge" id="val_<?= $campo ?>">
                                <?= number_format($val, 2) ?>
                            </span>
                        </div>

                        <input type="range" class="form-range hhi-slider my-2" id="<?= $campo ?>" name="<?= $campo ?>"
                               min="0" max="1" step="0.05" value="<?= $val ?>">

                        <div class="d-flex justify-content-between gap-1">
                            <?php foreach (['0.50', '0.70', '0.80', '0.90', '1.00'] as $preset): ?>
                                <button type="button" class="btn btn-outline-secondary quick-btn flex-fill"
                                        onclick="setCriterion('<?= $campo ?>', <?= $preset ?>)">
                                    <?= $preset ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- SECCIÓN 2: HOJA DE SKILL / HABILIDAD (5.00 PTS) -->
            <div class="st-card p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom border-secondary">
                    <div>
                        <h6 class="text-info fw-bold text-uppercase mb-0">2. Hoja de Skill / Habilidad</h6>
                        <small class="text-secondary">5 criterios • 1.00 pt c/u (50%)</small>
                    </div>
                    <span class="badge bg-info text-dark fs-6 fw-bold" id="badgeSubSkill">3.75 / 5.00</span>
                </div>

                <?php foreach ($hojaSkill as $campo => $info):
                    $val = $votoPrevio ? (float)$votoPrevio[$campo] : 0.75;
                ?>
                    <div class="criterion-item">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <div>
                                <label for="<?= $campo ?>" class="fw-bold small text-white d-block"><?= $info['titulo'] ?></label>
                                <div class="criterion-desc"><?= $info['desc'] ?></div>
                            </div>
                            <span class="badge bg-dark border border-info score-badge" id="val_<?= $campo ?>">
                                <?= number_format($val, 2) ?>
                            </span>
                        </div>

                        <input type="range" class="form-range hhi-slider my-2" id="<?= $campo ?>" name="<?= $campo ?>"
                               min="0" max="1" step="0.05" value="<?= $val ?>">

                        <div class="d-flex justify-content-between gap-1">
                            <?php foreach (['0.50', '0.70', '0.80', '0.90', '1.00'] as $preset): ?>
                                <button type="button" class="btn btn-outline-secondary quick-btn flex-fill"
                                        onclick="setCriterion('<?= $campo ?>', <?= $preset ?>)">
                                    <?= $preset ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- SECCIÓN 3: RECOMENDACIONES PEDAGÓGICAS PARA EL CREW -->
            <div class="st-card p-3 mb-3">
                <label for="observaciones" class="fw-bold small text-uppercase text-warning d-block mb-1">
                    3. Comentarios y Recomendaciones de Mejora
                </label>
                <p class="criterion-desc mb-2">Tu retroalimentación quedará guardada en el reporte técnico que recibirá el grupo:</p>
                
                <div class="d-flex flex-wrap gap-1 mb-2">
                    <?php
                    $sugerenciasRapidas = [
                        'Excelente musicalidad y energía en tarima.',
                        'Mejorar limpieza y sincronía grupal.',
                        'Explorar más niveles y uso del espacio.',
                        'Pulir transiciones entre estilos urbanos.',
                        'Gran proyección escénica y conexión.'
                    ];
                    foreach ($sugerenciasRapidas as $sug): ?>
                        <button type="button" class="btn btn-outline-warning feedback-chip"
                                onclick="addFeedbackChip('<?= htmlspecialchars($sug, ENT_QUOTES) ?>')">
                            + <?= htmlspecialchars($sug) ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <textarea id="observaciones" rows="3" class="form-control bg-dark text-white border-secondary"
                          placeholder="Escribe aquí observaciones sobre técnica, limpieza, musicalidad o puesta en escena..."><?= htmlspecialchars($votoPrevio['observaciones'] ?? '') ?></textarea>
            </div>

            <!-- RESUMEN FINAL SOBRE 10.00 -->
            <div class="total-box p-3 mb-3 text-center">
                <div class="small text-uppercase text-secondary">Tu Calificación para <strong class="text-white"><?= htmlspecialchars($rondaEvaluar['crew_a_nombre']) ?></strong></div>
                <div class="display-4 fw-bold text-white my-1" id="totalGeneral">7.50</div>
                <div class="small text-light" id="desgloseSubtotales">Performance: 3.75 / 5.00 + Skill: 3.75 / 5.00</div>
            </div>

            <div id="scoreAlert" class="alert py-2 small d-none"></div>

            <button type="submit" id="btnSubmitScore" class="btn btn-st btn-lg w-100 py-3 shadow mb-4">
                <?= $votoPrevio ? 'ACTUALIZAR MI CALIFICACIÓN' : 'GUARDAR MI CALIFICACIÓN' ?>
            </button>
        </form>
    <?php endif; ?>

    <!-- HISTORIAL EXCLUSIVO DE ESTE JUEZ (NO MUESTRA NOTAS DE OTROS JURADOS) -->
    <div class="st-card p-3">
        <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom border-secondary">
            <div>
                <h6 class="fw-bold text-uppercase mb-0 text-white">Mis Calificaciones Registradas</h6>
                <small class="text-secondary">Solo tú puedes ver tus notas y comentarios</small>
            </div>
            <span class="badge bg-dark border border-secondary">Privado</span>
        </div>

        <div class="table-responsive">
            <table class="table table-dark align-middle mb-0 small">
                <thead>
                    <tr class="text-secondary">
                        <th>Crew</th>
                        <th class="text-center">Perf.</th>
                        <th class="text-center">Skill</th>
                        <th class="text-center">Mi Nota</th>
                        <th class="text-end">Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($miHistorial as $item):
                        $tieneNota = $item['puntaje_total'] !== null;
                    ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-white"><?= htmlspecialchars($item['nombre_crew']) ?></div>
                                <?php if (!empty($item['observaciones'])): ?>
                                    <div class="text-warning text-truncate" style="max-width: 180px; font-size: 0.72rem;">
                                        "<?= htmlspecialchars($item['observaciones']) ?>"
                                    </div>
                                <?php else: ?>
                                    <span class="text-secondary" style="font-size: 0.72rem;">
                                        <?= $item['estado_ronda'] === 'en_tarima' ? '🔴 En tarima' : 'Sin comentario' ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center"><?= $tieneNota ? number_format((float)$item['subtotal_performance'], 2) : '—' ?></td>
                            <td class="text-center"><?= $tieneNota ? number_format((float)$item['subtotal_skill'], 2) : '—' ?></td>
                            <td class="text-center">
                                <?php if ($tieneNota): ?>
                                    <span class="badge bg-success fs-6"><?= number_format((float)$item['puntaje_total'], 2) ?></span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Pendiente</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($tieneNota): ?>
                                    <a href="juez.php?edit_ronda=<?= (int)$item['ronda_id'] ?>" class="btn btn-sm btn-outline-warning">
                                        Corregir
                                    </a>
                                <?php else: ?>
                                    <span class="text-secondary small">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

</div>

<script>
const API_URL = 'api_score.php';
const perfFields  = ['creatividad', 'puesta_escena', 'espectacularidad', 'estilo_vestuario', 'valor_entretenimiento'];
const skillFields = ['musicalidad', 'sincronizacion', 'ejecucion', 'dificultad', 'variedad_estilos'];
const allFields   = [...perfFields, ...skillFields];

let hasUnsavedChanges = false;
const currentActiveStageId = <?= $rondaEnTarima ? (int)$rondaEnTarima['id'] : 0 ?>;
const isCorrectionMode = <?= $modoCorreccion ? 'true' : 'false' ?>;

// Login por PIN
const loginForm = document.getElementById('loginForm');
if (loginForm) {
    loginForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const pin = document.getElementById('pinInput').value;
        const errBox = document.getElementById('loginError');
        errBox.classList.add('d-none');

        const res = await fetch(API_URL, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ action: 'login', pin })
        });
        const data = await res.json();
        if (data.ok) {
            location.reload();
        } else {
            errBox.textContent = data.mensaje || 'Error de acceso';
            errBox.classList.remove('d-none');
        }
    });
}

// Logout
const btnLogout = document.getElementById('btnLogout');
if (btnLogout) {
    btnLogout.addEventListener('click', async () => {
        await fetch(API_URL, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ action: 'logout' })
        });
        location.reload();
    });
}

// Agregar sugerencia rápida al cuadro de comentarios
function addFeedbackChip(texto) {
    const box = document.getElementById('observaciones');
    const actual = box.value.trim();
    if (actual.includes(texto)) return;
    box.value = actual ? `${actual} ${texto}` : texto;
    hasUnsavedChanges = true;
}

// Asignar valor desde botones rápidos
function setCriterion(id, value) {
    const el = document.getElementById(id);
    if (el) {
        el.value = value;
        hasUnsavedChanges = true;
        recalculateTotals();
    }
}

// Cálculo en vivo de los 10 criterios
function recalculateTotals() {
    if (!document.getElementById('hhiForm')) return;
    const getVal = (id) => parseFloat(document.getElementById(id).value) || 0;

    allFields.forEach(id => {
        document.getElementById('val_' + id).textContent = getVal(id).toFixed(2);
    });

    const subPerf  = perfFields.reduce((acc, id) => acc + getVal(id), 0);
    const subSkill = skillFields.reduce((acc, id) => acc + getVal(id), 0);
    const total    = subPerf + subSkill;

    document.getElementById('badgeSubPerf').textContent  = `${subPerf.toFixed(2)} / 5.00`;
    document.getElementById('badgeSubSkill').textContent = `${subSkill.toFixed(2)} / 5.00`;
    document.getElementById('totalGeneral').textContent  = total.toFixed(2);
    document.getElementById('desgloseSubtotales').textContent = 
        `Performance: ${subPerf.toFixed(2)} / 5.00 + Skill: ${subSkill.toFixed(2)} / 5.00`;
}

document.querySelectorAll('.hhi-slider').forEach(s => {
    s.addEventListener('input', () => {
        hasUnsavedChanges = true;
        recalculateTotals();
    });
});
const obsInput = document.getElementById('observaciones');
if (obsInput) {
    obsInput.addEventListener('input', () => { hasUnsavedChanges = true; });
}
recalculateTotals();

// Envío de calificación al servidor
const hhiForm = document.getElementById('hhiForm');
if (hhiForm) {
    hhiForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('btnSubmitScore');
        const alertBox = document.getElementById('scoreAlert');
        btn.disabled = true;
        btn.textContent = 'GUARDANDO...';

        const payload = {
            action: 'submit_score',
            ronda_id: document.getElementById('rondaId').value,
            crew_id: document.getElementById('crewId').value,
            observaciones: document.getElementById('observaciones').value
        };
        allFields.forEach(id => {
            payload[id] = document.getElementById(id).value;
        });

        const res = await fetch(API_URL, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        alertBox.classList.remove('d-none', 'alert-success', 'alert-danger');
        if (data.ok) {
            hasUnsavedChanges = false;
            alertBox.classList.add('alert-success');
            alertBox.textContent = `✓ ${data.mensaje} Total: ${data.resultado.puntaje_total.toFixed(2)} / 10.00 pts`;
            setTimeout(() => { window.location.href = 'juez.php'; }, 850);
        } else {
            alertBox.classList.add('alert-danger');
            alertBox.textContent = data.mensaje || 'Error al guardar.';
            btn.disabled = false;
            btn.textContent = 'REINTENTAR GUARDADO';
        }
    });
}

// Sincronización automática con el Administrador (sin borrar cambios sin guardar)
<?php if ($juez): ?>
setInterval(async () => {
    try {
        const res = await fetch(`data/live_battle.json?t=${Date.now()}`, { cache: 'no-store' });
        if (!res.ok) return;
        const data = await res.json();
        const serverStageId = data && data.ronda ? Number(data.ronda.id) : 0;

        if (!isCorrectionMode && serverStageId !== currentActiveStageId) {
            if (!hasUnsavedChanges) {
                location.reload();
            } else {
                const banner = document.getElementById('stageChangeBanner');
                const crewSpan = document.getElementById('newStageCrewName');
                crewSpan.textContent = data.ronda && data.ronda.crew_a ? data.ronda.crew_a.nombre : 'siguiente turno';
                banner.classList.remove('d-none');
                banner.classList.add('d-flex');
            }
        }
    } catch (e) {}
}, 3000);
<?php endif; ?>
</script>
</body>
</html>