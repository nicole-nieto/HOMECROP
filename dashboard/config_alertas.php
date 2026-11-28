<?php
/**
 * Página de configuración de alertas.
 *
 * Permite a los usuarios con rol de administrador definir los rangos
 * mínimos y máximos de temperatura y humedad. Las mediciones que se
 * encuentren fuera de estos rangos se marcarán como alerta en el panel
 * diario y en la vista de telemetría. Si un campo queda vacío se
 * interpreta como que no hay límite para ese extremo (por ejemplo,
 * dejar vacía la temperatura mínima desactiva el límite inferior de
 * temperatura).
 */

require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';
// Exigir que el usuario sea administrador
require_admin();
?>
<div class="container">
    <h1>Configuración de Alertas
        <i class="fas fa-question-circle text-primary ml-2" data-toggle="tooltip" data-placement="right"
           title="Configure los límites mínimo y máximo para temperatura y humedad. Las lecturas que superen estos límites se marcarán como alerta."></i>
    </h1>
    <p class="text-muted">Ajuste los valores de temperatura (°C) y humedad (%) que considerará válidos. Cualquier lectura que esté por debajo del mínimo o por encima del máximo configurado se resaltará como alerta. Si no desea limitar alguno de los extremos puede dejar el campo vacío.</p>

    <form id="formAlertas" class="mt-4">
        <div class="row">
            <div class="col-md-3">
                <div class="form-group">
                    <label for="min_temp">Temp. mínima (°C)</label>
                    <input type="number" step="0.1" class="form-control" id="min_temp" name="min_temp" placeholder="Ej. 15.0">
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    <label for="max_temp">Temp. máxima (°C)</label>
                    <input type="number" step="0.1" class="form-control" id="max_temp" name="max_temp" placeholder="Ej. 35.0">
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    <label for="min_hum">Humedad mínima (%)</label>
                    <input type="number" step="0.1" class="form-control" id="min_hum" name="min_hum" placeholder="Ej. 30.0">
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    <label for="max_hum">Humedad máxima (%)</label>
                    <input type="number" step="0.1" class="form-control" id="max_hum" name="max_hum" placeholder="Ej. 90.0">
                </div>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Guardar cambios</button>
    </form>
    <div id="alertaGuardar" class="mt-3"></div>
</div>

<?php require_once "vistas/parte_inferior.php"; ?>
<script>
// Cargar las configuraciones actuales al iniciar la página
async function cargarAlertas() {
    try {
        const res = await fetch('bd/alert_settings.php?fn=get');
        const data = await res.json();
        if (data) {
            if (data.min_temp !== null && data.min_temp !== '') {
                document.getElementById('min_temp').value = data.min_temp;
            }
            if (data.max_temp !== null && data.max_temp !== '') {
                document.getElementById('max_temp').value = data.max_temp;
            }
            if (data.min_hum !== null && data.min_hum !== '') {
                document.getElementById('min_hum').value = data.min_hum;
            }
            if (data.max_hum !== null && data.max_hum !== '') {
                document.getElementById('max_hum').value = data.max_hum;
            }
        }
    } catch (err) {
        console.error('Error al cargar configuraciones de alerta', err);
    }
}

// Manejar envío del formulario de configuración
document.getElementById('formAlertas').addEventListener('submit', async function(ev) {
    ev.preventDefault();
    const fd = new FormData(this);
    // Convertir a URLSearchParams para enviar como application/x-www-form-urlencoded
    const params = new URLSearchParams();
    for (const [key, value] of fd.entries()) {
        params.append(key, value.trim());
    }
    const alertaEl = document.getElementById('alertaGuardar');
    alertaEl.innerHTML = '';
    try {
        const resp = await fetch('bd/alert_settings.php?fn=save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params.toString()
        });
        const resJson = await resp.json();
        if (resJson.ok) {
            alertaEl.innerHTML = '<div class="alert alert-success">Cambios guardados correctamente.</div>';
        } else {
            alertaEl.innerHTML = '<div class="alert alert-danger">' + (resJson.msg || 'No se pudo guardar') + '</div>';
        }
    } catch (err) {
        alertaEl.innerHTML = '<div class="alert alert-danger">Error al guardar: ' + err.message + '</div>';
    }
});

// Ejecutar al cargar la página
cargarAlertas();
</script>