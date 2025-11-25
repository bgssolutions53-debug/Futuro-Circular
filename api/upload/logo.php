<?php
// api/upload/logo.php
require_once '../../config/database.php';

configurarCORS();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderJSON(['error' => 'Método no permitido'], 405);
}

$auth = verificarAutenticacion();

if (!isset($_FILES['logo'])) {
    responderJSON(['error' => 'No se recibió archivo'], 400);
}

$file = $_FILES['logo'];

// Validaciones
$allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
$max_size = 5 * 1024 * 1024; // 5MB

if (!in_array($file['type'], $allowed_types)) {
    responderJSON(['error' => 'Tipo de archivo no permitido'], 400);
}

if ($file['size'] > $max_size) {
    responderJSON(['error' => 'Archivo muy grande (máximo 5MB)'], 400);
}

try {
    // Crear directorio si no existe
    $upload_dir = '../../uploads/logos/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    // Generar nombre único
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'logo_' . $auth['empresa_id'] . '_' . time() . '.' . $extension;
    $filepath = $upload_dir . $filename;

    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        // Actualizar base de datos
        $logo_url = '/uploads/logos/' . $filename;
        
        $stmt = $pdo->prepare("UPDATE empresas SET logo_url = ? WHERE id = ?");
        $stmt->execute([$logo_url, $auth['empresa_id']]);

        responderJSON([
            'success' => true,
            'message' => 'Logo subido exitosamente',
            'logo_url' => $logo_url
        ]);
    } else {
        responderJSON(['error' => 'Error subiendo archivo'], 500);
    }

} catch(Exception $e) {
    error_log("Error subiendo logo: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>