<?php
// api/transacciones/get_by_id.php
require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

$transaccion_id = $_GET['id'] ?? 0;

if (!$transaccion_id) {
    responderJSON(['error' => 'ID de transacci¨®n requerido'], 400);
}

try {
    $stmt = $pdo->prepare("
        SELECT 
            t.*,
            e_vend.nombre as empresa_vendedora_nombre,
            e_vend.ciudad as empresa_vendedora_ciudad,
            e_comp.nombre as empresa_compradora_nombre,
            e_comp.ciudad as empresa_compradora_ciudad,
            m.nombre as material_nombre,
            m.unidad_medida,
            c.id as conexion_id
        FROM transacciones t
        JOIN empresas e_vend ON t.empresa_vendedora_id = e_vend.id
        JOIN empresas e_comp ON t.empresa_compradora_id = e_comp.id
        JOIN materiales m ON t.material_id = m.id
        JOIN conexiones c ON t.conexion_id = c.id
        WHERE t.id = ? AND (t.empresa_vendedora_id = ? OR t.empresa_compradora_id = ?)
    ");
    $stmt->execute([$transaccion_id, $auth['empresa_id'], $auth['empresa_id']]);
    $transaccion = $stmt->fetch();

    if (!$transaccion) {
        responderJSON(['error' => 'Transacci¨®n no encontrada'], 404);
    }

    responderJSON([
        'success' => true,
        'transaccion' => $transaccion
    ]);

} catch(PDOException $e) {
    error_log("Error obteniendo transacci¨®n: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>