<?php
/**
 * Página de configuración de usuario.
 *
 * En esta versión, no existen opciones de configuración personalizable.
 * Este apartado sirve como punto de partida para futuras extensiones,
 * como la selección de idioma, tema o preferencias de notificación.
 */

require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';
?>
<div class="container">
    <h1>Configuración
        <i class="fas fa-question-circle text-primary ml-2" data-toggle="tooltip" data-placement="right"
           title="Preferencias del usuario y ajustes generales. En futuras versiones podrá personalizar su experiencia aquí."></i>
    </h1>
    <p class="text-muted">Actualmente no hay opciones de configuración personal para el usuario. Próximamente podrá seleccionar temas, idioma o notificaciones.</p>
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Preferencias de usuario</h5>
            <form id="formSettings">
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="chkShowPopups">
                    <label class="form-check-label" for="chkShowPopups">Mostrar notificaciones emergentes (pop-ups)</label>
                </div>
                <small class="form-text text-muted">Si desmarca esta opción, no se mostrarán los avisos emergentes cuando las lecturas estén fuera de rango, aunque seguirán acumulándose en el centro de alertas.</small>
            </form>
        </div>
    </div>
</div>
<?php require_once "vistas/parte_inferior.php"; ?>
<script>
// Cargar preferencia actual al abrir la página
async function cargarPreferencias() {
    try {
        const resp = await fetch('bd/user_settings.php?fn=get');
        const data = await resp.json();
        document.getElementById('chkShowPopups').checked = data.show_popups == 1;
    } catch (err) {
        console.error('Error al cargar preferencias', err);
    }
}
// Guardar preferencia cuando cambia el checkbox
document.getElementById('chkShowPopups').addEventListener('change', async function() {
    const val = this.checked ? '1' : '0';
    try {
        await fetch('bd/user_settings.php?fn=save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'show_popups=' + encodeURIComponent(val)
        });
    } catch (err) {
        console.error('Error al guardar preferencia', err);
    }
});
// Inicial
cargarPreferencias();
</script>