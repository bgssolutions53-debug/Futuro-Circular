<?php
// api/conexiones/get_companies.php
require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

$conexion_id = $_GET['conexion_id'] ?? 0;

if (!$conexion_id) {
    responderJSON(['error' => 'ID de conexi車n requerido'], 400);
}

try {
    // Obtener empresas de la conexi車n
    $stmt = $pdo->prepare("
        SELECT 
            CASE 
                WHEN c.empresa_origen_id = ? THEN e_dest.id 
                ELSE e_orig.id 
            END as id,
            CASE 
                WHEN c.empresa_origen_id = ? THEN e_dest.nombre 
                ELSE e_orig.nombre 
            END as nombre
        FROM conexiones c
        JOIN empresas e_orig ON c.empresa_origen_id = e_orig.id
        JOIN empresas e_dest ON c.empresa_destino_id = e_dest.id
        WHERE c.id = ? AND (c.empresa_origen_id = ? OR c.empresa_destino_id = ?)
    ");
    $stmt->execute([$auth['empresa_id'], $auth['empresa_id'], $conexion_id, $auth['empresa_id'], $auth['empresa_id']]);
    $empresa = $stmt->fetch();

    if (!$empresa) {
        responderJSON(['error' => 'Conexi車n no encontrada'], 404);
    }

    responderJSON([
        'success' => true,
        'empresas' => [$empresa]
    ]);

} catch(PDOException $e) {
    error_log("Error obteniendo empresas de conexi車n: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>