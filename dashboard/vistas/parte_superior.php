<?php
/* Temporal para pruebas sin inicio de sesión ni BD:
session_start();

if(!isset($_SESSION["s_usuario"]) || $_SESSION["s_usuario"] === null){
    header("Location: ../index.php");
    exit;
}

// Cargar funciones de autenticación
require_once __DIR__ . '/../bd/auth.php';
*/
?>

<!DOCTYPE html>
<html lang="es">

<head>

  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <meta name="description" content="">
  <meta name="author" content="">

  <title>SB Admin 2 - Dashboard</title>

  <!-- Custom fonts for this template-->
  <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
  <link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,300,300i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">

  <!-- Custom styles for this template-->
  <link href="vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
  <link href="css/sb-admin-2.min.css" rel="stylesheet">

    <!--datables CSS básico-->
    <link rel="stylesheet" type="text/css" href="vendor/datatables/dataTables.bootstrap4.min.css">
    
</head>

<body id="page-top">

  <!-- Page Wrapper -->
  <div id="wrapper">

    <!-- Sidebar -->
    <ul class="navbar-nav bg-gradient-primary sidebar sidebar-dark accordion" id="accordionSidebar">

      <!-- Sidebar - Brand -->
      <a class="sidebar-brand d-flex align-items-center justify-content-center" href="index.php">
        <div class="sidebar-brand-icon rotate-n-15">
          <i class="fas fa-laugh-wink"></i>
        </div>
        <div class="sidebar-brand-text mx-3">SB Admin <sup>2</sup></div>
      </a>

      <!-- Divider -->
      <hr class="sidebar-divider my-0">

      <!-- Nav Item - Dashboard -->
      <li class="nav-item active">
        <a class="nav-link" href="index.php">
          <i class="fas fa-fw fa-tachometer-alt"></i>
          <span>Dashboard</span></a>
      </li>

      <!-- Divider -->
      <hr class="sidebar-divider">

      <!-- Heading -->
      <div class="sidebar-heading">
        Interface
      </div>

      <!-- Nav Item - Pages Collapse Menu -->
      <li class="nav-item">
        <a class="nav-link collapsed" href="#" data-toggle="collapse" data-target="#collapseTwo" aria-expanded="true" aria-controls="collapseTwo">
          <i class="fas fa-fw fa-cog"></i>
          <span>Components</span>
        </a>
        <div id="collapseTwo" class="collapse" aria-labelledby="headingTwo" data-parent="#accordionSidebar">
          <div class="bg-white py-2 collapse-inner rounded">
            <h6 class="collapse-header">Custom Components:</h6>
            <a class="collapse-item" href="buttons.php">Buttons</a>
            <a class="collapse-item" href="cards.php">Cards</a>
          </div>
        </div>
      </li>


    

      <!-- Divider -->
      <!-- Administración -->
      <hr class="sidebar-divider">
      <div class="sidebar-heading">
        Administración
      </div>

      <?php /* Temporal para pruebas sin is_admin(): if (is_admin()) { */ ?>
      <!-- Nav Item - Logs -->
      <li class="nav-item">
        <a class="nav-link" href="logs.php">
          <i class="fas fa-clipboard-list"></i>
          <span>Logs</span>
        </a>
      </li>
      <!-- Nav Item - Usuarios (solo listados) -->
      <li class="nav-item">
        <a class="nav-link" href="usuarios.php">
          <i class="fas fa-users"></i>
          <span>Usuarios</span>
        </a>
      </li>
      <!-- Nav Item - Gestión de Usuarios (CRUD completo) -->
      <li class="nav-item">
        <a class="nav-link" href="usuarios_admin.php">
          <i class="fas fa-user-cog"></i>
          <span>Gestionar Usuarios</span>
        </a>
      </li>
      <!-- Nav Item - Estadísticas -->
      <li class="nav-item">
        <a class="nav-link" href="estadisticas.php">
          <i class="fas fa-chart-bar"></i>
          <span>Estadísticas</span>
        </a>
      </li>
      <!-- Nav Item - Adjuntos -->
      <li class="nav-item">
        <a class="nav-link" href="adjuntos.php">
          <i class="fas fa-file-pdf"></i>
          <span>Reportes PDF</span>
        </a>
      </li>

      <!-- Nav Item - Telemetría -->
      <li class="nav-item">
        <a class="nav-link" href="telemetria.php">
          <i class="fas fa-chart-line"></i>
          <span>Telemetría</span>
        </a>
      </li>

      <!-- ===================================================== INICIO AGREGADO: Salud de Sensores (Proyecto Huerta) -->
      <li class="nav-item">
        <a class="nav-link" href="salud_sensores.php">
          <i class="fas fa-heartbeat"></i>
          <span>Salud de sensores</span>
        </a>
      </li>
      <!-- ===================================================== FIN AGREGADO: Salud de Sensores  -->

      <!-- Nav Item - Configuración de Alertas -->
      <li class="nav-item">
        <a class="nav-link" href="config_alertas.php">
          <i class="fas fa-exclamation-triangle"></i>
          <span>Configurar Alertas</span>
        </a>
      </li>

      <!-- Nav Item - Puntos de medición -->
      <li class="nav-item">
        <a class="nav-link" href="puntos.php">
          <i class="fas fa-map-marker-alt"></i>
          <span>Puntos</span>
        </a>
      </li>

      <!-- Nav Item - Tokens (gestión de API) -->
      <li class="nav-item">
        <a class="nav-link" href="tokens.php">
          <i class="fas fa-key"></i>
          <span>Tokens</span>
        </a>
      </li>

      <!-- Nav Item - Historial de alertas -->
      <li class="nav-item">
        <a class="nav-link" href="alertas.php">
          <i class="fas fa-bell"></i>
          <span>Historial de alertas</span>
        </a>
      </li>
      <?php /* } */ ?>
      <!-- Divider -->
      <hr class="sidebar-divider d-none d-md-block">

      <!-- Sidebar Toggler (Sidebar) -->
      <div class="text-center d-none d-md-inline">
        <button class="rounded-circle border-0" id="sidebarToggle"></button>
      </div>

    </ul>
    <!-- End of Sidebar -->

    <!-- Content Wrapper -->
    <div id="content-wrapper" class="d-flex flex-column">

      <!-- Main Content -->
      <div id="content">

        <!-- Topbar -->
        <nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 static-top shadow">

          <!-- Sidebar Toggle (Topbar) -->
          <button id="sidebarToggleTop" class="btn btn-link d-md-none rounded-circle mr-3">
            <i class="fa fa-bars"></i>
          </button>

         

          <!-- Topbar Navbar -->
          <ul class="navbar-nav ml-auto">

            <!-- Nav Item - Search Dropdown (Visible Only XS) -->
            <li class="nav-item dropdown no-arrow d-sm-none">
              <a class="nav-link dropdown-toggle" href="#" id="searchDropdown" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fas fa-search fa-fw"></i>
              </a>
              <!-- Dropdown - Messages -->
              <div class="dropdown-menu dropdown-menu-right p-3 shadow animated--grow-in" aria-labelledby="searchDropdown">
                <form class="form-inline mr-auto w-100 navbar-search">
                  <div class="input-group">
                    <input type="text" class="form-control bg-light border-0 small" placeholder="Search for..." aria-label="Search" aria-describedby="basic-addon2">
                    <div class="input-group-append">
                      <button class="btn btn-primary" type="button">
                        <i class="fas fa-search fa-sm"></i>
                      </button>
                    </div>
                  </div>
                </form>
              </div>
            </li>

            <!-- Nav Item - Alerts -->
            <li class="nav-item dropdown no-arrow mx-1">
              <a class="nav-link dropdown-toggle" href="#" id="alertsDropdown" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fas fa-bell fa-fw"></i>
                <!-- Counter - Alerts -->
                <span id="alertsCounter" class="badge badge-danger badge-counter">0</span>
              </a>
              <!-- Dropdown - Alerts -->
              <div class="dropdown-list dropdown-menu dropdown-menu-right shadow animated--grow-in" aria-labelledby="alertsDropdown" style="width: 20rem;">
                <h6 class="dropdown-header">
                  Alerts Center
                </h6>
                <!-- Lista dinámica de alertas -->
                <div id="alertsList" class="list-group list-group-flush">
                  <a class="dropdown-item text-center small text-gray-500" href="javascript:void(0)" id="noAlertsMsg">No hay alertas nuevas</a>
                </div>
                <div class="dropdown-divider"></div>
                <a class="dropdown-item text-center small text-gray-500" href="javascript:void(0)" id="clearAlerts">Borrar todas</a>
              </div>
            </li>

            <!-- Nav Item - Messages -->
            <li class="nav-item dropdown no-arrow mx-1">
              <a class="nav-link dropdown-toggle" href="#" id="messagesDropdown" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fas fa-envelope fa-fw"></i>
                <!-- Counter - Messages -->
                <span id="messagesCounter" class="badge badge-danger badge-counter">0</span>
              </a>
              <!-- Dropdown - Messages -->
              <div class="dropdown-list dropdown-menu dropdown-menu-right shadow animated--grow-in" aria-labelledby="messagesDropdown" style="width: 20rem;">
                <h6 class="dropdown-header">
                  Message Center
                </h6>
                <!-- Lista dinámica de mensajes -->
                <div id="messagesList" class="list-group list-group-flush">
                  <a class="dropdown-item text-center small text-gray-500" href="javascript:void(0)" id="noMessagesMsg">Sin mensajes</a>
                </div>
                <div class="dropdown-divider"></div>
                <!-- Opción para enviar un nuevo mensaje -->
                <a class="dropdown-item text-center small text-gray-500" href="javascript:void(0)" data-toggle="modal" data-target="#sendMessageModal">Nuevo mensaje</a>
              </div>
            </li>

            <div class="topbar-divider d-none d-sm-block"></div>

            <!-- Nav Item - User Information -->
            <li class="nav-item dropdown no-arrow">
              <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <span class="mr-2 d-none d-lg-inline text-gray-600 small"><?php echo $_SESSION["s_usuario"] ?? 'Invitado'; ?></span>
<!--                <img class="img-profile rounded-circle" src="https://source.unsplash.com/QAB-WJcbgJk/60x60">-->
                <img class="img-profile rounded-circle" src="img/user.png">
              </a>
              <!-- Dropdown - User Information -->
              <div class="dropdown-menu dropdown-menu-right shadow animated--grow-in" aria-labelledby="userDropdown">
                <a class="dropdown-item" href="#">
                  <i class="fas fa-user fa-sm fa-fw mr-2 text-gray-400"></i>
                  Profile
                </a>
                <a class="dropdown-item" href="#">
                  <i class="fas fa-cogs fa-sm fa-fw mr-2 text-gray-400"></i>
                  Settings
                </a>
                <a class="dropdown-item" href="#">
                  <i class="fas fa-list fa-sm fa-fw mr-2 text-gray-400"></i>
                  Activity Log
                </a>
                <div class="dropdown-divider"></div>
                <a class="dropdown-item" href="#" data-toggle="modal" data-target="#logoutModal">
                  <i class="fas fa-sign-out-alt fa-sm fa-fw mr-2 text-gray-400"></i>
                  Cerrar Sesión
                </a>
              </div>
            </li>

          </ul>

        </nav>
        <!-- End of Topbar -->