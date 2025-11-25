<?php
// api/empresas/get_by_id.php
require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

$empresa_id = $_GET['id'] ?? 0;

if (!$empresa_id) {
    responderJSON(['error' => 'ID de empresa requerido'], 400);
}

try {
    $stmt = $pdo->prepare("
        SELECT 
            e.*,
            u.nombre as contacto_nombre, u.apellido as contacto_apellido, u.email as contacto_email,
            (SELECT AVG(puntuacion) FROM calificaciones WHERE empresa_calificada_id = e.id) as rating_promedio,
            (SELECT COUNT(*) FROM calificaciones WHERE empresa_calificada_id = e.id) as total_reviews,
            (SELECT COUNT(*) FROM conexiones WHERE (empresa_origen_id = e.id OR empresa_destino_id = e.id) AND estado = 'aceptada') as total_conexiones
        FROM empresas e
        JOIN usuarios u ON e.usuario_id = u.id
        WHERE e.id = ? AND e.activa = 1
    ");
    $stmt->execute([$empresa_id]);
    $empresa = $stmt->fetch();

    if (!$empresa) {
        responderJSON(['error' => 'Empresa no encontrada'], 404);
    }

    // Obtener materiales
    $stmt = $pdo->prepare("
        SELECT 
            em.*,
            m.nombre as material_nombre,
            m.descripcion as material_descripcion,
            m.unidad_medida,
            c.nombre as categoria_nombre
        FROM empresa_materiales em
        JOIN materiales m ON em.material_id = m.id
        JOIN categorias_materiales c ON m.categoria_id = c.id
        WHERE em.empresa_id = ? AND em.disponible = 1
        ORDER BY c.nombre, m.nombre
    ");
    $stmt->execute([$empresa_id]);
    $materiales = $stmt->fetchAll();

    $empresa['materiales'] = $materiales;
    $empresa['rating_promedio'] = round((float)$empresa['rating_promedio'], 1);
    $empresa['total_reviews'] = (int)$empresa['total_reviews'];
    $empresa['total_conexiones'] = (int)$empresa['total_conexiones'];
    $empresa['verificada'] = (bool)$empresa['verificada'];

    responderJSON([
        'success' => true,
        'empresa' => $empresa
    ]);

} catch(PDOException $e) {
    error_log("Error obteniendo empresa: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>
