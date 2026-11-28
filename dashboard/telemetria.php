<?php
/**
 * Vista de telemetría detallada.
 *
 * Muestra un resumen diario con el primer registro del día y el total de lecturas.
 * Permite abrir un modal para ver todas las lecturas de la fecha seleccionada.
 * Sólo los administradores tienen acceso a esta página.
 */

require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';
// Ya no se exige rol de administrador para ver telemetría.
?>
<div class="container">
    <h1>Telemetría
        <i class="fas fa-question-circle text-primary ml-2" data-toggle="tooltip" data-placement="right"
           title="Muestra el primer registro de cada día y el total de lecturas. Use el botón Ver para ver todas las lecturas del día. Las primeras lecturas fuera de los rangos configurados se resaltan."></i>
    </h1>
    <p class="text-muted">Se muestra el primer registro de cada día y el total de lecturas. Use el botón <strong>Ver</strong> para consultar todas las lecturas del día.</p>
    <!-- Alerta para notificar cuando alguna lectura excede los rangos -->
    <div id="alertaTele" class="alert alert-danger" style="display:none;" role="alert"></div>
    <div class="table-responsive">
        <table id="tablaDias" class="table table-striped table-bordered" style="width:100%">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Primer registro</th>
                    <th>Primera Temp</th>
                    <th>Primera Humedad</th>
                    <th>Total lecturas</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>

    <!-- Modal para mostrar todas las lecturas de un día -->
    <div class="modal fade" id="modalEventos" tabindex="-1" role="dialog" aria-labelledby="modalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalLabel">Lecturas del día <span id="diaSel"></span></h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table id="tablaEventos" class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>Hora</th>
                                    <th>Temp (°C)</th>
                                    <th>N° Temp</th>
                                    <th>Humedad (%)</th>
                                    <th>N° Hum</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once "vistas/parte_inferior.php"; ?>

<script>
// Variables y funciones compartidas para las alertas
let alertSettings = {};

async function fetchAlertSettings() {
    try {
        const res = await fetch('bd/alert_settings.php?fn=get');
        const cfg = await res.json();
        alertSettings = {
            min_temp: cfg.min_temp !== null && cfg.min_temp !== '' ? parseFloat(cfg.min_temp) : null,
            max_temp: cfg.max_temp !== null && cfg.max_temp !== '' ? parseFloat(cfg.max_temp) : null,
            min_hum:  cfg.min_hum  !== null && cfg.min_hum  !== '' ? parseFloat(cfg.min_hum)  : null,
            max_hum:  cfg.max_hum  !== null && cfg.max_hum  !== '' ? parseFloat(cfg.max_hum)  : null
        };
    } catch (err) {
        console.error('Error al obtener configuración de alertas', err);
        alertSettings = { min_temp:null, max_temp:null, min_hum:null, max_hum:null };
    }
}

function isAlertReading(temp, hum) {
    let alerta = false;
    if (alertSettings.min_temp !== null && !isNaN(temp) && temp < alertSettings.min_temp) alerta = true;
    if (alertSettings.max_temp !== null && !isNaN(temp) && temp > alertSettings.max_temp) alerta = true;
    if (alertSettings.min_hum !== null && !isNaN(hum) && hum < alertSettings.min_hum) alerta = true;
    if (alertSettings.max_hum !== null && !isNaN(hum) && hum > alertSettings.max_hum) alerta = true;
    return alerta;
}

// Inicializar la vista de telemetría y aplicar resaltado de alertas
async function initTelemetria() {
    await fetchAlertSettings();
    // Tabla de días con resaltado de primeras lecturas fuera de rango
    const tablaDias = $('#tablaDias').DataTable({
        ajax: 'bd/telemetria_data.php?fn=list_days',
        columns: [
            { data: 'fecha' },
            { data: 'first_at' },
            { data: 'primera_temp' },
            { data: 'primera_hum' },
            { data: 'total' },
            { data: null, render: function(d) {
                return '<button class="btn btn-sm btn-info btnVer" data-fecha="' + d.fecha + '">Ver</button>';
            }}
        ],
        order: [[0, 'desc']],
        language: {
            lengthMenu: 'Mostrar _MENU_',
            zeroRecords: 'Sin resultados',
            info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
            infoEmpty: 'Mostrando 0 a 0 de 0 registros',
            infoFiltered: '(filtrado de _MAX_ registros)',
            sSearch: 'Buscar:'
        },
        rowCallback: function(row, data) {
            const t = parseFloat(data.primera_temp);
            const h = parseFloat(data.primera_hum);
            if (isAlertReading(t, h)) {
                // resaltar las celdas de temperatura y humedad
                $('td:eq(2)', row).addClass('text-danger font-weight-bold');
                $('td:eq(3)', row).addClass('text-danger font-weight-bold');
            }
        }
    });
    // Almacenar referencia a tabla de eventos para poder destruirla
    let tablaEventos;
    // Listener para abrir modal y cargar lecturas de un día
    $(document).on('click', '.btnVer', function() {
        const fecha = $(this).data('fecha');
        $('#diaSel').text(fecha);
        $('#modalEventos').modal('show');
        // Destruir instancia previa
        if (tablaEventos) {
            tablaEventos.destroy();
            $('#tablaEventos tbody').empty();
        }
        tablaEventos = $('#tablaEventos').DataTable({
            ajax: 'bd/telemetria_data.php?fn=events&fecha=' + encodeURIComponent(fecha),
            columns: [
                { data: 'ocurrio_el' },
                { data: 'temperatura' },
                { data: 'n_temp' },
                { data: 'humedad' },
                { data: 'n_hum' }
            ],
            order: [[0, 'asc']],
            language: {
                lengthMenu: 'Mostrar _MENU_',
                zeroRecords: 'Sin resultados',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
                infoEmpty: 'Mostrando 0 a 0 de 0 registros',
                infoFiltered: '(filtrado de _MAX_ registros)',
                sSearch: 'Buscar:'
            },
            rowCallback: function(row, data) {
                const t = parseFloat(data.temperatura);
                const h = parseFloat(data.humedad);
                if (isAlertReading(t, h)) {
                    $(row).addClass('table-danger');
                }
            }
        });
    });
}

// Ejecutar al cargar la página
initTelemetria();
</script>