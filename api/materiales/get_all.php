<?php
// api/materiales/get_all.php
require_once '../../config/database.php';

configurarCORS();

try {
    $stmt = $pdo->prepare("
        SELECT 
            c.id as categoria_id, c.nombre as categoria_nombre, c.icono as categoria_icono,
            m.id as material_id, m.nombre as material_nombre, m.descripcion, m.unidad_medida
        FROM categorias_materiales c
        LEFT JOIN materiales m ON c.id = m.categoria_id AND m.activo = 1
        WHERE c.activa = 1
        ORDER BY c.nombre, m.nombre
    ");
    $stmt->execute();
    $resultados = $stmt->fetchAll();

    // Organizar por categorías
    $categorias = [];
    foreach ($resultados as $row) {
        $cat_id = $row['categoria_id'];
        
        if (!isset($categorias[$cat_id])) {
            $categorias[$cat_id] = [
                'id' => $cat_id,
                'nombre' => $row['categoria_nombre'],
                'icono' => $row['categoria_icono'],
                'materiales' => []
            ];
        }
        
        if ($row['material_id']) {
            $categorias[$cat_id]['materiales'][] = [
                'id' => $row['material_id'],
                'nombre' => $row['material_nombre'],
                'descripcion' => $row['descripcion'],
                'unidad_medida' => $row['unidad_medida']
            ];
        }
    }

    responderJSON([
        'success' => true,
        'categorias' => array_values($categorias)
    ]);

} catch(PDOException $e) {
    error_log("Error obteniendo materiales: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>