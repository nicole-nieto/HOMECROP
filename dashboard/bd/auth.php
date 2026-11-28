<?php
/**
 * Funciones de autenticación y autorización.
 *
 * Permite determinar si el usuario actual tiene rol de administrador.
 * Se apoya en variables de sesión creadas durante el proceso de login.
 *
 * - is_admin(): devuelve true si el usuario tiene rol 'admin' o si su
 *   nombre de usuario es 'admin' cuando no hay columna de rol.
 * - require_admin(): redirige a la página principal si el usuario no es admin.
 */

// Iniciar la sesión si aún no está iniciada
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Comprueba si el usuario actual tiene privilegios de administrador.
 *
 * Devuelve true si existe la variable de sesión 's_rol' con valor
 * 'admin'. Si la variable de rol no está definida, considera
 * administrador al usuario cuyo nombre sea exactamente 'admin'.
 *
 * @return bool
 */
function is_admin(): bool {
    // Si existe rol, usarlo directamente
    if (isset($_SESSION['s_rol'])) {
        return strtolower((string)$_SESSION['s_rol']) === 'admin';
    }
    // Si no hay rol, considerar admin al usuario 'admin'
    if (isset($_SESSION['s_usuario'])) {
        return strtolower((string)$_SESSION['s_usuario']) === 'admin';
    }
    return false;
}

/**
 * Exige que el usuario sea administrador.
 *
 * Si el usuario no es admin, redirige a la página de inicio del dashboard.
 */
function require_admin(): void {
    if (!is_admin()) {
        header('Location: index.php');
        exit;
    }
}
