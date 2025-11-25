<?php
// api/dashboard/get_activity.php
require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

try {
    // Obtener actividad reciente combinando diferentes fuentes
    $actividades = [];
    
    // 1. Conexiones recientes
    $stmt = $pdo->prepare("
        SELECT 
            'conexion' as tipo,
            c.fecha_solicitud as fecha,
            CASE 
                WHEN c.empresa_origen_id = ? THEN CONCAT('Solicitud enviada a ', e2.nombre)
                ELSE CONCAT('Solicitud recibida de ', e1.nombre)
            END as descripcion,
            CASE 
                WHEN c.empresa_origen_id = ? THEN e2.nombre
                ELSE e1.nombre
            END as empresa
        FROM conexiones c
        JOIN empresas e1 ON c.empresa_origen_id = e1.id
        JOIN empresas e2 ON c.empresa_destino_id = e2.id
        WHERE (c.empresa_origen_id = ? OR c.empresa_destino_id = ?)
        ORDER BY c.fecha_solicitud DESC
        LIMIT 5
    ");
    $stmt->execute([
        $auth['empresa_id'], 
        $auth['empresa_id'], 
        $auth['empresa_id'], 
        $auth['empresa_id']
    ]);
    
    while ($row = $stmt->fetch()) {
        $actividades[] = $row;
    }
    
    // 2. Transacciones recientes
    $stmt = $pdo->prepare("
        SELECT 
            'transaccion' as tipo,
            t.fecha_creacion as fecha,
            CONCAT('Transacción de ', m.nombre, ' - ', t.estado) as descripcion,
            CASE 
                WHEN t.empresa_vendedora_id = ? THEN e2.nombre
                ELSE e1.nombre
            END as empresa
        FROM transacciones t
        JOIN empresas e1 ON t.empresa_vendedora_id = e1.id
        JOIN empresas e2 ON t.empresa_compradora_id = e2.id
        JOIN materiales m ON t.material_id = m.id
        WHERE (t.empresa_vendedora_id = ? OR t.empresa_compradora_id = ?)
        ORDER BY t.fecha_creacion DESC
        LIMIT 5
    ");
    $stmt->execute([
        $auth['empresa_id'], 
        $auth['empresa_id'], 
        $auth['empresa_id']
    ]);
    
    while ($row = $stmt->fetch()) {
        $actividades[] = $row;
    }
    
    // 3. Mensajes recientes
    $stmt = $pdo->prepare("
        SELECT 
            'mensaje' as tipo,
            m.fecha_envio as fecha,
            CONCAT('Mensaje de ', e.nombre) as descripcion,
            e.nombre as empresa
        FROM mensajes m
        JOIN conversaciones conv ON m.conversacion_id = conv.id
        JOIN conexiones c ON conv.conexion_id = c.id
        JOIN empresas e ON m.remitente_empresa_id = e.id
        WHERE m.remitente_empresa_id != ?
        AND (c.empresa_origen_id = ? OR c.empresa_destino_id = ?)
        ORDER BY m.fecha_envio DESC
        LIMIT 5
    ");
    $stmt->execute([
        $auth['empresa_id'], 
        $auth['empresa_id'], 
        $auth['empresa_id']
    ]);
    
    while ($row = $stmt->fetch()) {
        $actividades[] = $row;
    }
    
    // Ordenar todas las actividades por fecha
    usort($actividades, function($a, $b) {
        return strtotime($b['fecha']) - strtotime($a['fecha']);
    });
    
    // Tomar solo las 10 más recientes
    $actividades = array_slice($actividades, 0, 10);
    
    // Formatear fechas
    foreach ($actividades as &$actividad) {
        $actividad['tiempo_relativo'] = calcularTiempoRelativo($actividad['fecha']);
    }
    
    responderJSON([
        'success' => true,
        'actividades' => $actividades
    ]);

} catch(PDOException $e) {
    error_log("Error en get_activity: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}

function calcularTiempoRelativo($fecha) {
    $ahora = time();
    $tiempo = strtotime($fecha);
    $diferencia = $ahora - $tiempo;
    
    if ($diferencia < 60) {
        return 'Hace un momento';
    } elseif ($diferencia < 3600) {
        $minutos = floor($diferencia / 60);
        return "Hace $minutos " . ($minutos == 1 ? 'minuto' : 'minutos');
    } elseif ($diferencia < 86400) {
        $horas = floor($diferencia / 3600);
        return "Hace $horas " . ($horas == 1 ? 'hora' : 'horas');
    } elseif ($diferencia < 604800) {
        $dias = floor($diferencia / 86400);
        return "Hace $dias " . ($dias == 1 ? 'día' : 'días');
    } else {
        return date('d/m/Y', $tiempo);
    }
}
?>