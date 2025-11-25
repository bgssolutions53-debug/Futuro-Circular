<?php
// api/empresas/search.php
require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

try {
    $filtros = [
        'sector' => $_GET['sector'] ?? '',
        'materiales' => $_GET['materiales'] ?? '',
        'ubicacion' => $_GET['ubicacion'] ?? '',
        'tipo_empresa' => $_GET['tipo_empresa'] ?? '',
        'radio_km' => (int)($_GET['radio_km'] ?? 50),
        'busqueda' => $_GET['q'] ?? ''
    ];

    // Construir query base
    $query = "
        SELECT DISTINCT
            e.id, e.nombre, e.sector, e.ciudad, e.estado, e.tipo_empresa,
            e.descripcion, e.logo_url, e.verificada, e.numero_empleados,
            u.nombre as contacto_nombre, u.apellido as contacto_apellido,
            (SELECT AVG(puntuacion) FROM calificaciones WHERE empresa_calificada_id = e.id) as rating_promedio,
            (SELECT COUNT(*) FROM calificaciones WHERE empresa_calificada_id = e.id) as total_reviews,
            (SELECT COUNT(*) FROM conexiones WHERE (empresa_origen_id = e.id OR empresa_destino_id = e.id) AND estado = 'aceptada') as total_conexiones
        FROM empresas e
        JOIN usuarios u ON e.usuario_id = u.id
        WHERE e.activa = 1 AND e.id != ?
    ";

    $params = [$auth['empresa_id']];

    // Aplicar filtros
    if (!empty($filtros['sector'])) {
        $query .= " AND e.sector = ?";
        $params[] = $filtros['sector'];
    }

    if (!empty($filtros['tipo_empresa'])) {
        $query .= " AND e.tipo_empresa = ?";
        $params[] = $filtros['tipo_empresa'];
    }

    if (!empty($filtros['ubicacion'])) {
        $query .= " AND (e.ciudad LIKE ? OR e.estado LIKE ?)";
        $ubicacion = "%{$filtros['ubicacion']}%";
        $params[] = $ubicacion;
        $params[] = $ubicacion;
    }

    if (!empty($filtros['busqueda'])) {
        $query .= " AND (e.nombre LIKE ? OR e.descripcion LIKE ?)";
        $busqueda = "%{$filtros['busqueda']}%";
        $params[] = $busqueda;
        $params[] = $busqueda;
    }

    if (!empty($filtros['materiales'])) {
        $query .= " AND EXISTS (
            SELECT 1 FROM empresa_materiales em2 
            JOIN materiales m2 ON em2.material_id = m2.id 
            WHERE em2.empresa_id = e.id AND m2.nombre LIKE ? AND em2.disponible = 1
        )";
        $params[] = "%{$filtros['materiales']}%";
    }

    $query .= " ORDER BY e.verificada DESC, rating_promedio DESC LIMIT 50";

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $empresas = $stmt->fetchAll();

    // Para cada empresa, obtener materiales específicos
    foreach ($empresas as &$empresa) {
        $stmt = $pdo->prepare("
            SELECT m.id, m.nombre, em.tipo_manejo, em.precio_por_unidad, m.unidad_medida
            FROM empresa_materiales em
            JOIN materiales m ON em.material_id = m.id
            WHERE em.empresa_id = ? AND em.disponible = 1
            ORDER BY m.nombre
        ");
        $stmt->execute([$empresa['id']]);
        $empresa['materiales_detalle'] = $stmt->fetchAll();
        
        // Calcular distancia si tenemos coordenadas (placeholder)
        $empresa['distancia_km'] = rand(5, 50); // Simulado
        
        // Formatear datos
        $empresa['rating_promedio'] = $empresa['rating_promedio'] ? round((float)$empresa['rating_promedio'], 1) : 0;
        $empresa['total_reviews'] = (int)$empresa['total_reviews'];
        $empresa['total_conexiones'] = (int)$empresa['total_conexiones'];
        $empresa['verificada'] = (bool)$empresa['verificada'];
        
        // Crear lista de materiales para mostrar
        $materiales_nombres = array_map(function($mat) {
            return $mat['nombre'];
        }, $empresa['materiales_detalle']);
        $empresa['materiales_disponibles'] = implode(', ', $materiales_nombres);
    }

    responderJSON([
        'success' => true,
        'empresas' => $empresas,
        'total' => count($empresas),
        'filtros_aplicados' => $filtros
    ]);

} catch(PDOException $e) {
    error_log("Error en búsqueda de empresas: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>