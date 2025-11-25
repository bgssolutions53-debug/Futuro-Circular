<?php
// api/conexiones/create.php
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

$empresa_destino_id = $input['empresa_id'] ?? 0;
$material_id = $input['material_id'] ?? 0;
$mensaje_inicial = trim($input['mensaje'] ?? '');

// Validaciones
if (empty($empresa_destino_id) || empty($material_id)) {
    responderJSON(['error' => 'Empresa y material son requeridos'], 400);
}

if ($empresa_destino_id == $auth['empresa_id']) {
    responderJSON(['error' => 'No puedes conectarte contigo mismo'], 400);
}

try {
    // Verificar que la empresa destino existe y está activa
    $stmt = $pdo->prepare("SELECT id, nombre FROM empresas WHERE id = ? AND activa = 1");
    $stmt->execute([$empresa_destino_id]);
    $empresa_destino = $stmt->fetch();

    if (!$empresa_destino) {
        responderJSON(['error' => 'Empresa no encontrada'], 404);
    }

    // Verificar que no existe una conexión previa
    $stmt = $pdo->prepare("
        SELECT id, estado FROM conexiones 
        WHERE ((empresa_origen_id = ? AND empresa_destino_id = ?) 
               OR (empresa_origen_id = ? AND empresa_destino_id = ?))
        AND material_id = ?
    ");
    $stmt->execute([
        $auth['empresa_id'], $empresa_destino_id,
        $empresa_destino_id, $auth['empresa_id'],
        $material_id
    ]);
    $conexion_existente = $stmt->fetch();

    if ($conexion_existente) {
        $estado_texto = [
            'pendiente' => 'pendiente',
            'aceptada' => 'ya establecida',
            'rechazada' => 'fue rechazada anteriormente',
            'bloqueada' => 'está bloqueada'
        ];
        
        responderJSON([
            'error' => "Ya existe una conexión que está {$estado_texto[$conexion_existente['estado']]}"
        ], 400);
    }

    // Verificar que el material existe
    $stmt = $pdo->prepare("SELECT nombre FROM materiales WHERE id = ?");
    $stmt->execute([$material_id]);
    $material = $stmt->fetch();

    if (!$material) {
        responderJSON(['error' => 'Material no encontrado'], 404);
    }

    // Calcular puntuación de compatibilidad (simplificado)
    $puntuacion_compatibilidad = 0.85; // Placeholder

    $pdo->beginTransaction();

    // Crear conexión
    $stmt = $pdo->prepare("
        INSERT INTO conexiones (
            empresa_origen_id, empresa_destino_id, material_id, 
            mensaje_inicial, puntuacion_compatibilidad
        ) VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $auth['empresa_id'], $empresa_destino_id, $material_id,
        $mensaje_inicial, $puntuacion_compatibilidad
    ]);
    $conexion_id = $pdo->lastInsertId();

    // Crear conversación
    $stmt = $pdo->prepare("INSERT INTO conversaciones (conexion_id) VALUES (?)");
    $stmt->execute([$conexion_id]);
    $conversacion_id = $pdo->lastInsertId();

    // Enviar mensaje inicial si existe
    if (!empty($mensaje_inicial)) {
        $stmt = $pdo->prepare("
            INSERT INTO mensajes (conversacion_id, remitente_empresa_id, mensaje) 
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$conversacion_id, $auth['empresa_id'], $mensaje_inicial]);
    }

    // Crear notificación
    $stmt = $pdo->prepare("
        INSERT INTO notificaciones (empresa_id, tipo, titulo, mensaje, url_accion) 
        VALUES (?, 'nueva_conexion', ?, ?, ?)
    ");
    $stmt->execute([
        $empresa_destino_id,
        'Nueva solicitud de conexión',
        "Solicitud de conexión para {$material['nombre']}",
        "/mensajes.html?conexion={$conexion_id}"
    ]);

    // Log de actividad
    $stmt = $pdo->prepare("
        INSERT INTO logs_actividad (usuario_id, empresa_id, accion, descripcion) 
        VALUES (?, ?, 'nueva_conexion', ?)
    ");
    $stmt->execute([
        $auth['user_id'], 
        $auth['empresa_id'],
        "Solicitud de conexión enviada a {$empresa_destino['nombre']}"
    ]);

    $pdo->commit();

    responderJSON([
        'success' => true,
        'message' => 'Solicitud de conexión enviada exitosamente',
        'conexion_id' => $conexion_id,
        'conversacion_id' => $conversacion_id
    ]);

} catch(PDOException $e) {
    $pdo->rollback();
    error_log("Error creando conexión: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>