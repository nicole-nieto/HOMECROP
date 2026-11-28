/**
 * Script de inicialización para el DataTable de archivos y manejo de
 * operaciones CRUD mediante AJAX. Permite crear, editar y eliminar
 * registros de la tabla `archivos` y registra cada acción en logs.
 */
$(document).ready(function() {
    // Inicializar DataTable para el listado de archivos
    var tablaArchivos = $("#tablaArchivos").DataTable({
        columnDefs: [
            {
                targets: -1,
                data: null,
                // Definimos los botones de acción (editar y borrar). Eliminamos adjuntos.
                defaultContent: "<div class='text-center'><div class='btn-group'>"
                    + "<button class='btn btn-primary btnEditar'>Editar</button>"
                    + "<button class='btn btn-danger btnBorrar'>Borrar</button>"
                    + "</div></div>"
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

    var opcion;      // 1=alta, 2=editar, 3=borrar
    var fila;        // Fila seleccionada
    var id;          // ID del registro

    // Convierte datetime de la tabla (YYYY-MM-DD HH:MM:SS) a formato de input (YYYY-MM-DDTHH:MM)
    function toInputFormat(dt) {
        if (!dt) return '';
        dt = dt.replace(' ', 'T');
        return dt.slice(0, 16);
    }

    // Botón nuevo registro
    $("#btnNuevo").click(function() {
        $("#formArchivos")[0].reset();
        $(".modal-header").css("background-color", "#1cc88a").css("color", "white");
        $(".modal-title").text("Nuevo registro");
        $("#modalCRUD").modal("show");
        id = null;
        opcion = 1;
    });

    // Botón editar
    $(document).on("click", ".btnEditar", function() {
        fila = $(this).closest("tr");
        id = parseInt(fila.find('td:eq(0)').text());
        var subido_por = fila.find('td:eq(1)').text();
        var descripcion = fila.find('td:eq(2)').text();
        var subido_el = fila.find('td:eq(3)').text();
        $("#subido_por").val(subido_por);
        $("#descripcion").val(descripcion);
        $("#subido_el").val(toInputFormat(subido_el));
        opcion = 2;
        $(".modal-header").css("background-color", "#4e73df").css("color", "white");
        $(".modal-title").text("Editar registro");
        $("#modalCRUD").modal("show");
    });

    // Botón borrar
    $(document).on("click", ".btnBorrar", function() {
        fila = $(this);
        id = parseInt($(this).closest("tr").find('td:eq(0)').text());
        opcion = 3;
        var respuesta = confirm("¿Está seguro de eliminar el registro: " + id + "?");
        if (respuesta) {
            $.ajax({
                url: "bd/crud.php",
                type: "POST",
                dataType: "json",
                data: { opcion: opcion, id: id, actor: 'admin' },
                success: function() {
                    tablaArchivos.row(fila.parents('tr')).remove().draw();
                },
                error: function(xhr) {
                    alert("Error al eliminar: " + (xhr.responseText || xhr.status));
                }
            });
        }
    });


    // Envía el formulario para crear/editar
    $("#formArchivos").submit(function(e) {
        e.preventDefault();
        var subido_por = $.trim($("#subido_por").val());
        var descripcion = $.trim($("#descripcion").val());
        var subido_el = $.trim($("#subido_el").val());
        $.ajax({
            url: "bd/crud.php",
            type: "POST",
            dataType: "json",
            data: { subido_por: subido_por, descripcion: descripcion, subido_el: subido_el, id: id, opcion: opcion, actor: 'admin' },
            success: function(data) {
                if (!data) {
                    alert('Respuesta vacía');
                    return;
                }
                if (opcion === 1) {
                    // Insertar nueva fila
                    var d = data[0];
                    tablaArchivos.row.add([d.id, d.subido_por, d.descripcion, d.subido_el, null]).draw();
                } else if (opcion === 2) {
                    // Actualizar fila existente
                    var d = data[0];
                    tablaArchivos.row(fila).data([d.id, d.subido_por, d.descripcion, d.subido_el, null]).draw();
                }
                $("#modalCRUD").modal("hide");
            },
            error: function(xhr) {
                alert("Error al guardar: " + (xhr.responseText || xhr.status));
            }
        });
    });
});