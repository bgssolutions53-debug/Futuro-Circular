<?php
// api/mensajes/send_message.php (CORREGIDO)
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

$conversacion_id = $input['conversacion_id'] ?? 0;
$mensaje = trim($input['mensaje'] ?? '');

// Validaciones
if (empty($conversacion_id) || empty($mensaje)) {
    responderJSON(['error' => 'Conversación y mensaje son requeridos'], 400);
}

try {
    // Verificar acceso a la conversación
    $stmt = $pdo->prepare("
        SELECT 
            c.id as conexion_id,
            CASE 
                WHEN c.empresa_origen_id = ? THEN c.empresa_destino_id 
                ELSE c.empresa_origen_id 
            END as empresa_destino_id
        FROM conversaciones conv
        JOIN conexiones c ON conv.conexion_id = c.id
        WHERE conv.id = ? AND (c.empresa_origen_id = ? OR c.empresa_destino_id = ?)
    ");
    $stmt->execute([$auth['empresa_id'], $conversacion_id, $auth['empresa_id'], $auth['empresa_id']]);
    $conversacion = $stmt->fetch();
    
    if (!$conversacion) {
        responderJSON(['error' => 'Conversación no encontrada'], 404);
    }

    $pdo->beginTransaction();

    // Insertar mensaje
    $stmt = $pdo->prepare("
        INSERT INTO mensajes (conversacion_id, remitente_empresa_id, mensaje) 
        VALUES (?, ?, ?)
    ");
    $stmt->execute([$conversacion_id, $auth['empresa_id'], $mensaje]);
    $mensaje_id = $pdo->lastInsertId();

    // Actualizar última actividad de la conversación
    $stmt = $pdo->prepare("
        UPDATE conversaciones 
        SET ultima_actividad = NOW() 
        WHERE id = ?
    ");
    $stmt->execute([$conversacion_id]);

    // Crear notificación
    $stmt = $pdo->prepare("
        INSERT INTO notificaciones (empresa_id, tipo, titulo, mensaje, url_accion) 
        VALUES (?, 'mensaje', 'Nuevo mensaje', ?, ?)
    ");
    $stmt->execute([
        $conversacion['empresa_destino_id'],
        substr($mensaje, 0, 100) . (strlen($mensaje) > 100 ? '...' : ''),
        "/mensajes.html?conversacion={$conversacion_id}"
    ]);

    $pdo->commit();

    responderJSON([
        'success' => true,
        'message' => 'Mensaje enviado exitosamente',
        'mensaje_id' => $mensaje_id
    ]);

} catch(PDOException $e) {
    $pdo->rollback();
    error_log("Error enviando mensaje: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>