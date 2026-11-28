<?php
/**
 * Página de perfil de usuario.
 *
 * Muestra información básica de la cuenta del usuario actual,
 * como el nombre de usuario y el rol. No permite editar datos
 * sensibles directamente; para cambios de contraseña u otros
 * detalles, contacte al administrador del sistema.
 */

require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';

// Obtener usuario actual
$username = '';
$rol = 'Usuario';
if (isset($_SESSION['s_usuario']) && is_array($_SESSION['s_usuario'])) {
    $username = $_SESSION['s_usuario']['usuario'] ?? '';
} else {
    $username = $_SESSION['s_usuario'] ?? '';
}
if (is_admin()) {
    $rol = 'Administrador';
}
?>
<div class="container">
    <h1>Perfil de usuario
        <i class="fas fa-question-circle text-primary ml-2" data-toggle="tooltip" data-placement="right"
           title="Información básica de su cuenta de usuario."></i>
    </h1>
    <p class="text-muted">Consulte sus datos de acceso y rol asignado. Para modificar su contraseña u otros datos, contacte al administrador.</p>
    <div class="card mb-4">
        <div class="card-body">
            <h5 class="card-title">Datos de la cuenta</h5>
            <p><strong>Nombre de usuario:</strong> <?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?></p>
            <p><strong>Rol:</strong> <?= $rol; ?></p>
        </div>
    </div>
</div>
<?php require_once "vistas/parte_inferior.php"; ?>