/**
 * Script de administración de tokens para el panel de administrador.
 *
 * Maneja la creación, edición y eliminación de tokens de la tabla api_tokens
 * mediante solicitudes AJAX al backend bd/tokens.php. Utiliza DataTables para
 * presentar la información de forma dinámica.
 */

$(document).ready(function() {
    // Inicializar DataTable para tokens
    var tablaTokens = $("#tablaTokens").DataTable({
        columnDefs: [
            {
                targets: -1,
                data: null,
                defaultContent: "<div class='text-center'><div class='btn-group'><button class='btn btn-primary btnEditarToken'>Editar</button><button class='btn btn-danger btnBorrarToken'>Eliminar</button></div></div>"
            },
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

    var opcionToken; // 1=crear, 2=editar, 3=eliminar
    var filaToken;  // Fila seleccionada
    var idToken;    // Id del token

    // Botón nuevo token
    $("#btnNuevoToken").click(function() {
        $("#formToken")[0].reset();
        $("#tokenId").val('');
        opcionToken = 1;
        $(".modal-header").css("background-color", "#1cc88a").css("color", "white");
        $(".modal-title").text("Nuevo token");
        $("#modalToken").modal("show");
    });

    // Botón editar token
    $(document).on("click", ".btnEditarToken", function() {
        filaToken = $(this).closest("tr");
        var data = tablaTokens.row(filaToken).data();
        idToken = parseInt(data[0]);
        // Restaurar valores en modal
        $("#tokenId").val(idToken);
        $("#descripcion").val(data[2]);
        $("#activo").val(data[3].toLowerCase() === 'activo' ? '1' : '0');
        opcionToken = 2;
        $(".modal-header").css("background-color", "#4e73df").css("color", "white");
        $(".modal-title").text("Editar token");
        $("#modalToken").modal("show");
    });

    // Botón eliminar token
    $(document).on("click", ".btnBorrarToken", function() {
        filaToken = $(this);
        idToken = parseInt($(this).closest("tr").find('td:eq(0)').text());
        opcionToken = 3;
        var confirmar = confirm("¿Seguro de eliminar este token?");
        if (confirmar) {
            $.ajax({
                url: "bd/tokens.php",
                type: "POST",
                dataType: "json",
                data: { opcion: opcionToken, id: idToken, csrf_token: $('#csrfToken').val() },
                success: function() {
                    tablaTokens.row(filaToken.parents('tr')).remove().draw();
                },
                error: function(xhr) {
                    alert("Error al eliminar: " + (xhr.responseText || xhr.status));
                }
            });
        }
    });

    // Enviar formulario para crear/editar token
    $("#formToken").submit(function(e) {
        e.preventDefault();
        var descripcion = $.trim($("#descripcion").val());
        var activo = $.trim($("#activo").val());
        idToken = $.trim($("#tokenId").val());
        $.ajax({
            url: "bd/tokens.php",
            type: "POST",
            dataType: "json",
            data: {
                opcion: opcionToken,
                id: idToken,
                descripcion: descripcion,
                activo: activo,
                csrf_token: $('#csrfToken').val()
            },
            success: function(data) {
                if (!data) {
                    alert('Respuesta vacía');
                    return;
                }
                var d = data[0];
                if (opcionToken === 1) {
                    // Insertar nueva fila
                    var newRow = [d.id, d.token_prefix + '…', d.descripcion || '', Number(d.activo) === 1 ? 'Activo' : 'Inactivo', d.creado, null];
                    tablaTokens.row.add(newRow).draw();
                    $('#newTokenValue').val(d.token);
                    $('#tokenNotice').removeClass('d-none');
                } else if (opcionToken === 2) {
                    // Actualizar fila existente
                    var updatedRow = [d.id, d.token_prefix + '…', d.descripcion || '', Number(d.activo) === 1 ? 'Activo' : 'Inactivo', d.creado, null];
                    tablaTokens.row(filaToken).data(updatedRow).draw();
                }
                $("#modalToken").modal("hide");
            },
            error: function(xhr) {
                alert("Error al guardar: " + (xhr.responseText || xhr.status));
            }
        });
    });

    $('#copyNewToken').on('click', async function() {
        try {
            await navigator.clipboard.writeText($('#newTokenValue').val());
            $(this).text('Copiado');
        } catch (error) {
            $('#newTokenValue').trigger('focus').trigger('select');
        }
    });
});
