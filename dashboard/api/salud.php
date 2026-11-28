<?php
header('Content-Type: application/json; charset=utf-8');

/* Temporal para pruebas en Render sin BD de login:
session_start();

if (!isset($_SESSION["s_usuario"]) || $_SESSION["s_usuario"] === null) {
    http_response_code(401);
    echo json_encode(["error" => "No autorizado"]);
    exit;
}

require_once __DIR__ . '/../bd/auth.php';
*/

$basePythonDir = __DIR__ . '/../../salud_sensores_fondacio';
$rutaCsvSalud = getenv('SALUD_CSV_PATH') ?: ($basePythonDir . '/salud_sensores.csv');
$rutaCsvLecturas = $basePythonDir . '/datos/lecturas.csv';

$periodo = isset($_GET['periodo']) ? strtolower(trim((string)$_GET['periodo'])) : '7d';
if (!in_array($periodo, ['24h', '7d', '30d', 'todo'], true)) {
    $periodo = '7d';
}

if (!is_readable($rutaCsvSalud)) {
    http_response_code(404);
    echo json_encode([
        "error" => "No se encontró salud_sensores.csv",
        "ruta_buscada" => $rutaCsvSalud
    ]);
    exit;
}

function leerCsvAsociativo(string $ruta): array {
    if (!is_readable($ruta)) {
        return [];
    }
    $h = fopen($ruta, 'r');
    if ($h === false) {
        return [];
    }
    $headers = fgetcsv($h);
    if ($headers === false) {
        fclose($h);
        return [];
    }
    $headers = array_map(fn($col) => trim((string)$col), $headers);
    $filas = [];
    while (($row = fgetcsv($h)) !== false) {
        if (count($row) !== count($headers)) {
            continue;
        }
        $filas[] = array_combine($headers, $row);
    }
    fclose($h);
    return $filas;
}

function toFloatOrNull($val): ?float {
    if ($val === null || $val === '') {
        return null;
    }
    $s = str_replace(',', '.', trim((string)$val));
    if (!is_numeric($s)) {
        return null;
    }
    $f = (float)$s;
    return is_finite($f) ? $f : null;
}

function semaforoEstado(?float $puntaje): array {
    if ($puntaje === null) {
        return ['texto' => 'Sin datos', 'color' => 'secondary', 'badge' => 'badge-secondary', 'hex' => '#858796'];
    }
    if ($puntaje >= 80) {
        return ['texto' => 'Saludable', 'color' => 'success', 'badge' => 'badge-success', 'hex' => '#1cc88a'];
    }
    if ($puntaje >= 50) {
        return ['texto' => 'En observación', 'color' => 'warning', 'badge' => 'badge-warning', 'hex' => '#f6c23e'];
    }
    return ['texto' => 'Crítico', 'color' => 'danger', 'badge' => 'badge-danger', 'hex' => '#e74a3b'];
}

function calcularSaludVariable(array $filasSensor, string $campo, float $minLim, float $maxLim, float $maxPorMin, float $umbralStd): float {
    $ventana = array_slice($filasSensor, -30);
    if (empty($ventana)) {
        return 0.0;
    }

    $total = count($ventana);
    $imposibles = 0;
    $nulos = 0;
    $validos = [];
    $fechasValidas = [];

    foreach ($ventana as $f) {
        $ts = isset($f['fecha']) ? strtotime((string)$f['fecha']) : false;
        $v = isset($f[$campo]) ? toFloatOrNull($f[$campo]) : null;
        if ($v === null) {
            $nulos++;
        } else {
            if ($v < $minLim || $v > $maxLim) {
                $imposibles++;
            }
            $validos[] = $v;
            $fechasValidas[] = $ts;
        }
    }

    $errImposibles = $imposibles / $total;
    $pImposibles = max(0.0, 1.0 - ($errImposibles / 0.10)) * 100.0;

    $errNan = $nulos / $total;
    $pNan = max(0.0, 1.0 - ($errNan / 0.30)) * 100.0;

    $congelado = false;
    if (count($validos) >= 5) {
        $ult5 = array_slice($validos, -5);
        $congelado = count(array_unique(array_map(fn($x) => round($x, 4), $ult5))) === 1;
    }

    $saltos = [];
    $saltosImposibles = 0;
    $saltosEvaluados = 0;
    for ($i = 1; $i < count($validos); $i++) {
        $diffVal = abs($validos[$i] - $validos[$i - 1]);
        $saltos[] = $diffVal;

        if ($fechasValidas[$i] !== false && $fechasValidas[$i - 1] !== false && $fechasValidas[$i] > $fechasValidas[$i - 1]) {
            $minutos = ($fechasValidas[$i] - $fechasValidas[$i - 1]) / 60.0;
            if ($minutos > 0) {
                $saltosEvaluados++;
                $maxSalto = $minutos * $maxPorMin;
                if ($diffVal > $maxSalto) {
                    $saltosImposibles++;
                }
            }
        }
    }

    if ($saltosEvaluados > 0) {
        $errSaltos = $saltosImposibles / $saltosEvaluados;
        $pSaltos = max(0.0, 1.0 - ($errSaltos / 0.20)) * 100.0;
    } else {
        $pSaltos = count($validos) > 0 ? 100.0 : 0.0;
    }

    if ($congelado || count($saltos) === 0) {
        $pRuido = 0.0;
    } else {
        $media = array_sum($saltos) / count($saltos);
        $var = 0.0;
        foreach ($saltos as $s) {
            $var += pow($s - $media, 2);
        }
        $std = sqrt($var / count($saltos));
        $pRuido = max(0.0, 1.0 - ($std / $umbralStd)) * 100.0;
    }

    $puntajeVariable = (0.35 * $pImposibles) + (0.25 * $pSaltos) + (0.25 * $pNan) + (0.15 * $pRuido);
    return round(max(0.0, min(100.0, $puntajeVariable)), 2);
}

$filasSalud = leerCsvAsociativo($rutaCsvSalud);
if (empty($filasSalud)) {
    http_response_code(500);
    echo json_encode(["error" => "salud_sensores.csv está vacío o sin formato válido"]);
    exit;
}

$filaSalud = $filasSalud[0];
$sensorId = trim((string)($filaSalud['sensor_id'] ?? 'S001'));

$todasLecturas = leerCsvAsociativo($rutaCsvLecturas);
$lecturasSensor = array_values(array_filter($todasLecturas, function ($r) use ($sensorId) {
    return trim((string)($r['sensor_id'] ?? '')) === $sensorId;
}));

usort($lecturasSensor, function ($a, $b) {
    $ta = strtotime((string)($a['fecha'] ?? ''));
    $tb = strtotime((string)($b['fecha'] ?? ''));
    return ($ta ?: 0) <=> ($tb ?: 0);
});

// Filtrar lecturas según el período solicitado (anclado a la última lectura del sensor para que funcione con datos históricos/prueba)
$ultimaTs = false;
foreach (array_reverse($lecturasSensor) as $f) {
    $t = strtotime((string)($f['fecha'] ?? ''));
    if ($t !== false) {
        $ultimaTs = $t;
        break;
    }
}

$lecturasFiltradas = $lecturasSensor;
if ($ultimaTs !== false && $periodo !== 'todo') {
    $segundosLimite = match ($periodo) {
        '24h' => 24 * 3600,
        '7d'  => 7 * 86400,
        '30d' => 30 * 86400,
        default => null
    };
    if ($segundosLimite !== null) {
        $corte = $ultimaTs - $segundosLimite;
        $lecturasFiltradas = array_values(array_filter($lecturasSensor, function ($f) use ($corte) {
            $t = strtotime((string)($f['fecha'] ?? ''));
            return $t !== false && $t >= $corte;
        }));
        if (empty($lecturasFiltradas)) {
            $lecturasFiltradas = array_slice($lecturasSensor, -24);
        }
    }
}

$saludGeneral = toFloatOrNull($filaSalud['salud'] ?? null);
$diasSinDatos = toFloatOrNull($filaSalud['dias_sin_datos'] ?? null);
$ultimaLectura = trim((string)($filaSalud['ultima_lectura'] ?? ''));
$calculadoEl = trim((string)($filaSalud['calculado_el'] ?? ''));

$pMedidas = toFloatOrNull($filaSalud['medidas_imposibles'] ?? null);
$pSaltos = toFloatOrNull($filaSalud['saltos_imposibles'] ?? null);
$pNan = toFloatOrNull($filaSalud['porcentaje_nan'] ?? null);
$pRuido = toFloatOrNull($filaSalud['ruido_std'] ?? null);
$pEdad = toFloatOrNull($filaSalud['edad'] ?? null);

$saludTemp = calcularSaludVariable($lecturasFiltradas, 'temperatura', 0.0, 27.0, 1.2, 5.0);
$saludHum = calcularSaludVariable($lecturasFiltradas, 'humedad', 0.0, 100.0, 6.0, 15.0);

// Detectar sensor congelado en las últimas 5 lecturas válidas del historial
$congelado = false;
foreach (['temperatura', 'humedad'] as $campo) {
    $vals = [];
    foreach ($lecturasSensor as $f) {
        $v = toFloatOrNull($f[$campo] ?? null);
        if ($v !== null) {
            $vals[] = round($v, 4);
        }
    }
    if (count($vals) >= 5) {
        $ult5 = array_slice($vals, -5);
        if (count(array_unique($ult5)) === 1) {
            $congelado = true;
            break;
        }
    }
}

// Series físicas según el período (limitamos a máx 120 puntos para mantener la gráfica fluida)
$muestraFisica = array_slice($lecturasFiltradas, -120);
$incluirFecha = in_array($periodo, ['7d', '30d', 'todo'], true);
$labelsFisicas = [];
$serieTemp = [];
$serieHum = [];
foreach ($muestraFisica as $f) {
    $ts = strtotime((string)($f['fecha'] ?? ''));
    if ($ts) {
        $labelsFisicas[] = $incluirFecha ? date('d/m H:i', $ts) : date('H:i', $ts);
    } else {
        $labelsFisicas[] = (string)($f['fecha'] ?? '');
    }
    $serieTemp[] = toFloatOrNull($f['temperatura'] ?? null);
    $serieHum[] = toFloatOrNull($f['humedad'] ?? null);
}

// Evolución de salud según el período:
// - En '24h', agrupamos por bloques de 4 horas dentro del período filtrado
// - En '7d', '30d' o 'todo', agrupamos por día
$labelsEvolucion = [];
$serieEvolucion = [];

if ($periodo === '24h') {
    $porBloque = [];
    foreach ($lecturasFiltradas as $f) {
        $ts = strtotime((string)($f['fecha'] ?? ''));
        if ($ts === false) continue;
        $bloqueStart = (int)(floor($ts / (4 * 3600)) * (4 * 3600));
        $porBloque[$bloqueStart][] = $f;
    }
    ksort($porBloque);
    foreach ($porBloque as $bTs => $filasBloque) {
        $dTemp = calcularSaludVariable($filasBloque, 'temperatura', 0.0, 27.0, 1.2, 5.0);
        $dHum = calcularSaludVariable($filasBloque, 'humedad', 0.0, 100.0, 6.0, 15.0);
        $labelsEvolucion[] = date('H:i', $bTs);
        $serieEvolucion[] = round(($dTemp + $dHum) / 2.0, 1);
    }
} else {
    $porDia = [];
    foreach ($lecturasFiltradas as $f) {
        $ts = strtotime((string)($f['fecha'] ?? ''));
        if ($ts === false) continue;
        $diaKey = date('Y-m-d', $ts);
        $porDia[$diaKey][] = $f;
    }
    ksort($porDia);
    $limiteDias = ($periodo === '30d') ? 30 : (($periodo === '7d') ? 7 : null);
    $keys = array_keys($porDia);
    if ($limiteDias !== null) {
        $keys = array_slice($keys, -$limiteDias);
    }
    foreach ($keys as $diaKey) {
        $filasDia = $porDia[$diaKey];
        $dTemp = calcularSaludVariable($filasDia, 'temperatura', 0.0, 27.0, 1.2, 5.0);
        $dHum = calcularSaludVariable($filasDia, 'humedad', 0.0, 100.0, 6.0, 15.0);
        $tsDia = strtotime($diaKey);
        $labelsEvolucion[] = $tsDia ? date('d M', $tsDia) : $diaKey;
        $serieEvolucion[] = round(($dTemp + $dHum) / 2.0, 1);
    }
}

if (empty($serieEvolucion) && $saludGeneral !== null) {
    $labelsEvolucion[] = $ultimaLectura ?: 'Actual';
    $serieEvolucion[] = round($saludGeneral, 1);
}

$componentes = [
    [
        'metrica' => 'Medidas imposibles',
        'puntaje' => $pMedidas !== null ? round($pMedidas, 0) : null,
        'estado' => semaforoEstado($pMedidas)
    ],
    [
        'metrica' => 'Saltos imposibles',
        'puntaje' => $pSaltos !== null ? round($pSaltos, 0) : null,
        'estado' => semaforoEstado($pSaltos)
    ],
    [
        'metrica' => 'Datos faltantes',
        'puntaje' => $pNan !== null ? round($pNan, 0) : null,
        'estado' => semaforoEstado($pNan)
    ],
    [
        'metrica' => 'Ruido',
        'puntaje' => $pRuido !== null ? round($pRuido, 0) : null,
        'estado' => semaforoEstado($pRuido)
    ],
    [
        'metrica' => 'Antigüedad',
        'puntaje' => $pEdad !== null ? round($pEdad, 0) : null,
        'estado' => semaforoEstado($pEdad)
    ],
];

$eventos = [];
$refFecha = $ultimaLectura ?: ($calculadoEl ?: date('Y-m-d H:i'));

if ($congelado) {
    $eventos[] = [
        'fecha' => $refFecha,
        'titulo' => 'Sensor congelado',
        'detalle' => 'Se detectaron 5 o más lecturas válidas consecutivas con exactamente el mismo valor.',
        'tipo' => 'danger'
    ];
}
if ($diasSinDatos !== null && $diasSinDatos > 1.0) {
    $eventos[] = [
        'fecha' => $refFecha,
        'titulo' => 'Lecturas desactualizadas',
        'detalle' => 'El sensor lleva ' . round($diasSinDatos, 2) . ' días sin reportar nuevas lecturas.',
        'tipo' => 'warning'
    ];
}
if ($pSaltos !== null && $pSaltos < 80) {
    $eventos[] = [
        'fecha' => $refFecha,
        'titulo' => 'Saltos anómalos',
        'detalle' => 'Variaciones entre lecturas consecutivas redujeron el puntaje de saltos a ' . round($pSaltos, 1) . '/100.',
        'tipo' => 'warning'
    ];
}
if ($pRuido !== null && $pRuido < 80) {
    $eventos[] = [
        'fecha' => $refFecha,
        'titulo' => 'Ruido elevado',
        'detalle' => 'La dispersión de los cambios consecutivos ubicó el puntaje de ruido en ' . round($pRuido, 1) . '/100.',
        'tipo' => 'warning'
    ];
}
if ($pMedidas !== null && $pMedidas < 80) {
    $eventos[] = [
        'fecha' => $refFecha,
        'titulo' => 'Medidas fuera de rango',
        'detalle' => 'Se registraron lecturas fuera del rango esperado; puntaje en ' . round($pMedidas, 1) . '/100.',
        'tipo' => 'danger'
    ];
}
if (empty($eventos)) {
    $eventos[] = [
        'fecha' => $refFecha,
        'titulo' => 'Evaluación estable',
        'detalle' => 'Sin anomalías críticas detectadas en la última evaluación del sensor.',
        'tipo' => 'success'
    ];
}

echo json_encode([
    "ok" => true,
    "periodo" => $periodo,
    "sensor_id" => $sensorId,
    "ultima_actualizacion" => $calculadoEl ?: ($ultimaLectura ?: '--'),
    "ultima_lectura" => $ultimaLectura ?: '--',
    "dias_sin_datos" => $diasSinDatos,
    "salud_general" => [
        "puntaje" => $saludGeneral,
        "semaforo" => semaforoEstado($saludGeneral)
    ],
    "salud_temperatura" => [
        "puntaje" => $saludTemp,
        "semaforo" => semaforoEstado($saludTemp)
    ],
    "salud_humedad" => [
        "puntaje" => $saludHum,
        "semaforo" => semaforoEstado($saludHum)
    ],
    "sensor_congelado" => $congelado,
    "evolucion" => [
        "labels" => $labelsEvolucion,
        "valores" => $serieEvolucion
    ],
    "fisicas" => [
        "labels" => $labelsFisicas,
        "temperatura" => $serieTemp,
        "humedad" => $serieHum
    ],
    "componentes" => $componentes,
    "eventos" => $eventos
], JSON_UNESCAPED_UNICODE);