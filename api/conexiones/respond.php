<?php
// api/conexiones/respond.php (CORREGIDO)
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

$conexion_id = $input['conexion_id'] ?? 0;
$respuesta = $input['respuesta'] ?? ''; // 'aceptar' o 'rechazar'
$mensaje = trim($input['mensaje'] ?? '');

// Validaciones
if (empty($conexion_id) || !in_array($respuesta, ['aceptar', 'rechazar'])) {
    responderJSON(['error' => 'Datos inválidos'], 400);
}

try {
    // Verificar que la conexión existe y está pendiente
    $stmt = $pdo->prepare("
        SELECT c.*, e_orig.nombre as empresa_origen_nombre 
        FROM conexiones c
        JOIN empresas e_orig ON c.empresa_origen_id = e_orig.id
        WHERE c.id = ? AND c.empresa_destino_id = ? AND c.estado = 'pendiente'
    ");
    $stmt->execute([$conexion_id, $auth['empresa_id']]);
    $conexion = $stmt->fetch();

    if (!$conexion) {
        responderJSON(['error' => 'Conexión no encontrada o ya procesada'], 404);
    }

    $nuevo_estado = $respuesta === 'aceptar' ? 'aceptada' : 'rechazada';

    $pdo->beginTransaction();

    // Actualizar estado de conexión
    $stmt = $pdo->prepare("
        UPDATE conexiones 
        SET estado = ?, fecha_respuesta = NOW() 
        WHERE id = ?
    ");
    $stmt->execute([$nuevo_estado, $conexion_id]);

    // Obtener conversación
    $stmt = $pdo->prepare("SELECT id FROM conversaciones WHERE conexion_id = ?");
    $stmt->execute([$conexion_id]);
    $conversacion = $stmt->fetch();

    // Enviar mensaje de respuesta si existe
    if (!empty($mensaje) && $conversacion) {
        $stmt = $pdo->prepare("
            INSERT INTO mensajes (conversacion_id, remitente_empresa_id, mensaje) 
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$conversacion['id'], $auth['empresa_id'], $mensaje]);
    }

    // Crear notificación
    $mensaje_notif = $respuesta === 'aceptar' 
        ? 'Tu solicitud de conexión fue aceptada' 
        : 'Tu solicitud de conexión fue rechazada';
    
    $stmt = $pdo->prepare("
        INSERT INTO notificaciones (empresa_id, tipo, titulo, mensaje, url_accion) 
        VALUES (?, 'conexion', ?, ?, ?)
    ");
    $stmt->execute([
        $conexion['empresa_origen_id'],
        ucfirst($respuesta) . ' de conexión',
        $mensaje_notif,
        "/mensajes.html?conexion={$conexion_id}"
    ]);

    // Log de actividad
    $stmt = $pdo->prepare("
        INSERT INTO logs_actividad (usuario_id, empresa_id, accion, descripcion) 
        VALUES (?, ?, 'respuesta_conexion', ?)
    ");
    $stmt->execute([
        $auth['user_id'], 
        $auth['empresa_id'],
        "Conexión {$nuevo_estado} con {$conexion['empresa_origen_nombre']}"
    ]);

    $pdo->commit();

    responderJSON([
        'success' => true,
        'message' => "Conexión {$nuevo_estado} exitosamente",
        'nuevo_estado' => $nuevo_estado
    ]);

} catch(PDOException $e) {
    $pdo->rollback();
    error_log("Error respondiendo conexión: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>