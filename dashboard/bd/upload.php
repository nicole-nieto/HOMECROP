<?php
include_once 'conexion.php';
$objeto = new Conexion();
$conexion = $objeto->Conectar();

// ID del registro al que se asociará el archivo
$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
if ($id <= 0) {
    echo json_encode(['ok' => false, 'msg' => 'ID inválido']);
    exit;
}

$resp = ['ok' => false];

// Validar y procesar el archivo recibido
if (isset($_FILES['archivo']) && $_FILES['archivo']['error'] === UPLOAD_ERR_OK) {
    // Ruta donde se guardarán los archivos
    $dirUploads = dirname(__DIR__) . '/uploads/';
    if (!file_exists($dirUploads)) {
        mkdir($dirUploads, 0775, true);
    }
    $originalName = basename($_FILES['archivo']['name']);
    $extension = pathinfo($originalName, PATHINFO_EXTENSION);
    $filename = preg_replace('/[^A-Za-z0-9_.-]/', '_', pathinfo($originalName, PATHINFO_FILENAME));
    $newName = date('Ymd_His') . '_' . $filename;
    if ($extension) {
        $newName .= '.' . $extension;
    }
    $dest = $dirUploads . $newName;
    if (move_uploaded_file($_FILES['archivo']['tmp_name'], $dest)) {
        // Ruta relativa para almacenar en la BD
        $relPath = 'uploads/' . $newName;
        $sqlUpdate = "UPDATE archivos SET archivo = :archivo WHERE id = :id";
        $stmt = $conexion->prepare($sqlUpdate);
        $stmt->bindParam(':archivo', $relPath);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        // Obtener registro actualizado
        $sqlSelect = "SELECT id, subido_por, descripcion, subido_el, COALESCE(archivo,'') as archivo FROM archivos WHERE id = :id";
        $stmt2 = $conexion->prepare($sqlSelect);
        $stmt2->bindParam(':id', $id);
        $stmt2->execute();
        $data = $stmt2->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    } else {
        $resp['msg'] = 'No se pudo guardar el archivo';
    }
} else {
    $resp['msg'] = 'Archivo no recibido';
}
echo json_encode($resp);
$conexion = null;