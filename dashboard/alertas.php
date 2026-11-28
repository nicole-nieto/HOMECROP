<?php
/**
 * Historial de alertas
 *
 * Esta página permite a los administradores y usuarios ver un listado
 * de las alertas generadas por lecturas fuera de rango. Las alertas
 * se registran en la tabla audit_logs con tipo 'ALERTA' mediante la
 * función log_event() en api/ingesta.php. Los administradores pueden
 * filtrar por rango de fechas y exportar el historial a CSV.
 */

require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';
require_admin();
?>

<div class="container">
    <h1>Historial de alertas
        <i class="fas fa-question-circle text-primary ml-2" data-toggle="tooltip" data-placement="right"
           title="Listado de todas las alertas generadas cuando una lectura quedó fuera de los rangos configurados."></i>
    </h1>
    <?php
    // Conectar a la base principal y obtener las alertas recientes
    include_once 'bd/conexion.php';
    $db = Conexion::Conectar();
    $data = [];
    try {
        // Seleccionar las últimas 100 alertas
        $stmt = $db->query("SELECT id, tabla_afectada, registro_id, descripcion, ocurrido_el, usuario FROM audit_logs WHERE tipo = 'ALERTA' ORDER BY id DESC LIMIT 100");
        $data = $stmt->fetchAll();
    } catch (Exception $e) {
        $data = [];
    }
    ?>
    <!-- Formulario para exportar alertas a CSV -->
    <div class="mb-3">
        <form id="formExportAlertas" class="form-inline">
            <label class="mr-2">Desde</label>
            <input id="alertasDesde" type="date" class="form-control mr-2" value="<?php echo date('Y-m-d', strtotime('-30 days')); ?>" />
            <label class="mr-2">Hasta</label>
            <input id="alertasHasta" type="date" class="form-control mr-2" value="<?php echo date('Y-m-d'); ?>" />
            <button id="btnExportAlertas" class="btn btn-outline-primary">Exportar CSV</button>
        </form>
    </div>
    <div class="table-responsive">
        <table id="tablaAlertas" class="table table-striped table-bordered" style="width:100%">
            <thead>
                <tr>
                    <th>Id</th>
                    <th>Tabla</th>
                    <th>Registro</th>
                    <th>Descripción</th>
                    <th>Ocurrido</th>
                    <th>Usuario</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($data as $d) { ?>
                    <tr>
                        <td><?= $d['id']; ?></td>
                        <td><?= $d['tabla_afectada']; ?></td>
                        <td><?= $d['registro_id']; ?></td>
                        <td><?= htmlspecialchars($d['descripcion'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?= $d['ocurrido_el']; ?></td>
                        <td><?= $d['usuario']; ?></td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once "vistas/parte_inferior.php"; ?>
<script>
$(document).ready(function() {
    // Inicializar DataTable
    $("#tablaAlertas").DataTable({
        language: {
            lengthMenu: "Mostrar _MENU_",
            zeroRecords: "Sin resultados",
            info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
            infoEmpty: "Mostrando 0 a 0 de 0 registros",
            infoFiltered: "(filtrado de _MAX_ registros)",
            sSearch: "Buscar:"
        }
    });

    // Exportar a CSV
    $("#formExportAlertas").on('submit', function(e) {
        e.preventDefault();
        var desde = $("#alertasDesde").val();
        var hasta = $("#alertasHasta").val();
        var url = 'bd/export_alertas_csv.php?desde=' + encodeURIComponent(desde) + '&hasta=' + encodeURIComponent(hasta);
        window.location = url;
    });
});
</script>