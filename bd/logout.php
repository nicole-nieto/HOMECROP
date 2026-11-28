<?php
/* Temporal para pruebas sin sesión:
session_start();
unset($_SESSION['s_usuario']);
unset($_SESSION['s_rol']);
session_destroy();
*/
header('Location: ../index.php');
exit;