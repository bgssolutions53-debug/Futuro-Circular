<?php
// api/transacciones/update_status.php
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

$transaccion_id = $input['transaccion_id'] ?? 0;
$nuevo_estado = $input['estado'] ?? '';

$estados_validos = ['negociando', 'acordada', 'en_transito', 'completada', 'cancelada'];

if (!in_array($nuevo_estado, $estados_validos)) {
    responderJSON(['error' => 'Estado no válido'], 400);
}

try {
    // Verificar que la transacción existe y pertenece al usuario
    $stmt = $pdo->prepare("
        SELECT * FROM transacciones 
        WHERE id = ? AND (empresa_vendedora_id = ? OR empresa_compradora_id = ?)
    ");
    $stmt->execute([$transaccion_id, $auth['empresa_id'], $auth['empresa_id']]);
    $transaccion = $stmt->fetch();

    if (!$transaccion) {
        responderJSON(['error' => 'Transacción no encontrada'], 404);
    }

    $pdo->beginTransaction();

    // Actualizar estado
    $stmt = $pdo->prepare("UPDATE transacciones SET estado = ? WHERE id = ?");
    $stmt->execute([$nuevo_estado, $transaccion_id]);

    // Determinar empresa a notificar
    $empresa_notificar = ($transaccion['empresa_vendedora_id'] == $auth['empresa_id']) 
        ? $transaccion['empresa_compradora_id'] 
        : $transaccion['empresa_vendedora_id'];

    // Crear notificación
    $mensajes_estado = [
        'acordada' => 'Transacción acordada',
        'en_transito' => 'Transacción en tránsito',
        'completada' => 'Transacción completada',
        'cancelada' => 'Transacción cancelada'
    ];

    if (isset($mensajes_estado[$nuevo_estado])) {
        $stmt = $pdo->prepare("
            INSERT INTO notificaciones (empresa_id, tipo, titulo, mensaje, url_accion) 
            VALUES (?, 'transaccion', ?, ?, ?)
        ");
        $stmt->execute([
            $empresa_notificar,
            $mensajes_estado[$nuevo_estado],
            "Estado actualizado: {$mensajes_estado[$nuevo_estado]}",
            "/transacciones.html?id={$transaccion_id}"
        ]);
    }

    // Log de actividad
    $stmt = $pdo->prepare("
        INSERT INTO logs_actividad (usuario_id, empresa_id, accion, descripcion) 
        VALUES (?, ?, 'actualizar_transaccion', ?)
    ");
    $stmt->execute([
        $auth['user_id'], 
        $auth['empresa_id'],
        "Transacción #{$transaccion_id} actualizada a: {$nuevo_estado}"
    ]);

    $pdo->commit();

    responderJSON([
        'success' => true,
        'message' => 'Estado actualizado exitosamente',
        'nuevo_estado' => $nuevo_estado
    ]);

} catch(PDOException $e) {
    $pdo->rollback();
    error_log("Error actualizando transacción: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>