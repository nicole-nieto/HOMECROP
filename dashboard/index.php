<?php
/**
 * Panel Diario
 *
 * Reemplaza el antiguo "Contenido principal". Muestra un resumen de las lecturas
 * del día actual (KPIs) y una tabla con las últimas 50 lecturas del día, con
 * actualización automática cada 10 segundos.  Permite a los administradores
 * generar el PDF del día actual con un clic.
 */

require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';
$es_admin = is_admin();
?>
<div class="container">
    <h1>Panel Diario
        <i class="fas fa-question-circle text-primary ml-2" data-toggle="tooltip" data-placement="right"
           title="Muestra un resumen de las lecturas del día actual y las últimas mediciones en tiempo real. Las lecturas que excedan los rangos configurados se resaltan y se avisa al usuario."></i>
    </h1>
    <p class="text-muted">Resumen de lecturas del día de hoy y últimas mediciones en tiempo real.</p>
    <!-- Mensaje de alerta para lecturas fuera de rango -->
    <div id="alertaRango" class="alert alert-danger" style="display:none;" role="alert"></div>

    <div class="row">
        <!-- Lecturas hoy -->
        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Lecturas Hoy</div>
                            <div id="kpiTotal" class="h5 mb-0 font-weight-bold text-gray-800">0</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-list fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Última Temp -->
        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Últ. Temp (°C)</div>
                            <div id="kpiTemp" class="h5 mb-0 font-weight-bold text-gray-800">—</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-thermometer-half fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Última Hum -->
        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Últ. Hum (%)</div>
                            <div id="kpiHum" class="h5 mb-0 font-weight-bold text-gray-800">—</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-tint fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Primera lectura -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Primera Lectura</div>
                            <div id="kpiFirst" class="h6 mb-0 font-weight-bold text-gray-800">—</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clock fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Última lectura -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Última Lectura</div>
                            <div id="kpiLast" class="h6 mb-0 font-weight-bold text-gray-800">—</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clock fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($es_admin): ?>
    <div class="mb-3">
        <button id="btnGenHoy" class="btn btn-primary">Generar PDF de hoy</button>
        <span class="text-muted ml-2">Se creará o actualizará el reporte del día actual.</span>
    </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Últimas lecturas de hoy</h5>
            <table id="tablaHoy" class="table table-striped table-bordered" style="width:100%">
                <thead>
                    <tr><th>Hora</th><th>Temp</th><th>N°T</th><th>Humedad</th><th>N°H</th></tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
<?php require_once "vistas/parte_inferior.php"; ?>

<script>
// Definir un stub de addAlert por si el script global de alertas aún no se ha cargado.
// Cuando el script de parte_inferior.php se cargue, este método será
// sobrescrito por una implementación que muestra notificaciones y agrega
// entradas al centro de alertas.  Definimos aquí para evitar errores
// 'addAlert is not a function' si cargarResumen lo invoca antes.
if (typeof window.addAlert !== 'function') {
    window.addAlert = function(msg) {
        // Simplemente registra en la consola cuando no hay implementación definida
        console.warn('addAlert stub:', msg);
    };
}
async function cargarResumen(){
    const r = await fetch('bd/telemetria_data.php?fn=today_summary');
    const j = await r.json();
    document.getElementById('kpiTotal').textContent = j.total || 0;
    document.getElementById('kpiTemp').textContent  = j.last_temp ?? '—';
    document.getElementById('kpiHum').textContent   = j.last_hum  ?? '—';
    document.getElementById('kpiFirst').textContent = j.first_at  ?? '—';
    document.getElementById('kpiLast').textContent  = j.last_at   ?? '—';
}

// Variables globales para configuración de alertas
let alertSettings = {};

// Último timestamp de lectura con alerta notificada, para evitar duplicados
let lastAlertTimestamp = null;

// Recuperar la configuración de alertas desde el backend
async function fetchAlertSettings() {
    try {
        const r = await fetch('bd/alert_settings.php?fn=get');
        const j = await r.json();
        // Asegurar que los valores sean numéricos o null
        alertSettings = {
            min_temp: j.min_temp !== null && j.min_temp !== '' ? parseFloat(j.min_temp) : null,
            max_temp: j.max_temp !== null && j.max_temp !== '' ? parseFloat(j.max_temp) : null,
            min_hum:  j.min_hum  !== null && j.min_hum  !== '' ? parseFloat(j.min_hum)  : null,
            max_hum:  j.max_hum  !== null && j.max_hum  !== '' ? parseFloat(j.max_hum)  : null
        };
    } catch (e) {
        console.error('Error al obtener configuración de alertas', e);
        alertSettings = { min_temp:null, max_temp:null, min_hum:null, max_hum:null };
    }
}

// Determina si una lectura está fuera de los rangos configurados
function isAlertReading(temp, hum) {
    let alerta = false;
    if (alertSettings.min_temp !== null && !isNaN(temp) && temp < alertSettings.min_temp) {
        alerta = true;
    }
    if (alertSettings.max_temp !== null && !isNaN(temp) && temp > alertSettings.max_temp) {
        alerta = true;
    }
    if (alertSettings.min_hum !== null && !isNaN(hum) && hum < alertSettings.min_hum) {
        alerta = true;
    }
    if (alertSettings.max_hum !== null && !isNaN(hum) && hum > alertSettings.max_hum) {
        alerta = true;
    }
    return alerta;
}

// Inicializar todo el panel una vez obtenida la configuración de alertas
async function initPanel() {
    await fetchAlertSettings();
    // Inicializar DataTable para últimas lecturas de hoy con callback de filas
    const tHoy = $("#tablaHoy").DataTable({
        ajax: "bd/telemetria_data.php?fn=today_recent",
        columns: [
            { data: "ocurrio_el" },
            { data: "temperatura" },
            { data: "n_temp" },
            { data: "humedad" },
            { data: "n_hum" }
        ],
        order: [[0, 'desc']],
        pageLength: 10,
        language: {
            sSearch: "Buscar:",
            lengthMenu: "Mostrar _MENU_",
            zeroRecords: "Sin lecturas",
            info: "Mostrando _START_ a _END_ de _TOTAL_ lecturas",
            infoEmpty: "Mostrando 0 a 0 de 0 lecturas",
            infoFiltered: "(filtrado de _MAX_ lecturas)"
        },
        rowCallback: function(row, data) {
            const t = parseFloat(data.temperatura);
            const h = parseFloat(data.humedad);
            if (isAlertReading(t, h)) {
                $(row).addClass('table-danger');
            }
        }
    });
    // Cargar el resumen inicial
    cargarResumen();
    // Actualizar resumen y tabla periódicamente
    setInterval(() => {
        tHoy.ajax.reload(null, false);
        cargarResumen();
    }, 10000);
    <?php if ($es_admin): ?>
    // Evento para generar PDF del día actual (sólo admins)
    document.getElementById('btnGenHoy').addEventListener('click', async () => {
        try {
            // Obtener la fecha para el reporte basada en los datos disponibles.  Consultar
            // la lista de días con lecturas para seleccionar el día más reciente
            // (ordenado de mayor a menor). Si no hay lecturas, usar la fecha actual.
            let f;
            try {
                const resDays = await fetch('bd/telemetria_data.php?fn=list_days');
                const daysJson = await resDays.json();
                if (daysJson && daysJson.data && daysJson.data.length > 0) {
                    f = daysJson.data[0].fecha;
                } else {
                    // Si no hay registros en la BD, utilizar la fecha actual en el cliente
                    f = new Date().toLocaleDateString('en-CA');
                }
            } catch (err) {
                console.warn('No se pudo obtener lista de días, usando fecha actual', err);
                f = new Date().toLocaleDateString('en-CA');
            }
            const params = new URLSearchParams({ fecha: f });
            const resp = await fetch('bd/reportes.php?fn=generate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: params.toString()
            });
            const j = await resp.json();
            if (j.ok) {
                alert('PDF generado');
            } else {
                alert(j.msg || 'No fue posible generar el PDF');
            }
        } catch (e) {
            console.error('Error al generar PDF', e);
            alert('No fue posible generar el PDF');
        }
    });
    <?php endif; ?>
}

// Sobrescribir cargarResumen para incluir evaluación de alerta
async function cargarResumen(){
    try {
        const r = await fetch('bd/telemetria_data.php?fn=today_summary');
        const j = await r.json();
        document.getElementById('kpiTotal').textContent = j.total || 0;
        document.getElementById('kpiTemp').textContent  = j.last_temp ?? '—';
        document.getElementById('kpiHum').textContent   = j.last_hum  ?? '—';
        document.getElementById('kpiFirst').textContent = j.first_at  ?? '—';
        document.getElementById('kpiLast').textContent  = j.last_at   ?? '—';
        // Evaluar la última lectura y mostrar alerta si está fuera de rango
        const alertaDiv = document.getElementById('alertaRango');
        // Convertir a numéricos para la comparación
        const t = j.last_temp !== null && j.last_temp !== undefined && j.last_temp !== '—' ? parseFloat(j.last_temp) : null;
        const h = j.last_hum  !== null && j.last_hum  !== undefined && j.last_hum  !== '—' ? parseFloat(j.last_hum)  : null;
        if (t !== null || h !== null) {
            if (isAlertReading(t, h)) {
                alertaDiv.textContent = 'La última lectura está fuera de los rangos configurados.';
                alertaDiv.style.display = '';
                // Notificar mediante toast y centro de alertas si es una nueva lectura
                if (j.last_at && j.last_at !== lastAlertTimestamp) {
                    const msg = 'Lectura fuera de rango: T=' + (t !== null ? t : '-') + '°C, H=' + (h !== null ? h : '-') + '%';
                    if (typeof window.addAlert === 'function') {
                        window.addAlert(msg);
                    }
                    lastAlertTimestamp = j.last_at;
                }
            } else {
                alertaDiv.style.display = 'none';
            }
        } else {
            alertaDiv.style.display = 'none';
        }
    } catch (e) {
        console.error('Error al cargar resumen', e);
    }
}

// Ejecutar la inicialización del panel al cargar la página
initPanel();
</script>