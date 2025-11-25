<?php
// api/transacciones/create.php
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
$empresa_compradora_id = $input['empresa_compradora_id'] ?? 0;
$material_id = $input['material_id'] ?? 0;
$cantidad = floatval($input['cantidad'] ?? 0);
$precio_unitario = floatval($input['precio_unitario'] ?? 0);
$fecha_entrega = $input['fecha_entrega'] ?? '';
$notas = trim($input['notas'] ?? '');

// Validaciones
if (empty($conexion_id) || empty($empresa_compradora_id) || empty($material_id)) {
    responderJSON(['error' => 'Datos incompletos'], 400);
}

if ($cantidad <= 0 || $precio_unitario <= 0) {
    responderJSON(['error' => 'Cantidad y precio deben ser mayores a 0'], 400);
}

try {
    // Verificar que la conexión existe y está aceptada
    $stmt = $pdo->prepare("
        SELECT id FROM conexiones 
        WHERE id = ? AND estado = 'aceptada' 
        AND (empresa_origen_id = ? OR empresa_destino_id = ?)
    ");
    $stmt->execute([$conexion_id, $auth['empresa_id'], $auth['empresa_id']]);
    
    if (!$stmt->fetch()) {
        responderJSON(['error' => 'Conexión no válida'], 400);
    }

    $total = $cantidad * $precio_unitario;

    $pdo->beginTransaction();

    // Crear transacción
    $stmt = $pdo->prepare("
        INSERT INTO transacciones (
            conexion_id, empresa_vendedora_id, empresa_compradora_id, 
            material_id, cantidad, precio_unitario, total, 
            fecha_entrega, notas, estado
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'negociando')
    ");
    $stmt->execute([
        $conexion_id, $auth['empresa_id'], $empresa_compradora_id,
        $material_id, $cantidad, $precio_unitario, $total,
        $fecha_entrega, $notas
    ]);
    $transaccion_id = $pdo->lastInsertId();

    // Crear notificación
    $stmt = $pdo->prepare("
        INSERT INTO notificaciones (empresa_id, tipo, titulo, mensaje, url_accion) 
        VALUES (?, 'transaccion', 'Nueva propuesta de transacción', ?, ?)
    ");
    $stmt->execute([
        $empresa_compradora_id,
        "Propuesta de transacción por $" . number_format($total, 2),
        "/transacciones.html?id={$transaccion_id}"
    ]);

    // Log de actividad
    $stmt = $pdo->prepare("
        INSERT INTO logs_actividad (usuario_id, empresa_id, accion, descripcion) 
        VALUES (?, ?, 'nueva_transaccion', ?)
    ");
    $stmt->execute([
        $auth['user_id'], 
        $auth['empresa_id'],
        "Nueva transacción creada por $" . number_format($total, 2)
    ]);

    $pdo->commit();

    responderJSON([
        'success' => true,
        'message' => 'Transacción creada exitosamente',
        'transaccion_id' => $transaccion_id
    ]);

} catch(PDOException $e) {
    $pdo->rollback();
    error_log("Error creando transacción: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>
