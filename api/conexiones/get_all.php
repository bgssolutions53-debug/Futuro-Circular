<?php
// api/conexiones/get_all.php
require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

try {
    $estado_filtro = $_GET['estado'] ?? '';
    
    $query = "
        SELECT 
            c.*,
            CASE 
                WHEN c.empresa_origen_id = ? THEN e_dest.nombre 
                ELSE e_orig.nombre 
            END as empresa_nombre,
            CASE 
                WHEN c.empresa_origen_id = ? THEN e_dest.id 
                ELSE e_orig.id 
            END as empresa_id,
            CASE 
                WHEN c.empresa_origen_id = ? THEN e_dest.logo_url 
                ELSE e_orig.logo_url 
            END as empresa_logo,
            CASE 
                WHEN c.empresa_origen_id = ? THEN e_dest.ciudad 
                ELSE e_orig.ciudad 
            END as empresa_ciudad,
            m.nombre as material_nombre,
            conv.id as conversacion_id,
            (SELECT COUNT(*) FROM mensajes msg WHERE msg.conversacion_id = conv.id AND msg.remitente_empresa_id != ? AND msg.leido = 0) as mensajes_no_leidos
        FROM conexiones c
        JOIN empresas e_orig ON c.empresa_origen_id = e_orig.id
        JOIN empresas e_dest ON c.empresa_destino_id = e_dest.id
        JOIN materiales m ON c.material_id = m.id
        LEFT JOIN conversaciones conv ON c.id = conv.conexion_id
        WHERE (c.empresa_origen_id = ? OR c.empresa_destino_id = ?)
    ";

    $params = [
        $auth['empresa_id'], $auth['empresa_id'], $auth['empresa_id'], 
        $auth['empresa_id'], $auth['empresa_id'], $auth['empresa_id'], 
        $auth['empresa_id']
    ];

    if (!empty($estado_filtro)) {
        $query .= " AND c.estado = ?";
        $params[] = $estado_filtro;
    }

    $query .= " ORDER BY c.fecha_solicitud DESC";

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $conexiones = $stmt->fetchAll();

    responderJSON([
        'success' => true,
        'conexiones' => $conexiones
    ]);

} catch(PDOException $e) {
    error_log("Error obteniendo conexiones: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>