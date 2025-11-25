<?php
// api/mensajes/get_messages.php (CORREGIDO)
require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

$conversacion_id = $_GET['conversacion_id'] ?? 0;

if (!$conversacion_id) {
    responderJSON(['error' => 'ID de conversaci¨®n requerido'], 400);
}

try {
    // Verificar acceso a la conversaci¨®n
    $stmt = $pdo->prepare("
        SELECT c.id 
        FROM conversaciones conv
        JOIN conexiones c ON conv.conexion_id = c.id
        WHERE conv.id = ? AND (c.empresa_origen_id = ? OR c.empresa_destino_id = ?)
    ");
    $stmt->execute([$conversacion_id, $auth['empresa_id'], $auth['empresa_id']]);
    
    if (!$stmt->fetch()) {
        responderJSON(['error' => 'Conversaci¨®n no encontrada'], 404);
    }

    // Obtener mensajes
    $stmt = $pdo->prepare("
        SELECT 
            m.*,
            e.nombre as empresa_nombre,
            e.logo_url as empresa_logo
        FROM mensajes m
        JOIN empresas e ON m.remitente_empresa_id = e.id
        WHERE m.conversacion_id = ?
        ORDER BY m.fecha_envio ASC
    ");
    $stmt->execute([$conversacion_id]);
    $mensajes = $stmt->fetchAll();

    // Marcar mensajes como le¨ªdos
    $stmt = $pdo->prepare("
        UPDATE mensajes 
        SET leido = 1 
        WHERE conversacion_id = ? AND remitente_empresa_id != ? AND leido = 0
    ");
    $stmt->execute([$conversacion_id, $auth['empresa_id']]);

    responderJSON([
        'success' => true,
        'mensajes' => $mensajes
    ]);

} catch(PDOException $e) {
    error_log("Error obteniendo mensajes: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>