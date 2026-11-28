
      </div>
      <!-- End of Main Content -->

      <!-- Footer -->
      <footer class="sticky-footer bg-white">
        <div class="container my-auto">
          <div class="copyright text-center my-auto">
            <span>Copyright &copy; Your Website <?= date('Y') ?></span>
          </div>
        </div>
      </footer>
      <!-- End of Footer -->

    </div>
    <!-- End of Content Wrapper -->

  </div>
  <!-- End of Page Wrapper -->

  <!-- Scroll to Top Button-->
  <a class="scroll-to-top rounded" href="#page-top">
    <i class="fas fa-angle-up"></i>
  </a>

  <!-- Logout Modal-->
  <div class="modal fade" id="logoutModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="exampleModalLabel">¿Confirma salir y cerrar Sesión?</h5>
          <button class="close" type="button" data-dismiss="modal" aria-label="Close">
            <span aria-hidden="true">×</span>
          </button>
        </div>
        <div class="modal-body"></div>
        <div class="modal-footer">
          <button class="btn btn-secondary" type="button" data-dismiss="modal">Cancelar</button>
          <a class="btn btn-primary" href="../bd/logout.php">Salir</a>
  
        </div>
      </div>
    </div>
  </div>

  <!-- Modal para enviar mensajes -->
  <div class="modal fade" id="sendMessageModal" tabindex="-1" role="dialog" aria-labelledby="sendMessageLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="sendMessageLabel">Enviar mensaje</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
            <span aria-hidden="true">&times;</span>
          </button>
        </div>
        <div class="modal-body">
          <textarea id="mensajeContenido" class="form-control" rows="4" placeholder="Escribe tu mensaje..."></textarea>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
          <button id="btnEnviarMensaje" type="button" class="btn btn-primary">Enviar</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Contenedor de notificaciones tipo toast -->
  <!--
    Se posiciona en la esquina inferior derecha para no interferir con el menú
    de usuario del topbar.  El contenedor tiene pointer-events deshabilitados
    para permitir clics en elementos subyacentes cuando no hay notificación
    visible.  El toast interno vuelve a habilitar pointer-events cuando se
    muestra.
  -->
  <div aria-live="polite" aria-atomic="true"
       class="position-fixed"
       style="bottom: 1rem; right: 1rem; z-index: 1080; pointer-events: none;">
    <div id="alertToast" class="toast" role="alert" data-delay="5000" style="pointer-events: auto;">
      <div class="toast-header bg-warning text-dark">
        <i class="fas fa-exclamation-triangle mr-2"></i>
        <strong class="mr-auto">Alerta</strong>
        <small class="text-muted time-label"></small>
        <button type="button" class="ml-2 mb-1 close" data-dismiss="toast" aria-label="Cerrar">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="toast-body"></div>
    </div>
  </div>

  <!-- Bootstrap core JavaScript-->
  <script src="vendor/jquery/jquery.min.js"></script>
  <script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

  <!-- Core plugin JavaScript-->
  <script src="vendor/jquery-easing/jquery.easing.min.js"></script>

  <!-- Custom scripts for all pages-->
  <script src="js/sb-admin-2.min.js"></script>

 

  
    <!-- datatables JS -->
    <script type="text/javascript" src="vendor/datatables/jquery.dataTables.min.js"></script>
    <script type="text/javascript" src="vendor/datatables/dataTables.bootstrap4.min.js"></script>
    <!-- código propio JS --> 
    <script type="text/javascript" src="main.js"></script>  

    <!-- Activar tooltips en toda la aplicación -->
    <script>
    // Una vez que el DOM esté listo, activar las ayudas contextuales.
    $(function(){
        // Selecciona todos los elementos con el atributo data-toggle="tooltip" y activa el plugin de Bootstrap
        $('[data-toggle="tooltip"]').tooltip();

        // Inicializar toast
        $('#alertToast').toast({ autohide: true });

        // Funciones globales para alertas y mensajes
        window.alertMessages = [];
        window.updateAlertsUI = function() {
            var list = $('#alertsList');
            var counter = $('#alertsCounter');
            list.empty();
            if (window.alertMessages.length === 0) {
                list.append('<a class="dropdown-item text-center small text-gray-500" href="javascript:void(0)" id="noAlertsMsg">No hay alertas nuevas</a>');
                counter.text('0');
                return;
            }
            // Mostrar últimas 5 alertas
            var count = 0;
            for (var i = window.alertMessages.length - 1; i >= 0 && count < 5; i--) {
                var a = window.alertMessages[i];
                var item = $('<a href="javascript:void(0)" class="dropdown-item d-flex align-items-center"></a>');
                var iconCircle = $('<div class="mr-3"><div class="icon-circle bg-warning"><i class="fas fa-exclamation-triangle text-white"></i></div></div>');
                var content = $('<div></div>');
                content.append('<div class="small text-gray-500">' + a.time.toLocaleDateString('es-CO', {timeZone: 'America/Bogota'}) + ' ' + a.time.toLocaleTimeString('es-CO', {timeZone: 'America/Bogota'}) + '</div>');
                content.append('<span class="font-weight-bold">' + a.message + '</span>');
                item.append(iconCircle);
                item.append(content);
                list.append(item);
                count++;
            }
            counter.text(window.alertMessages.length);
        };
        window.showAlertToast = function(msg) {
            var now = new Date();
            $('#alertToast .toast-body').text(msg);
            $('#alertToast .time-label').text(now.toLocaleTimeString('es-CO', {timeZone: 'America/Bogota'}));
            $('#alertToast').toast('show');
        };
        window.addAlert = function(msg) {
            var entry = { message: msg, time: new Date() };
            window.alertMessages.push(entry);
            window.updateAlertsUI();
            window.showAlertToast(msg);
        };
        // Borrar todas las alertas
        $('#clearAlerts').on('click', function() {
            window.alertMessages = [];
            window.updateAlertsUI();
        });

        // Gestión de mensajes
        window.loadMessages = async function() {
            try {
                const resp = await fetch('bd/messages_api.php?fn=get');
                const data = await resp.json();
                var list = $('#messagesList');
                var counter = $('#messagesCounter');
                list.empty();
                if (!data || data.length === 0) {
                    list.append('<a class="dropdown-item text-center small text-gray-500" href="javascript:void(0)" id="noMessagesMsg">Sin mensajes</a>');
                    counter.text('0');
                    return;
                }
                // Mostrar últimos mensajes (máx 5)
                var count = 0;
                for (var i = data.length - 1; i >= 0 && count < 5; i--) {
                    var m = data[i];
                    var item = $('<a href="javascript:void(0)" class="dropdown-item d-flex align-items-center"></a>');
                    var avatar = $('<div class="dropdown-list-image mr-3"><img class="rounded-circle" src="img/user.png" alt=""><div class="status-indicator bg-success"></div></div>');
                    var content = $('<div></div>');
                    var text = $('<div class="text-truncate"></div>').text(m.message);
                    var createdAt = new Date(m.created_at.replace(' ', 'T') + '-05:00');
                    var time = $('<div class="small text-gray-500"></div>').text(m.sender + ' · ' + createdAt.toLocaleDateString('es-CO', {timeZone: 'America/Bogota'}));
                    content.append(text);
                    content.append(time);
                    item.append(avatar);
                    item.append(content);
                    list.append(item);
                    count++;
                }
                counter.text(data.length);
            } catch (err) {
                console.error('Error al cargar mensajes', err);
            }
        };
        window.sendMessage = async function(message) {
            try {
                const body = new URLSearchParams({ message: message });
                const resp = await fetch('bd/messages_api.php?fn=send', { method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body });
                const res = await resp.json();
                if (res.ok) {
                    await window.loadMessages();
                    return true;
                }
            } catch (err) {
                console.error('Error al enviar mensaje', err);
            }
            return false;
        };
        // Cargar mensajes cuando se abre el dropdown
        $('#messagesDropdown').on('shown.bs.dropdown', function() {
            window.loadMessages();
        });
        // Manejar envío de mensajes desde el modal
        $('#btnEnviarMensaje').on('click', async function() {
            var contenido = $('#mensajeContenido').val().trim();
            if (!contenido) return;
            var ok = await window.sendMessage(contenido);
            if (ok) {
                $('#mensajeContenido').val('');
                $('#sendMessageModal').modal('hide');
            } else {
                alert('No se pudo enviar el mensaje');
            }
        });

        // Al iniciar la página, actualizar la interfaz de alertas y cargar mensajes.
        // Esto permite que el contador y la lista estén correctos desde el inicio,
        // especialmente para usuarios administradores que deben ver todos los mensajes.
        window.updateAlertsUI();
        window.loadMessages();
    });
    </script>
    

    

</body>

</html>
