<?php
/**
 * Página de estadísticas en vivo.
 *
 * Muestra gráficas en tiempo real de las últimas 24 horas para temperatura y humedad.
 * No requiere rol de administrador: todos los usuarios pueden ver estadísticas.
 * El adaptador de tiempo de Chart.js se evita usando etiquetas simples de texto.
 */

require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';
?>
<div class="container">
    <h1>Estadísticas de Telemetría
        <i class="fas fa-question-circle text-primary ml-2" data-toggle="tooltip" data-placement="right"
           title="Muestra gráficas en vivo de las lecturas de temperatura y humedad de las últimas 24 horas. Las gráficas se actualizan automáticamente."></i>
    </h1>
    <p class="text-muted">Gráficas en vivo de las lecturas de temperatura y humedad. Se actualizan automáticamente cada 10 segundos. Las líneas punteadas rojas marcan los límites mínimo y máximo definidos en Configuración de Alertas. Sobre cada gráfica se muestra el resumen de las últimas 24 horas.</p>
    <div class="row">
        <div class="col-md-6 mb-4">
            <div class="card"><div class="card-body">
                <h5 class="card-title">Temperatura</h5>
                <div id="resTemp" class="small mb-3 text-gray-800">—</div>
                <canvas id="chartTemp" height="220"></canvas>
            </div></div>
        </div>
        <div class="col-md-6 mb-4">
            <div class="card"><div class="card-body">
                <h5 class="card-title">Humedad</h5>
                <div id="resHum" class="small mb-3 text-gray-800">—</div>
                <canvas id="chartHum" height="220"></canvas>
            </div></div>
        </div>
    </div>
</div>
<?php require_once "vistas/parte_inferior.php"; ?>
<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
let chartTemp=null, chartHum=null;
// Límites configurados en "Configuración de Alertas" (null = sin límite)
let limites = { min_temp:null, max_temp:null, min_hum:null, max_hum:null };

// Obtener los límites desde la tabla alert_settings
async function fetchLimites() {
    try {
        const res = await fetch('bd/alert_settings.php?fn=get');
        const cfg = await res.json();
        const num = v => (v !== null && v !== undefined && v !== '') ? parseFloat(v) : null;
        limites = {
            min_temp: num(cfg.min_temp),
            max_temp: num(cfg.max_temp),
            min_hum:  num(cfg.min_hum),
            max_hum:  num(cfg.max_hum)
        };
    } catch (e) {
        console.error('Error al obtener límites', e);
    }
}

// Línea horizontal punteada: el mismo valor repetido en todos los puntos
function limitDataset(label, value, n) {
    return {
        label: label + ' (' + value + ')',
        data: new Array(n).fill(value),
        borderColor: '#e74a3b',
        backgroundColor: '#e74a3b',
        borderDash: [6, 4],
        borderWidth: 1.5,
        pointRadius: 0,
        pointHoverRadius: 0,
        fill: false
    };
}

// Serie de lecturas más los límites que estén configurados
function buildDatasets(label, values, min, max) {
    const datasets = [{ label: label, data: values, borderColor: '#4e73df', backgroundColor: '#4e73df' }];
    if (max !== null) datasets.push(limitDataset('Límite máx', max, values.length));
    if (min !== null) datasets.push(limitDataset('Límite mín', min, values.length));
    return datasets;
}

// Resumen de 24 h calculado en SQL (null si falla, para no afectar las gráficas)
async function fetchResumen() {
    try {
        const res = await fetch('bd/telemetria_data.php?fn=resumen');
        return await res.json();
    } catch (e) {
        console.error('Error al obtener resumen', e);
        return null;
    }
}

// Mostrar mínimo, máximo, promedio y lecturas fuera de rango de una variable
function renderResumen(id, r, unidad) {
    const el = document.getElementById(id);
    const total = parseInt(r.total) || 0;
    if (total === 0) {
        el.innerHTML = '<span class="text-muted">Sin lecturas en las últimas 24 horas</span>';
        return;
    }
    const fmt = v => parseFloat(v).toFixed(1) + ' ' + unidad;
    let html = '<div>Mín <b>' + fmt(r.min) + '</b> &nbsp; Máx <b>' + fmt(r.max) + '</b> &nbsp; Prom <b>' + fmt(r.prom) + '</b></div>';
    if (r.lim_min === null && r.lim_max === null) {
        html += '<div class="text-muted">Fuera de rango: sin límites configurados</div>';
    } else {
        const bajo = parseInt(r.bajo) || 0;
        const alto = parseInt(r.alto) || 0;
        const fuera = bajo + alto;
        const pct = (fuera * 100 / total).toFixed(1);
        html += '<div class="font-weight-bold ' + (fuera > 0 ? 'text-danger' : 'text-success') + '">Fuera de rango: '
              + fuera + ' de ' + total + ' lecturas (' + pct + ' %)</div>';
        const bajoTxt = r.lim_min !== null ? '↓ ' + bajo + ' por debajo de ' + parseFloat(r.lim_min) : '↓ sin límite mínimo';
        const altoTxt = r.lim_max !== null ? '↑ ' + alto + ' por encima de ' + parseFloat(r.lim_max) : '↑ sin límite máximo';
        html += '<div class="text-muted">' + bajoTxt + ' &nbsp; ' + altoTxt + '</div>';
    }
    el.innerHTML = html;
}

// Convertir puntos a arrays de etiquetas y valores
function toSeries(points) {
    const labels = [];
    const temps = [];
    const hums = [];
    for (const p of points) {
        labels.push(p.ocurrio_el);
        temps.push(p.temperatura !== null ? parseFloat(p.temperatura) : null);
        hums.push(p.humedad !== null ? parseFloat(p.humedad) : null);
    }
    return { labels, temps, hums };
}

async function fetchSeries() {
    const res = await fetch('bd/telemetria_data.php?fn=series');
    const data = await res.json();
    return data.points || [];
}

async function updateCharts() {
    try {
        // Se consultan también los límites en cada ciclo para reflejar cambios de configuración
        const [pts, resumen] = await Promise.all([fetchSeries(), fetchResumen(), fetchLimites()]);
        if (resumen && resumen.temperatura) {
            renderResumen('resTemp', resumen.temperatura, '°C');
            renderResumen('resHum', resumen.humedad, '%');
        }
        const { labels, temps, hums } = toSeries(pts);
        const dsTemp = buildDatasets('°C', temps, limites.min_temp, limites.max_temp);
        const dsHum  = buildDatasets('%', hums, limites.min_hum, limites.max_hum);
        if (!chartTemp) {
            const ctxT = document.getElementById('chartTemp').getContext('2d');
            chartTemp = new Chart(ctxT, {
                type: 'line',
                data: { labels: labels, datasets: dsTemp },
                options: { scales:{ y:{ beginAtZero: false } }, plugins:{ legend:{ display: dsTemp.length > 1 } } }
            });
        } else {
            chartTemp.data.labels = labels;
            chartTemp.data.datasets = dsTemp;
            chartTemp.options.plugins.legend.display = dsTemp.length > 1;
            chartTemp.update('none');
        }
        if (!chartHum) {
            const ctxH = document.getElementById('chartHum').getContext('2d');
            chartHum = new Chart(ctxH, {
                type: 'line',
                data: { labels: labels, datasets: dsHum },
                options: { scales:{ y:{ beginAtZero: false } }, plugins:{ legend:{ display: dsHum.length > 1 } } }
            });
        } else {
            chartHum.data.labels = labels;
            chartHum.data.datasets = dsHum;
            chartHum.options.plugins.legend.display = dsHum.length > 1;
            chartHum.update('none');
        }
    } catch (e) {
        console.error('Error al actualizar estadísticas', e);
    }
}
// Inicial y periodicidad
updateCharts();
setInterval(updateCharts, 10000);
</script>