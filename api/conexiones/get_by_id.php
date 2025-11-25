<?php
// api/conexiones/get_by_id.php
require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

$conexion_id = $_GET['id'] ?? 0;

if (!$conexion_id) {
    responderJSON(['error' => 'ID de conexión requerido'], 400);
}

try {
    $stmt = $pdo->prepare("
        SELECT 
            c.*,
            e_orig.nombre as empresa_origen_nombre,
            e_dest.nombre as empresa_destino_nombre,
            m.nombre as material_nombre
        FROM conexiones c
        JOIN empresas e_orig ON c.empresa_origen_id = e_orig.id
        JOIN empresas e_dest ON c.empresa_destino_id = e_dest.id
        JOIN materiales m ON c.material_id = m.id
        WHERE c.id = ? AND (c.empresa_origen_id = ? OR c.empresa_destino_id = ?)
    ");
    $stmt->execute([$conexion_id, $auth['empresa_id'], $auth['empresa_id']]);
    $conexion = $stmt->fetch();

    if (!$conexion) {
        responderJSON(['error' => 'Conexión no encontrada'], 404);
    }

    responderJSON([
        'success' => true,
        'conexion' => $conexion
    ]);

} catch(PDOException $e) {
    error_log("Error obteniendo conexión: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>