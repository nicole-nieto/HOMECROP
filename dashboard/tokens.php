<?php
/**
 * Página de administración de tokens para el API.
 *
 * Permite a los administradores generar, editar y eliminar tokens
 * que pueden utilizarse para asegurar el endpoint de ingesta u otros
 * servicios del proyecto. Cada token tiene un campo de descripción,
 * un indicador de estado (activo/inactivo) y una fecha de creación.
 *
 * Depende de un backend en bd/tokens.php y de un script
 * JavaScript en js/tokens.js para el manejo dinámico mediante AJAX.
 */

require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';
require_admin();

// Conectar a la base de datos principal (crud_2019) para gestionar tokens
require_once 'bd/conexion.php';
$db = Conexion::Conectar();

if (empty($_SESSION['csrf_tokens'])) {
    $_SESSION['csrf_tokens'] = bin2hex(random_bytes(32));
}

$tokens = $db->query("SELECT id, token_prefix, descripcion, activo,
    DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') AS creado
    FROM api_tokens ORDER BY id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="container">
    <h1>Gestión de tokens
        <i class="fas fa-question-circle text-primary ml-2" data-toggle="tooltip" data-placement="right"
           title="Administre tokens para proteger sus servicios de ingesta y API."></i>
    </h1>
    <p>Desde aquí puede crear, editar o eliminar tokens para su API. Utilice estos tokens en sus dispositivos o integraciones para autenticar las solicitudes al servidor.</p>
    <div id="tokenNotice" class="alert alert-warning d-none" role="alert">
        Copia y guarda este token ahora. Por seguridad no volverá a mostrarse.
        <div class="input-group mt-2">
            <input id="newTokenValue" class="form-control" type="text" readonly>
            <div class="input-group-append"><button id="copyNewToken" class="btn btn-outline-secondary" type="button">Copiar</button></div>
        </div>
    </div>
    <input id="csrfToken" type="hidden" value="<?= htmlspecialchars($_SESSION['csrf_tokens'], ENT_QUOTES, 'UTF-8') ?>">
    <div class="row mb-3">
        <div class="col-lg-12">
            <button id="btnNuevoToken" type="button" class="btn btn-success">Nuevo token</button>
        </div>
    </div>
    <div class="row">
        <div class="col-lg-12">
            <div class="table-responsive">
                <table id="tablaTokens" class="table table-striped table-bordered" style="width:100%">
                    <thead class="text-center">
                        <tr>
                            <th>ID</th>
                            <th>Token</th>
                            <th>Descripción</th>
                            <th>Estado</th>
                            <th>Creado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tokens as $t) { ?>
                            <tr>
                                <td><?= htmlspecialchars($t['id'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($t['token_prefix'], ENT_QUOTES, 'UTF-8') ?>…</td>
                                <td><?= htmlspecialchars($t['descripcion'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= ($t['activo'] ? 'Activo' : 'Inactivo') ?></td>
                                <td><?= htmlspecialchars($t['creado'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal para crear/editar token -->
    <div class="modal fade" id="modalToken" tabindex="-1" role="dialog" aria-labelledby="modalTokenLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTokenLabel">Nuevo token</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form id="formToken">
                    <div class="modal-body">
                        <input type="hidden" id="tokenId">
                        <div class="form-group">
                            <label for="descripcion" class="col-form-label">Descripción:</label>
                            <input type="text" class="form-control" id="descripcion">
                        </div>
                        <div class="form-group">
                            <label for="activo" class="col-form-label">Estado:</label>
                            <select id="activo" class="form-control">
                                <option value="1">Activo</option>
                                <option value="0">Inactivo</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once "vistas/parte_inferior.php"; ?>

<!-- Scripts específicos -->
<script src="js/tokens.js"></script>
