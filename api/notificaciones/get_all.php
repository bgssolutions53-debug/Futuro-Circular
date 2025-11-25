<?php
// api/notificaciones/get_all.php
require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

try {
    $stmt = $pdo->prepare("
        SELECT * FROM notificaciones 
        WHERE empresa_id = ? 
        ORDER BY fecha_creacion DESC 
        LIMIT 50
    ");
    $stmt->execute([$auth['empresa_id']]);
    $notificaciones = $stmt->fetchAll();

    responderJSON([
        'success' => true,
        'notificaciones' => $notificaciones
    ]);

} catch(PDOException $e) {
    error_log("Error obteniendo notificaciones: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>