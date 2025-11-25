<?php
// api/dashboard/get_user_info.php

require_once __DIR__ . '/../../config/database.php';
iniciarSesion();
configurarCORS();

$usuario = verificarAutenticacion();
$empresa_id = $usuario['empresa_id'];

try {
    // Obtener nombre de la empresa
    $stmt = $pdo->prepare("SELECT nombre FROM empresas WHERE id = ?");
    $stmt->execute([$empresa_id]);
    $empresa = $stmt->fetch();

    if (!$empresa) {
        responderJSON(['error' => 'Empresa no encontrada'], 404);
    }

    // --- Estadísticas reales ---
    // 1. Conexiones activas aceptadas
    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS total 
        FROM conexiones 
        WHERE estado = 'aceptada' AND (empresa_origen_id = ? OR empresa_destino_id = ?)
    ");
    $stmt->execute([$empresa_id, $empresa_id]);
    $conexiones_activas = $stmt->fetchColumn();

    // 2. Transacciones en el mes actual
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM transacciones 
        WHERE MONTH(fecha_creacion) = MONTH(CURRENT_DATE())
          AND YEAR(fecha_creacion) = YEAR(CURRENT_DATE())
          AND (empresa_vendedora_id = ? OR empresa_compradora_id = ?)
    ");
    $stmt->execute([$empresa_id, $empresa_id]);
    $transacciones_mes = $stmt->fetchColumn();

    // 3. Ingresos como vendedor en el mes actual
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(total), 0) 
        FROM transacciones 
        WHERE empresa_vendedora_id = ? 
          AND MONTH(fecha_creacion) = MONTH(CURRENT_DATE())
          AND YEAR(fecha_creacion) = YEAR(CURRENT_DATE())
    ");
    $stmt->execute([$empresa_id]);
    $ingresos_mes = $stmt->fetchColumn();

    // 4. CO2 evitado estimado (1 tonelada por cada $5000 MXN de ingresos)
    $co2_evitado = round($ingresos_mes / 5000, 2) . "T";

    // --- Últimas actividades ---
    $actividades = [];

    // Últimas conexiones aceptadas
    $stmt = $pdo->prepare("
        SELECT e.nombre AS empresa_nombre, c.fecha_respuesta AS fecha
        FROM conexiones c
        JOIN empresas e ON e.id = IF(c.empresa_origen_id = ?, c.empresa_destino_id, c.empresa_origen_id)
        WHERE (c.empresa_origen_id = ? OR c.empresa_destino_id = ?)
          AND c.estado = 'aceptada'
        ORDER BY c.fecha_respuesta DESC
        LIMIT 5
    ");
    $stmt->execute([$empresa_id, $empresa_id, $empresa_id]);
    foreach ($stmt->fetchAll() as $row) {
        $actividades[] = [
            'tipo' => 'conexion',
            'empresa' => $row['empresa_nombre'],
            'fecha' => $row['fecha']
        ];
    }

    // Últimos mensajes enviados o recibidos
    $stmt = $pdo->prepare("
        SELECT m.fecha_envio, e.nombre AS empresa_nombre
        FROM mensajes m
        JOIN empresas e ON e.id = m.remitente_empresa_id
        WHERE m.remitente_empresa_id = ?
           OR m.remitente_empresa_id IN (
               SELECT empresa_origen_id FROM conexiones WHERE empresa_destino_id = ?
               UNION
               SELECT empresa_destino_id FROM conexiones WHERE empresa_origen_id = ?
           )
        ORDER BY m.fecha_envio DESC
        LIMIT 5
    ");
    $stmt->execute([$empresa_id, $empresa_id, $empresa_id]);
    foreach ($stmt->fetchAll() as $row) {
        $actividades[] = [
            'tipo' => 'mensaje',
            'empresa' => $row['empresa_nombre'],
            'fecha' => $row['fecha_envio']
        ];
    }

    // Últimas transacciones completadas
    $stmt = $pdo->prepare("
        SELECT t.fecha_creacion, e.nombre AS empresa_nombre
        FROM transacciones t
        JOIN empresas e ON e.id = IF(t.empresa_compradora_id = ?, t.empresa_vendedora_id, t.empresa_compradora_id)
        WHERE (t.empresa_compradora_id = ? OR t.empresa_vendedora_id = ?)
          AND t.estado = 'completada'
        ORDER BY t.fecha_creacion DESC
        LIMIT 5
    ");
    $stmt->execute([$empresa_id, $empresa_id, $empresa_id]);
    foreach ($stmt->fetchAll() as $row) {
        $actividades[] = [
            'tipo' => 'transaccion',
            'empresa' => $row['empresa_nombre'],
            'fecha' => $row['fecha_creacion']
        ];
    }

    // Ordenar por fecha descendente
    usort($actividades, fn($a, $b) => strtotime($b['fecha']) - strtotime($a['fecha']));

    responderJSON([
        'empresa_nombre' => $empresa['nombre'],
        'stats' => [
            'conexiones_activas' => (int)$conexiones_activas,
            'transacciones_mes' => (int)$transacciones_mes,
            'ingresos_mes' => (float)$ingresos_mes,
            'co2_evitado' => $co2_evitado
        ],
        'actividades' => array_slice($actividades, 0, 5)
    ]);

} catch (Exception $e) {
    responderJSON(['error' => 'Error al obtener información: ' . $e->getMessage()], 500);
}
