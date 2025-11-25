<?php
// api/notificaciones/mark_read.php
require_once '../../config/database.php';

configurarCORS();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderJSON(['error' => 'Método no permitido'], 405);
}

$auth = verificarAutenticacion();
$input = json_decode(file_get_contents('php://input'), true);

$notificacion_id = $input['notificacion_id'] ?? 0;

try {
    $stmt = $pdo->prepare("
        UPDATE notificaciones 
        SET leida = 1 
        WHERE id = ? AND empresa_id = ?
    ");
    $stmt->execute([$notificacion_id, $auth['empresa_id']]);

    responderJSON([
        'success' => true,
        'message' => 'Notificación marcada como leída'
    ]);

} catch(PDOException $e) {
    error_log("Error marcando notificación: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>