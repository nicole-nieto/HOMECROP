<?php
/**
 * Gestión completa de usuarios para el administrador.
 *
 * Esta página permite a un administrador listar, crear, editar y eliminar
 * usuarios de la base de datos de autenticación (login_2019.usuarios). Se
 * apoya en un script de backend en bd/users_admin.php y un script
 * JavaScript (js/usuarios_admin.js) para manejar las acciones mediante AJAX.
 */

require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';
require_admin();

// Conexión a la base de datos de login para obtener usuarios existentes
require_once 'bd/conexion_login.php';
$dbLogin = ConexionLogin::Conectar();

// Determinar las columnas disponibles y deseadas
$colPreferidas = ['id', 'usuario', 'rol', 'estado'];
$colsExistentes = [];
try {
    $desc = $dbLogin->query("DESCRIBE usuarios")->fetchAll();
    foreach ($desc as $c) {
        $colsExistentes[] = $c['Field'];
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
    if (in_array('id', $colsExistentes)) $seleccionadas[] = 'id';
    if (in_array('usuario', $colsExistentes)) $seleccionadas[] = 'usuario';
}

$sqlCols = implode(',', $seleccionadas);
$usuarios = [];
try {
    $usuarios = $dbLogin->query("SELECT $sqlCols FROM usuarios LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $usuarios = [];
}
?>

<div class="container">
    <h1>Gestionar usuarios
        <i class="fas fa-question-circle text-primary ml-2" data-toggle="tooltip" data-placement="right"
           title="Permite al administrador crear, editar y eliminar usuarios del sistema."></i>
    </h1>
    <p>Desde aquí puede crear, editar o eliminar usuarios. Los cambios afectan a la tabla de usuarios utilizada para el inicio de sesión.</p>
    <div class="row">
        <div class="col-lg-12">
            <button id="btnNuevoUsuario" type="button" class="btn btn-success">Nuevo usuario</button>
        </div>
    </div>
    <br>
    <div class="row">
        <div class="col-lg-12">
            <div class="table-responsive">
                <table id="tablaUsuariosAdmin" class="table table-striped table-bordered table-condensed" style="width:100%">
                    <thead class="text-center">
                        <tr>
                            <?php foreach ($seleccionadas as $c) { ?>
                                <th><?= htmlspecialchars(ucfirst(str_replace('_',' ', $c)), ENT_QUOTES, 'UTF-8'); ?></th>
                            <?php } ?>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usuarios as $u) { ?>
                            <tr>
                                <?php foreach ($seleccionadas as $c) { ?>
                                    <td><?= htmlspecialchars($u[$c], ENT_QUOTES, 'UTF-8'); ?></td>
                                <?php } ?>
                                <td></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal para CRUD de usuarios -->
<div class="modal fade" id="modalUsuario" tabindex="-1" role="dialog" aria-labelledby="modalUsuarioLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalUsuarioLabel"></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="formUsuario">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="usuario" class="col-form-label">Usuario:</label>
                        <input type="text" class="form-control" id="usuario" required>
                    </div>
                    <div class="form-group">
                        <label for="password" class="col-form-label">Contraseña:</label>
                        <input type="password" class="form-control" id="password">
                        <small id="pwdHelp" class="form-text text-muted">Deje en blanco para no cambiar la contraseña al editar.</small>
                    </div>
                    <!-- Campo opcional para nombre completo si existe -->
                    <?php if (in_array('nombre', $colsExistentes)) { ?>
                    <div class="form-group">
                        <label for="nombre" class="col-form-label">Nombre:</label>
                        <input type="text" class="form-control" id="nombre">
                    </div>
                    <?php } ?>
                    <?php if (in_array('rol', $colsExistentes)) { ?>
                    <div class="form-group">
                        <label for="rol" class="col-form-label">Rol:</label>
                        <!-- Permitir seleccionar entre administrador y usuario. El valor almacenado debe coincidir con el
                             enumerado en la base de datos (admin/usuario). Los textos mostrados son más descriptivos. -->
                        <select id="rol" class="form-control">
                            <option value="admin">Administrador</option>
                            <option value="usuario">Usuario</option>
                        </select>
                    </div>
                    <?php } ?>
                    <?php if (in_array('estado', $colsExistentes)) { ?>
                    <div class="form-group">
                        <label for="estado" class="col-form-label">Estado:</label>
                        <select id="estado" class="form-control">
                            <option value="activo">Activo</option>
                            <option value="inactivo">Inactivo</option>
                        </select>
                    </div>
                    <?php } ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-dismiss="modal">Cancelar</button>
                    <button type="submit" id="btnGuardarUsuario" class="btn btn-dark">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once "vistas/parte_inferior.php"; ?>
<!-- Script específico para gestionar usuarios -->
<script src="js/usuarios_admin.js"></script>