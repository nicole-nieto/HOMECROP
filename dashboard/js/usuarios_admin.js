/**
 * Script de gestión de usuarios para el panel de administrador.
 *
 * Se encarga de inicializar el DataTable de usuarios y de manejar
 * las operaciones CRUD mediante AJAX con el backend en bd/users_admin.php.
 */

$(document).ready(function() {
    // Inicializar DataTable para usuarios
    var tablaUsuarios = $("#tablaUsuariosAdmin").DataTable({
        columnDefs: [
            {
                targets: -1,
                data: null,
                defaultContent: "<div class='text-center'><div class='btn-group'><button class='btn btn-primary btnEditarUser'>Editar</button><button class='btn btn-danger btnBorrarUser'>Eliminar</button></div></div>"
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

    var opcionUsuario; // 1=crear, 2=editar, 3=eliminar
    var filaUser;      // Fila seleccionada
    var idUser;        // Id del usuario

    // Botón nuevo usuario
    $("#btnNuevoUsuario").click(function() {
        $("#formUsuario")[0].reset();
        $("#password").val('');
        $("#pwdHelp").show();
        opcionUsuario = 1;
        idUser = null;
        $(".modal-header").css("background-color", "#1cc88a").css("color", "white");
        $(".modal-title").text("Nuevo usuario");
        $("#modalUsuario").modal("show");
    });

    // Botón editar usuario
    $(document).on("click", ".btnEditarUser", function() {
        filaUser = $(this).closest("tr");
        // Obtener datos de la fila
        var data = tablaUsuarios.row(filaUser).data();
        // Los primeros N elementos de data corresponden a las columnas seleccionadas
        // Determinamos índices según encabezados
        var cols = [];
        $("#tablaUsuariosAdmin thead th").each(function(i) {
            var txt = $(this).text().trim().toLowerCase();
            if (txt !== 'acciones') {
                cols.push(txt.replace(/\s+/g, '_'));
            }
        });
        idUser = parseInt(data[0]);
        // Rellenar campos según existencia
        // Campos: usuario, nombre, rol, estado
        cols.forEach(function(col, idx) {
            var val = data[idx];
            if (col === 'usuario') {
                $("#usuario").val(val);
            } else if (col === 'nombre') {
                $("#nombre").val(val);
            } else if (col === 'rol') {
                $("#rol").val(val.toLowerCase());
            } else if (col === 'estado') {
                $("#estado").val(val.toLowerCase());
            }
        });
        // Ocultar ayuda de contraseña al editar (contraseña opcional)
        $("#pwdHelp").show();
        $("#password").val('');
        opcionUsuario = 2;
        $(".modal-header").css("background-color", "#4e73df").css("color", "white");
        $(".modal-title").text("Editar usuario");
        $("#modalUsuario").modal("show");
    });

    // Botón eliminar usuario
    $(document).on("click", ".btnBorrarUser", function() {
        filaUser = $(this);
        idUser = parseInt($(this).closest("tr").find('td:eq(0)').text());
        opcionUsuario = 3;
        var nombreUsuario = $(this).closest("tr").find('td:eq(1)').text();
        var resp = confirm("¿Seguro de eliminar al usuario " + nombreUsuario + "?");
        if (resp) {
            $.ajax({
                url: "bd/users_admin.php",
                type: "POST",
                dataType: "json",
                data: { opcion: opcionUsuario, id: idUser },
                success: function() {
                    tablaUsuarios.row(filaUser.parents('tr')).remove().draw();
                },
                error: function(xhr) {
                    alert("Error al eliminar: " + (xhr.responseText || xhr.status));
                }
            });
        }
    });

    // Enviar formulario para crear/editar usuario
    $("#formUsuario").submit(function(e) {
        e.preventDefault();
        var usuario = $.trim($("#usuario").val());
        var password = $.trim($("#password").val());
        var nombre = $("#nombre").length ? $.trim($("#nombre").val()) : '';
        var rol = $("#rol").length ? $.trim($("#rol").val()) : '';
        var estado = $("#estado").length ? $.trim($("#estado").val()) : '';
        $.ajax({
            url: "bd/users_admin.php",
            type: "POST",
            dataType: "json",
            data: {
                opcion: opcionUsuario,
                id: idUser,
                usuario: usuario,
                password: password,
                nombre: nombre,
                rol: rol,
                estado: estado
            },
            success: function(data) {
                if (!data) {
                    alert('Respuesta vacía');
                    return;
                }
                var d = data[0];
                if (opcionUsuario === 1) {
                    // Insertar nueva fila con datos devueltos
                    var newRow = [];
                    // Construir fila respetando el orden de columnas seleccionadas
                    $("#tablaUsuariosAdmin thead th").each(function() {
                        var h = $(this).text().trim().toLowerCase();
                        if (h !== 'acciones') {
                            newRow.push(d[h.replace(/\s+/g, '_')]);
                        }
                    });
                    newRow.push(null);
                    tablaUsuarios.row.add(newRow).draw();
                } else if (opcionUsuario === 2) {
                    // Actualizar fila existente
                    var updatedRow = [];
                    $("#tablaUsuariosAdmin thead th").each(function() {
                        var h = $(this).text().trim().toLowerCase();
                        if (h !== 'acciones') {
                            updatedRow.push(d[h.replace(/\s+/g, '_')]);
                        }
                    });
                    updatedRow.push(null);
                    tablaUsuarios.row(filaUser).data(updatedRow).draw();
                }
                $("#modalUsuario").modal("hide");
            },
            error: function(xhr) {
                alert("Error al guardar: " + (xhr.responseText || xhr.status));
            }
        });
    });
});