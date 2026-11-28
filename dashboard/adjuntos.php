<?php
/**
 * Lista de reportes PDF diarios generados a partir de la telemetría.
 *
 * Esta página reemplaza la antigua sección de adjuntos. En lugar de permitir
 * subir archivos, se muestran reportes automáticos en PDF generados a
 * partir de las lecturas diarias recibidas mediante la API. Los usuarios
 * pueden visualizar los PDFs y, si tienen rol de administrador, generar
 * o actualizar el reporte para una fecha concreta.
 */

require_once "vistas/parte_superior.php";
require_once 'bd/auth.php';
// No exigimos require_admin() aquí: cualquier usuario autenticado puede ver
// los reportes. La generación de reportes se restringe en bd/reportes.php.
?>
<div class="container">
    <h1>Reportes PDF diarios</h1>
    <p>Los reportes se generan a partir de los datos consolidados de cada día.
        Para crear o actualizar un reporte, los administradores pueden usar el
        formulario inferior. Los usuarios pueden visualizar y descargar los
        reportes existentes.</p>
    <div class="mb-3">
        <?php if (is_admin()) { ?>
        <form id="frmGen" class="form-inline">
            <label for="repFecha" class="mr-2">Fecha:</label>
            <input id="repFecha" type="date" class="form-control mr-2" value="<?php echo date('Y-m-d'); ?>">
            <button id="btnGenerar" class="btn btn-primary">Generar/Actualizar PDF</button>
            <small class="text-muted ml-2">Genera el PDF del día seleccionado.</small>
        </form>
        <?php } ?>
    </div>
    <div class="row">
        <div class="col-lg-5">
            <div class="table-responsive">
                <table id="tablaReportes" class="table table-striped table-bordered" style="width:100%">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Generado el</th>
                            <th>Generado por</th>
                <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="embed-responsive embed-responsive-4by3 border">
                <iframe id="visorPDF" class="embed-responsive-item" src="" allowfullscreen></iframe>
            </div>
        </div>
    </div>
</div>

<?php require_once "vistas/parte_inferior.php"; ?>
<script>
$(function(){
    const tabla = $('#tablaReportes').DataTable({
        ajax: 'bd/reportes.php?fn=list',
        columns: [
            { data: 'fecha' },
            { data: 'generado_el' },
            { data: 'generado_por' },
            { data: null, render: function(d){
                // Agrega botones Ver y Eliminar. Eliminar solo debería funcionar para admins; el backend verifica permisos.
                return '<div class="btn-group">'
                    + '<button class="btn btn-sm btn-info btnVer" data-fecha="'+d.fecha+'">Ver</button>'
                    + '<button class="btn btn-sm btn-danger btnDel" data-fecha="'+d.fecha+'">Eliminar</button>'
                    + '</div>';
            }}
        ],
        language: {
            sSearch: 'Buscar:',
            lengthMenu: 'Mostrar _MENU_',
            zeroRecords: 'Sin resultados',
            info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
            infoEmpty: 'Mostrando 0 a 0 de 0 registros',
            infoFiltered: '(filtrado de _MAX_ registros)'
        }
    });
    $(document).on('click', '.btnVer', function(){
        const f = $(this).data('fecha');
        $('#visorPDF').attr('src', 'bd/reportes.php?fn=view&fecha='+encodeURIComponent(f));
    });
    // Eliminar reporte. Envía POST y refresca tabla
    $(document).on('click', '.btnDel', function(){
        const f = $(this).data('fecha');
        if(!confirm('¿Eliminar el reporte '+f+'?')) return;
        $.post('bd/reportes.php?fn=delete', { fecha: f }, function(res){
            if(res && res.ok){
                tabla.ajax.reload(null,false);
                $('#visorPDF').attr('src','');
            } else {
                alert(res.msg || 'No fue posible eliminar');
            }
        }, 'json');
    });
    $('#btnGenerar').on('click', function(e){
        e.preventDefault();
        const f = $('#repFecha').val();
        $.post('bd/reportes.php?fn=generate', { fecha: f }, function(res){
            if(res && res.ok){
                tabla.ajax.reload(null, false);
                $('#visorPDF').attr('src', 'bd/reportes.php?fn=view&fecha='+encodeURIComponent(f));
            } else {
                alert(res.msg || 'Error al generar el reporte');
            }
        }, 'json');
    });
});
</script>