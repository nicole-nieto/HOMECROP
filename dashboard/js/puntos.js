/**
 * Script de gestión de puntos de medición.
 *
 * Inicializa el DataTable para la tabla de puntos y maneja las
 * operaciones CRUD mediante AJAX con el backend en bd/puntos.php.
 */

$(document).ready(function() {
    var tablaPuntos = $("#tablaPuntos").DataTable({
        columnDefs: [
            {
                targets: -1,
                data: null,
                defaultContent: "<div class='text-center'><div class='btn-group'><button class='btn btn-primary btnEditarPunto'>Editar</button><button class='btn btn-danger btnBorrarPunto'>Eliminar</button></div></div>"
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

    var opcionPunto; // 1=crear, 2=editar, 3=eliminar
    var filaPunto;   // Fila seleccionada
    var idPunto;     // Id del punto

    // Nuevo punto
    $("#btnNuevoPunto").click(function() {
        $("#formPunto")[0].reset();
        opcionPunto = 1;
        idPunto = null;
        $(".modal-header").css("background-color", "#1cc88a").css("color", "white");
        $(".modal-title").text("Nuevo punto");
        $("#modalPunto").modal("show");
    });

    // Editar punto
    $(document).on("click", ".btnEditarPunto", function() {
        filaPunto = $(this).closest("tr");
        var data = tablaPuntos.row(filaPunto).data();
        idPunto = parseInt(data[0]);
        // Rellenar campos
        $("#nombrePunto").val(data[1]);
        $("#usuarioPunto").val(data[2]);
        $("#nTempPunto").val(data[3]);
        $("#nHumPunto").val(data[4]);
        $("#descripcionPunto").val(data[5]);
        opcionPunto = 2;
        $(".modal-header").css("background-color", "#4e73df").css("color", "white");
        $(".modal-title").text("Editar punto");
        $("#modalPunto").modal("show");
    });

    // Eliminar punto
    $(document).on("click", ".btnBorrarPunto", function() {
        filaPunto = $(this);
        idPunto = parseInt($(this).closest("tr").find('td:eq(0)').text());
        opcionPunto = 3;
        var nombre = $(this).closest("tr").find('td:eq(1)').text();
        var resp = confirm("¿Seguro de eliminar el punto " + nombre + "?");
        if (resp) {
            $.ajax({
                url: "bd/puntos.php",
                type: "POST",
                dataType: "json",
                data: { opcion: opcionPunto, id: idPunto },
                success: function() {
                    tablaPuntos.row(filaPunto.parents('tr')).remove().draw();
                },
                error: function(xhr) {
                    alert("Error al eliminar: " + (xhr.responseText || xhr.status));
                }
            });
        }
    });

    // Guardar (crear/editar) punto
    $("#formPunto").submit(function(e) {
        e.preventDefault();
        var nombre   = $.trim($("#nombrePunto").val());
        var usuario  = $.trim($("#usuarioPunto").val());
        var nTemp    = $.trim($("#nTempPunto").val());
        var nHum     = $.trim($("#nHumPunto").val());
        var desc     = $.trim($("#descripcionPunto").val());
        $.ajax({
            url: "bd/puntos.php",
            type: "POST",
            dataType: "json",
            data: {
                opcion: opcionPunto,
                id: idPunto,
                nombre: nombre,
                usuario: usuario,
                n_temp: nTemp,
                n_hum: nHum,
                descripcion: desc
            },
            success: function(data) {
                if (!data) {
                    alert('Respuesta vacía');
                    return;
                }
                var d = data[0];
                if (opcionPunto === 1) {
                    // Insertar nueva fila
                    var newRow = [d.id, d.nombre, d.usuario, d.n_temp, d.n_hum, d.descripcion, null];
                    tablaPuntos.row.add(newRow).draw();
                } else if (opcionPunto === 2) {
                    // Actualizar fila existente
                    var updatedRow = [d.id, d.nombre, d.usuario, d.n_temp, d.n_hum, d.descripcion, null];
                    tablaPuntos.row(filaPunto).data(updatedRow).draw();
                }
                $("#modalPunto").modal("hide");
            },
            error: function(xhr) {
                alert("Error al guardar: " + (xhr.responseText || xhr.status));
            }
        });
    });
});