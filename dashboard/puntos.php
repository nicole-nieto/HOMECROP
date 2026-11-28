<?php
/**
 * Gestión de puntos de medición.
 *
 * Esta página permite a un administrador listar, crear, editar y eliminar
 * puntos de monitoreo (sensores o ubicaciones). Cada punto puede estar
 * asociado a un usuario (por nombre), tener identificadores de sensor
 * (n_temp y n_hum) y una descripción.
 *
 * Se apoya en un script de backend en bd/puntos.php y un script
 * JavaScript (js/puntos.js) para manejar las acciones mediante AJAX.
 */

require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';
// Solo permitir acceso a administradores
require_admin();
// Conexiones a las bases de datos
require_once 'bd/conexion.php';
require_once 'bd/conexion_login.php';

$dbCrud  = Conexion::Conectar();
$dbLogin = ConexionLogin::Conectar();

// Obtener lista de puntos existentes (limitar a 200 para no saturar la página)
try {
    $puntos = $dbCrud->query("SELECT id, nombre, usuario, n_temp, n_hum, descripcion FROM puntos ORDER BY id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $puntos = [];
}

// Obtener lista de usuarios para asociar a puntos
try {
    $usuariosLista = $dbLogin->query("SELECT usuario FROM usuarios ORDER BY usuario")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $usuariosLista = [];
}
?>

<div class="container">
    <h1>Puntos de medición
        <i class="fas fa-question-circle text-primary ml-2" data-toggle="tooltip" data-placement="right"
           title="Gestione los puntos o sensores desde los que se reciben lecturas. Puede asignar un usuario, códigos de sensor y una descripción."></i>
    </h1>
    <p>Desde aquí puede crear, editar o eliminar puntos de medición. Los cambios afectan a la tabla <code>puntos</code> utilizada para asociar lecturas a ubicaciones o dispositivos.</p>
    <div class="row mb-3">
        <div class="col-lg-12">
            <button id="btnNuevoPunto" type="button" class="btn btn-success">Nuevo punto</button>
        </div>
    </div>
    <div class="row">
        <div class="col-lg-12">
            <div class="table-responsive">
                <table id="tablaPuntos" class="table table-striped table-bordered table-condensed" style="width:100%">
                    <thead class="text-center">
                        <tr>
                            <th>Id</th>
                            <th>Nombre</th>
                            <th>Usuario</th>
                            <th>Nº Temp</th>
                            <th>Nº Hum</th>
                            <th>Descripción</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($puntos as $p) { ?>
                            <tr>
                                <td><?= htmlspecialchars($p['id'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?= htmlspecialchars($p['nombre'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?= htmlspecialchars($p['usuario'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?= htmlspecialchars($p['n_temp'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?= htmlspecialchars($p['n_hum'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?= htmlspecialchars($p['descripcion'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal para CRUD de puntos -->
<div class="modal fade" id="modalPunto" tabindex="-1" role="dialog" aria-labelledby="modalPuntoLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalPuntoLabel"></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="formPunto">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="nombrePunto" class="col-form-label">Nombre del punto:</label>
                        <input type="text" class="form-control" id="nombrePunto" required>
                    </div>
                    <div class="form-group">
                        <label for="usuarioPunto" class="col-form-label">Usuario asignado:</label>
                        <select id="usuarioPunto" class="form-control">
                            <option value="" selected>-- Sin asignar --</option>
                            <?php foreach ($usuariosLista as $u) { ?>
                                <option value="<?= htmlspecialchars($u['usuario'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <?= htmlspecialchars($u['usuario'], ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="nTempPunto" class="col-form-label">Número de Temperatura:</label>
                        <input type="number" class="form-control" id="nTempPunto" min="0">
                    </div>
                    <div class="form-group">
                        <label for="nHumPunto" class="col-form-label">Número de Humedad:</label>
                        <input type="number" class="form-control" id="nHumPunto" min="0">
                    </div>
                    <div class="form-group">
                        <label for="descripcionPunto" class="col-form-label">Descripción:</label>
                        <textarea id="descripcionPunto" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-dismiss="modal">Cancelar</button>
                    <button type="submit" id="btnGuardarPunto" class="btn btn-dark">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once "vistas/parte_inferior.php"; ?>

<!-- Script específico para gestionar puntos -->
<script src="js/puntos.js"></script>
