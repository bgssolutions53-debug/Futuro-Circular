<?php
require_once '../../config/database.php';

configurarCORS();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderJSON(['error' => 'Método no permitido'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    responderJSON(['error' => 'Datos JSON inválidos'], 400);
}

$email = trim($input['email'] ?? '');
$password = $input['password'] ?? '';

// Validaciones
if (empty($email) || empty($password)) {
    responderJSON(['error' => 'Email y contraseña son requeridos'], 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responderJSON(['error' => 'Email inválido'], 400);
}

try {
    // Buscar usuario con su empresa
    $stmt = $pdo->prepare("
        SELECT 
            u.id, u.nombre, u.apellido, u.email, u.password, u.activo,
            e.id as empresa_id, e.nombre as empresa_nombre, e.logo_url, e.verificada
        FROM usuarios u 
        LEFT JOIN empresas e ON u.id = e.usuario_id 
        WHERE u.email = ? AND u.activo = 1
    ");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user) {
        responderJSON(['error' => 'Credenciales incorrectas'], 401);
    }

    if (!password_verify($password, $user['password'])) {
        responderJSON(['error' => 'Credenciales incorrectas'], 401);
    }

    if (!$user['empresa_id']) {
        responderJSON(['error' => 'No se encontró empresa asociada'], 400);
    }

    // Actualizar último acceso
    $updateStmt = $pdo->prepare("UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?");
    $updateStmt->execute([$user['id']]);

    // Iniciar sesión
    iniciarSesion();
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['empresa_id'] = $user['empresa_id'];
    $_SESSION['user_name'] = $user['nombre'] . ' ' . $user['apellido'];
    $_SESSION['empresa_nombre'] = $user['empresa_nombre'];

    // Log de actividad
    $logStmt = $pdo->prepare("
        INSERT INTO logs_actividad (usuario_id, empresa_id, accion, descripcion, ip_address, user_agent) 
        VALUES (?, ?, 'login', 'Usuario inició sesión', ?, ?)
    ");
    $logStmt->execute([
        $user['id'], 
        $user['empresa_id'], 
        $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);

    responderJSON([
        'success' => true,
        'message' => 'Login exitoso',
        'user' => [
            'id' => $user['id'],
            'nombre' => $user['nombre'],
            'apellido' => $user['apellido'],
            'email' => $user['email'],
            'empresa_id' => $user['empresa_id'],
            'empresa_nombre' => $user['empresa_nombre'],
            'verificada' => (bool)$user['verificada']
        ],
        'redirect' => '/dashboard.html'
    ]);

} catch(PDOException $e) {
    error_log("Error en login: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>