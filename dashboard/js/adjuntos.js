/**
 * Manejo de adjuntos en el panel de administración.
 *
 * Proporciona funcionalidad para listar, subir y eliminar archivos
 * asociados a registros de la tabla `archivos`. Utiliza AJAX para
 * comunicarse con el backend en bd/adjuntos.php.
 */

$(document).ready(function() {
    // Inicializar DataTable de adjuntos
    var tablaAdjuntos = $("#tablaAdjuntos").DataTable({
        columnDefs: [
            {
                targets: -1,
                data: null,
                defaultContent: "<div class='text-center'><div class='btn-group'><button class='btn btn-danger btnBorrarAdj'>Eliminar</button></div></div>"
            }
        ],
        language: {
            lengthMenu: "Mostrar _MENU_ registros",
            zeroRecords: "No se encontraron resultados",
            info: "Mostrando registros del _START_ al _END_ de un total de _TOTAL_ registros",
            infoEmpty: "Mostrando registros del 0 al 0 de un total de 0 registros",
            infoFiltered: "(filtrado de un total de _MAX_ registros)",
            sSearch: "Buscar:",
            oPaginate: {
                sFirst: "Primero",
                sLast: "Último",
                sNext: "Siguiente",
                sPrevious: "Anterior"
            },
            sProcessing: "Procesando...",
        }
    });

    // Si hay un archivo preseleccionado, filtrar la tabla y seleccionar el ID en el desplegable
    if (typeof archivoPreseleccionado !== 'undefined' && archivoPreseleccionado) {
        // Seleccionar el valor en el select
        $('#archivo_id').val(archivoPreseleccionado);
        // Filtrar DataTable por columna de archivo_id (segunda columna)
        // DataTables utiliza búsqueda global; usaremos search() con la ID
        tablaAdjuntos.search('^' + archivoPreseleccionado + '$', true, false).draw();
    }

    var opcionAdjunto; // 1=crear, 3=eliminar

    // Abrir modal para nuevo adjunto
    $("#btnNuevoAdjunto").click(function() {
        $("#formAdjunto")[0].reset();
        opcionAdjunto = 1;
        $(".modal-header").css("background-color", "#1cc88a").css("color", "white");
        $("#modalAdjuntoLabel").text("Nuevo adjunto");
        $("#modalAdjunto").modal("show");
    });

    // Subir adjunto
    $("#formAdjunto").submit(function(e) {
        e.preventDefault();
        var archivo_id = $("#archivo_id").val();
        if (!archivo_id) {
            alert("Debe seleccionar el ID de contenido");
            return;
        }
        var fileInput = $("#fileAdjunto")[0];
        if (fileInput.files.length === 0) {
            alert("Debe seleccionar un archivo");
            return;
        }
        var formData = new FormData();
        formData.append('opcion', 1);
        formData.append('archivo_id', archivo_id);
        formData.append('file', fileInput.files[0]);
        $.ajax({
            url: 'bd/adjuntos.php',
            type: 'POST',
            data: formData,
            contentType: false,
            processData: false,
            success: function(resp) {
                var data;
                try {
                    data = typeof resp === 'string' ? JSON.parse(resp) : resp;
                } catch (err) {
                    alert('Respuesta no válida: ' + resp);
                    return;
                }
                var d = data[0];
                // Construir fila
                var newRow = [];
                newRow.push(d.id);
                newRow.push(d.archivo_id);
                newRow.push(d.nombre_original);
                newRow.push('<a href="' + d.ruta + '" target="_blank">Descargar</a>');
                newRow.push(d.mime);
                newRow.push(d.tamano);
                newRow.push(d.subido_por);
                newRow.push(d.subido_el);
                newRow.push(null);
                tablaAdjuntos.row.add(newRow).draw();
                $("#modalAdjunto").modal('hide');
            },
            error: function(xhr) {
                alert('Error al subir: ' + (xhr.responseText || xhr.status));
            }
        });
    });

    // Eliminar adjunto
    $(document).on('click', '.btnBorrarAdj', function() {
        var fila = $(this).closest('tr');
        var id = parseInt(fila.find('td:eq(0)').text());
        opcionAdjunto = 3;
        if (confirm('¿Está seguro de eliminar este adjunto?')) {
            $.ajax({
                url: 'bd/adjuntos.php',
                type: 'POST',
                data: { opcion: 3, id: id },
                dataType: 'json',
                success: function() {
                    tablaAdjuntos.row(fila).remove().draw();
                },
                error: function(xhr) {
                    alert('Error al eliminar: ' + (xhr.responseText || xhr.status));
                }
            });
        }
    });
});