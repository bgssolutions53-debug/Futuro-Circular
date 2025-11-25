<?php
// api/transacciones/get_all.php (CORREGIDO)
require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

try {
    $estado_filtro = $_GET['estado'] ?? '';
    $material_filtro = $_GET['material'] ?? '';
    $fecha_filtro = $_GET['fecha'] ?? '';
    
    $query = "
        SELECT 
            t.*,
            CASE 
                WHEN t.empresa_vendedora_id = ? THEN e_comp.nombre 
                ELSE e_vend.nombre 
            END as empresa_nombre,
            CASE 
                WHEN t.empresa_vendedora_id = ? THEN e_comp.id 
                ELSE e_vend.id 
            END as empresa_id,
            CASE 
                WHEN t.empresa_vendedora_id = ? THEN e_comp.ciudad 
                ELSE e_vend.ciudad 
            END as empresa_ciudad,
            CASE 
                WHEN t.empresa_vendedora_id = ? THEN 'venta' 
                ELSE 'compra' 
            END as tipo_transaccion,
            m.nombre as material_nombre,
            m.unidad_medida
        FROM transacciones t
        JOIN empresas e_vend ON t.empresa_vendedora_id = e_vend.id
        JOIN empresas e_comp ON t.empresa_compradora_id = e_comp.id
        JOIN materiales m ON t.material_id = m.id
        WHERE (t.empresa_vendedora_id = ? OR t.empresa_compradora_id = ?)
    ";

    $params = [
        $auth['empresa_id'], $auth['empresa_id'], $auth['empresa_id'], 
        $auth['empresa_id'], $auth['empresa_id'], $auth['empresa_id']
    ];

    if (!empty($estado_filtro)) {
        $query .= " AND t.estado = ?";
        $params[] = $estado_filtro;
    }

    if (!empty($material_filtro)) {
        $query .= " AND m.nombre LIKE ?";
        $params[] = "%{$material_filtro}%";
    }

    if (!empty($fecha_filtro)) {
        switch($fecha_filtro) {
            case 'week':
                $query .= " AND t.fecha_creacion >= DATE_SUB(NOW(), INTERVAL 1 WEEK)";
                break;
            case 'month':
                $query .= " AND t.fecha_creacion >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
                break;
            case 'quarter':
                $query .= " AND t.fecha_creacion >= DATE_SUB(NOW(), INTERVAL 3 MONTH)";
                break;
            case 'year':
                $query .= " AND t.fecha_creacion >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
                break;
        }
    }

    $query .= " ORDER BY t.fecha_creacion DESC";

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $transacciones = $stmt->fetchAll();

    responderJSON([
        'success' => true,
        'transacciones' => $transacciones
    ]);

} catch(PDOException $e) {
    error_log("Error obteniendo transacciones: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>