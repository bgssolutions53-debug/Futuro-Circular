<?php
// api/mensajes/get_conversations.php
require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

try {
    $stmt = $pdo->prepare("
        SELECT 
            conv.id, conv.fecha_creacion, conv.ultima_actividad,
            c.id as conexion_id, c.estado as conexion_estado,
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
            mat.nombre as material_nombre,
            (SELECT mensaje FROM mensajes WHERE conversacion_id = conv.id ORDER BY fecha_envio DESC LIMIT 1) as ultimo_mensaje,
            (SELECT fecha_envio FROM mensajes WHERE conversacion_id = conv.id ORDER BY fecha_envio DESC LIMIT 1) as fecha_ultimo_mensaje,
            (SELECT COUNT(*) FROM mensajes WHERE conversacion_id = conv.id AND remitente_empresa_id != ? AND leido = 0) as mensajes_no_leidos
        FROM conversaciones conv
        JOIN conexiones c ON conv.conexion_id = c.id
        JOIN empresas e_orig ON c.empresa_origen_id = e_orig.id
        JOIN empresas e_dest ON c.empresa_destino_id = e_dest.id
        JOIN materiales mat ON c.material_id = mat.id
        WHERE (c.empresa_origen_id = ? OR c.empresa_destino_id = ?)
        ORDER BY conv.ultima_actividad DESC
    ");
    
    $stmt->execute([
        $auth['empresa_id'], $auth['empresa_id'], $auth['empresa_id'], 
        $auth['empresa_id'], $auth['empresa_id'], $auth['empresa_id']
    ]);
    $conversaciones = $stmt->fetchAll();

    responderJSON([
        'success' => true,
        'conversaciones' => $conversaciones
    ]);

} catch(PDOException $e) {
    error_log("Error obteniendo conversaciones: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>