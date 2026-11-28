<?php
require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';
require_admin();
?>

<div class="container">
    <h1>Logs de auditoría
        <i class="fas fa-question-circle text-primary ml-2" data-toggle="tooltip" data-placement="right"
           title="Registro de operaciones realizadas en el sistema. Los administradores pueden filtrar y exportar los logs a CSV."></i>
    </h1>
    <?php
    // Conecta a la base de datos principal y selecciona las últimas 100 entradas.
    include_once 'bd/conexion.php';
    $db = Conexion::Conectar();
    // Filtrar por usuario si no es administrador
    if (is_admin()) {
        $stmt = $db->query("SELECT id, tipo, tabla_afectada, registro_id, descripcion, ocurrido_el, usuario FROM audit_logs ORDER BY id DESC LIMIT 100");
        $data = $stmt->fetchAll();
    } else {
        $usr = '';
        if (isset($_SESSION['s_usuario']) && is_array($_SESSION['s_usuario'])) {
            $usr = $_SESSION['s_usuario']['usuario'] ?? '';
        } else {
            $usr = $_SESSION['s_usuario'] ?? '';
        }
        $stmt = $db->prepare("SELECT id, tipo, tabla_afectada, registro_id, descripcion, ocurrido_el, usuario FROM audit_logs WHERE usuario = ? ORDER BY id DESC LIMIT 100");
        $stmt->execute([$usr]);
        $data = $stmt->fetchAll();
    }
    ?>
    <!-- Formulario para exportar logs a CSV -->
    <?php if (is_admin()) { ?>
    <div class="mb-3">
        <form id="formExportLogs" class="form-inline">
            <label class="mr-2">Desde</label>
            <input id="logsDesde" type="date" class="form-control mr-2" value="<?php echo date('Y-m-d', strtotime('-30 days')); ?>" />
            <label class="mr-2">Hasta</label>
            <input id="logsHasta" type="date" class="form-control mr-2" value="<?php echo date('Y-m-d'); ?>" />
            <button id="btnExportLogs" class="btn btn-outline-primary">Exportar CSV</button>
        </form>
    </div>
    <?php } ?>
    <div class="table-responsive">
        <table id="tablaLogs" class="table table-striped table-bordered" style="width:100%">
            <thead>
                <tr>
                    <th>Id</th>
                    <th>Tipo</th>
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
                        <td><?= $d['tipo']; ?></td>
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
    $("#tablaLogs").DataTable({
        language: {
            lengthMenu: "Mostrar _MENU_",
            zeroRecords: "Sin resultados",
            info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
            infoEmpty: "Mostrando 0 a 0 de 0 registros",
            infoFiltered: "(filtrado de _MAX_ registros)",
            sSearch: "Buscar:"
        }
    });

    // Exportar logs a CSV (solo admin)
    $("#formExportLogs").on('submit', function(e) {
        e.preventDefault();
        var desde = $("#logsDesde").val();
        var hasta = $("#logsHasta").val();
        // Construir URL al endpoint de exportación
        var url = 'bd/export_logs_csv.php?desde=' + encodeURIComponent(desde) + '&hasta=' + encodeURIComponent(hasta);
        window.location = url;
    });
});
</script>