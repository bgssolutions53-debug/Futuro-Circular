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

// Datos del usuario
$nombre = trim($input['nombre'] ?? '');
$apellido = trim($input['apellido'] ?? '');
$email = trim($input['email'] ?? '');
$telefono = trim($input['telefono'] ?? '');
$password = $input['password'] ?? '';

// Datos de la empresa
$empresaNombre = trim($input['empresaNombre'] ?? '');
$rfc = strtoupper(trim($input['rfc'] ?? ''));
$sector = $input['sector'] ?? '';
$direccion = trim($input['direccion'] ?? '');
$ciudad = trim($input['ciudad'] ?? '');
$estado = $input['estado'] ?? '';
$empleados = $input['empleados'] ?? '';
$tipoEmpresa = $input['tipoEmpresa'] ?? '';
$descripcion = trim($input['descripcion'] ?? '');
$materiales = $input['materiales'] ?? [];

// Validaciones básicas
if (empty($nombre) || empty($apellido) || empty($email) || empty($password)) {
    responderJSON(['error' => 'Nombre, apellido, email y contraseña son requeridos'], 400);
}

if (empty($empresaNombre) || empty($rfc) || empty($sector) || empty($tipoEmpresa)) {
    responderJSON(['error' => 'Datos de empresa incompletos'], 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responderJSON(['error' => 'Email inválido'], 400);
}

if (strlen($password) < 6) {
    responderJSON(['error' => 'La contraseña debe tener al menos 6 caracteres'], 400);
}

if (empty($materiales)) {
    responderJSON(['error' => 'Debe seleccionar al menos un material'], 400);
}

try {
    $pdo->beginTransaction();

    // Verificar email único
    $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        responderJSON(['error' => 'El email ya está registrado'], 400);
    }

    // Verificar RFC único
    $stmt = $pdo->prepare("SELECT id FROM empresas WHERE rfc = ?");
    $stmt->execute([$rfc]);
    if ($stmt->fetch()) {
        responderJSON(['error' => 'El RFC ya está registrado'], 400);
    }

    // Crear usuario
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("
        INSERT INTO usuarios (nombre, apellido, email, password, telefono, fecha_registro) 
        VALUES (?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([$nombre, $apellido, $email, $hashedPassword, $telefono]);
    $userId = $pdo->lastInsertId();

    // Crear empresa
    $stmt = $pdo->prepare("
        INSERT INTO empresas (
            usuario_id, nombre, rfc, sector, direccion, ciudad, estado, 
            numero_empleados, tipo_empresa, descripcion, fecha_creacion
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([
        $userId, $empresaNombre, $rfc, $sector, $direccion, 
        $ciudad, $estado, $empleados, $tipoEmpresa, $descripcion
    ]);
    $empresaId = $pdo->lastInsertId();

    // Agregar materiales
    foreach ($materiales as $materialNombre) {
        // Buscar o crear material
        $stmt = $pdo->prepare("
            SELECT m.id FROM materiales m 
            JOIN categorias_materiales c ON m.categoria_id = c.id 
            WHERE LOWER(m.nombre) LIKE LOWER(?)
        ");
        $stmt->execute(["%$materialNombre%"]);
        $material = $stmt->fetch();

        if (!$material) {
            // Crear material en categoría "otros"
            $stmt = $pdo->prepare("SELECT id FROM categorias_materiales WHERE nombre = 'Otros' LIMIT 1");
            $stmt->execute();
            $categoria = $stmt->fetch();
            
            if (!$categoria) {
                $stmt = $pdo->prepare("INSERT INTO categorias_materiales (nombre, descripcion) VALUES ('Otros', 'Otros materiales')");
                $stmt->execute();
                $categoriaId = $pdo->lastInsertId();
            } else {
                $categoriaId = $categoria['id'];
            }

            $stmt = $pdo->prepare("INSERT INTO materiales (categoria_id, nombre) VALUES (?, ?)");
            $stmt->execute([$categoriaId, $materialNombre]);
            $materialId = $pdo->lastInsertId();
        } else {
            $materialId = $material['id'];
        }

        // Asociar material con empresa
        $stmt = $pdo->prepare("
            INSERT INTO empresa_materiales (empresa_id, material_id, tipo_manejo, disponible) 
            VALUES (?, ?, ?, 1)
        ");
        $stmt->execute([$empresaId, $materialId, $tipoEmpresa === 'generador' ? 'genera' : 'necesita']);
    }

    // Log de registro
    $stmt = $pdo->prepare("
        INSERT INTO logs_actividad (usuario_id, empresa_id, accion, descripcion, ip_address) 
        VALUES (?, ?, 'register', 'Nuevo registro de empresa', ?)
    ");
    $stmt->execute([$userId, $empresaId, $_SERVER['REMOTE_ADDR'] ?? 'unknown']);

    $pdo->commit();

    responderJSON([
        'success' => true,
        'message' => 'Registro exitoso',
        'user_id' => $userId,
        'empresa_id' => $empresaId
    ]);

} catch(PDOException $e) {
    $pdo->rollback();
    error_log("Error en registro: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>