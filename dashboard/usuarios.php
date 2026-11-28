<?php
require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';
require_admin();
?>

<div class="container">
    <h1>Usuarios
        <i class="fas fa-question-circle text-primary ml-2" data-toggle="tooltip" data-placement="right"
           title="Listado de usuarios registrados. Sólo se muestran los campos principales."></i>
    </h1>
    <?php
    // Utiliza una conexión separada para la base de datos de login
    require_once 'bd/conexion_login.php';
    $db = ConexionLogin::Conectar();
    // Selecciona algunas columnas comunes; determina dinámicamente las columnas existentes
    $colPreferidas = ['id', 'nombre', 'usuario', 'rol', 'estado', 'created_at'];
    $colsExistentes = [];
    try {
        $desc = $db->query("DESCRIBE usuarios")->fetchAll();
        foreach ($desc as $col) {
            $colsExistentes[] = $col['Field'];
        }
    } catch (Exception $e) {
        $colsExistentes = [];
    }
    $seleccionadas = [];
    foreach ($colPreferidas as $col) {
        if (in_array($col, $colsExistentes)) {
            $seleccionadas[] = $col;
        }
    }
    if (empty($seleccionadas)) {
        // Si no hay columnas conocidas, al menos seleccionar id y usuario si existen
        if (in_array('id', $colsExistentes)) $seleccionadas[] = 'id';
        if (in_array('usuario', $colsExistentes)) $seleccionadas[] = 'usuario';
    }
    $sql = "SELECT " . implode(',', $seleccionadas) . " FROM usuarios LIMIT 200";
    $data = [];
    try {
        $data = $db->query($sql)->fetchAll();
    } catch (Exception $e) {
        $data = [];
    }
    ?>
    <div class="table-responsive">
        <table id="tablaUsuarios" class="table table-striped table-bordered" style="width:100%">
            <thead>
                <tr>
                    <?php foreach ($seleccionadas as $col) { ?>
                        <th><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $col)), ENT_QUOTES, 'UTF-8'); ?></th>
                    <?php } ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($data as $row) { ?>
                    <tr>
                        <?php foreach ($seleccionadas as $col) { ?>
                            <?php if (strtolower($col) === 'password' || strtolower($col) === 'clave') { ?>
                                <td>********</td>
                            <?php } else { ?>
                                <td><?= htmlspecialchars($row[$col], ENT_QUOTES, 'UTF-8'); ?></td>
                            <?php } ?>
                        <?php } ?>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once "vistas/parte_inferior.php"; ?>
<script>
$(document).ready(function() {
    $("#tablaUsuarios").DataTable({
        language: {
            lengthMenu: "Mostrar _MENU_",
            zeroRecords: "Sin resultados",
            info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
            infoEmpty: "Mostrando 0 a 0 de 0 registros",
            infoFiltered: "(filtrado de _MAX_ registros)",
            sSearch: "Buscar:"
        }
    });
});
</script>