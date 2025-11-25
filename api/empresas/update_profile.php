<?php
// api/empresas/update_profile.php
require_once '../../config/database.php';

configurarCORS();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderJSON(['error' => 'Método no permitido'], 405);
}

$auth = verificarAutenticacion();
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    responderJSON(['error' => 'Datos JSON inválidos'], 400);
}

$nombre = trim($input['nombre'] ?? '');
$descripcion = trim($input['descripcion'] ?? '');
$sitio_web = trim($input['sitio_web'] ?? '');
$telefono = trim($input['telefono'] ?? '');

try {
    $pdo->beginTransaction();

    // Actualizar empresa
    $stmt = $pdo->prepare("
        UPDATE empresas 
        SET descripcion = ?, sitio_web = ? 
        WHERE id = ?
    ");
    $stmt->execute([$descripcion, $sitio_web, $auth['empresa_id']]);

    // Actualizar usuario
    $stmt = $pdo->prepare("
        UPDATE usuarios 
        SET telefono = ? 
        WHERE id = ?
    ");
    $stmt->execute([$telefono, $auth['user_id']]);

    $pdo->commit();

    responderJSON([
        'success' => true,
        'message' => 'Perfil actualizado exitosamente'
    ]);

} catch(PDOException $e) {
    $pdo->rollback();
    error_log("Error actualizando perfil: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>