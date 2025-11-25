<?php
// api/dashboard/get_recent_activity.php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../../config/database.php';
configurarCORS();
iniciarSesion();

$user = verificarAutenticacion();
$empresa_id = $user['empresa_id'];

try {
    $actividades = [];

    // 1. Conexiones
    $stmt = $pdo->prepare("
        SELECT 
            c.fecha_solicitud AS fecha,
            e.nombre AS empresa,
            'conexion' AS tipo,
            '🤝' AS emoji
        FROM conexiones c
        JOIN empresas e 
            ON (c.empresa_origen_id = :id AND e.id = c.empresa_destino_id)
            OR (c.empresa_destino_id = :id AND e.id = c.empresa_origen_id)
        WHERE c.empresa_origen_id = :id OR c.empresa_destino_id = :id
        ORDER BY c.fecha_solicitud DESC
        LIMIT 5
    ");
    $stmt->execute(['id' => $empresa_id]);
    $conexiones = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($conexiones as &$c) {
        $c['mensaje'] = 'Nueva conexión con ' . $c['empresa'];
    }
    $actividades = array_merge($actividades, $conexiones);

    // 2. Transacciones
    $stmt = $pdo->prepare("
        SELECT 
            t.fecha_creacion AS fecha,
            e.nombre AS empresa,
            'transaccion' AS tipo,
            '📦' AS emoji
        FROM transacciones t
        JOIN empresas e 
            ON (t.empresa_vendedora_id = :id AND e.id = t.empresa_compradora_id)
            OR (t.empresa_compradora_id = :id AND e.id = t.empresa_vendedora_id)
        WHERE t.empresa_vendedora_id = :id OR t.empresa_compradora_id = :id
        ORDER BY t.fecha_creacion DESC
        LIMIT 5
    ");
    $stmt->execute(['id' => $empresa_id]);
    $transacciones = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($transacciones as &$t) {
        $t['mensaje'] = 'Transacción con ' . $t['empresa'];
    }
    $actividades = array_merge($actividades, $transacciones);

    // 3. Mensajes
    $stmt = $pdo->prepare("
        SELECT 
            m.fecha_envio AS fecha,
            e.nombre AS empresa,
            'mensaje' AS tipo,
            '💬' AS emoji,
            m.remitente_empresa_id
        FROM mensajes m
        JOIN conversaciones conv ON m.conversacion_id = conv.id
        JOIN conexiones con ON con.id = conv.conexion_id
        JOIN empresas e ON e.id = m.remitente_empresa_id
        WHERE con.empresa_origen_id = :id OR con.empresa_destino_id = :id
        ORDER BY m.fecha_envio DESC
        LIMIT 5
    ");
    $stmt->execute(['id' => $empresa_id]);
    $mensajes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($mensajes as &$m) {
        $m['mensaje'] = $m['remitente_empresa_id'] == $empresa_id
            ? 'Mensaje enviado'
            : 'Mensaje recibido de ' . $m['empresa'];
        unset($m['remitente_empresa_id']);
    }
    $actividades = array_merge($actividades, $mensajes);

    // Ordenar por fecha descendente
    usort($actividades, function ($a, $b) {
        return strtotime($b['fecha']) - strtotime($a['fecha']);
    });

    // Formato fecha
    foreach ($actividades as &$act) {
        $act['fecha'] = date('d M Y H:i', strtotime($act['fecha']));
    }

    responderJSON($actividades);

} catch (Exception $e) {
    responderJSON(['error' => 'Error al cargar actividad: ' . $e->getMessage()], 500);
}


