<?php
// api/dashboard/get_stats.php
require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

try {
    // Obtener conexiones activas
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total 
        FROM conexiones 
        WHERE (empresa_origen_id = ? OR empresa_destino_id = ?) 
        AND estado = 'aceptada'
    ");
    $stmt->execute([$auth['empresa_id'], $auth['empresa_id']]);
    $conexiones = $stmt->fetch()['total'];

    // Obtener transacciones del mes
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total 
        FROM transacciones 
        WHERE (empresa_vendedora_id = ? OR empresa_compradora_id = ?) 
        AND MONTH(fecha_creacion) = MONTH(CURRENT_DATE())
        AND YEAR(fecha_creacion) = YEAR(CURRENT_DATE())
    ");
    $stmt->execute([$auth['empresa_id'], $auth['empresa_id']]);
    $transaccionesMes = $stmt->fetch()['total'];

    // Obtener ingresos del mes
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(total), 0) as total 
        FROM transacciones 
        WHERE empresa_vendedora_id = ? 
        AND estado = 'completada'
        AND MONTH(fecha_creacion) = MONTH(CURRENT_DATE())
        AND YEAR(fecha_creacion) = YEAR(CURRENT_DATE())
    ");
    $stmt->execute([$auth['empresa_id']]);
    $ingresosMes = $stmt->fetch()['total'];

    // Calcular CO2 evitado (simulado basado en transacciones)
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(cantidad), 0) as total_kg 
        FROM transacciones 
        WHERE (empresa_vendedora_id = ? OR empresa_compradora_id = ?) 
        AND estado = 'completada'
    ");
    $stmt->execute([$auth['empresa_id'], $auth['empresa_id']]);
    $totalKg = $stmt->fetch()['total_kg'];
    $co2Evitado = round($totalKg * 0.0023, 1); // Factor de conversión estimado

    // Calcular cambios respecto al mes anterior
    $mesAnterior = date('m', strtotime('-1 month'));
    $anioMesAnterior = date('Y', strtotime('-1 month'));

    // Conexiones mes anterior
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total 
        FROM conexiones 
        WHERE (empresa_origen_id = ? OR empresa_destino_id = ?) 
        AND estado = 'aceptada'
        AND MONTH(fecha_respuesta) = ?
        AND YEAR(fecha_respuesta) = ?
    ");
    $stmt->execute([$auth['empresa_id'], $auth['empresa_id'], $mesAnterior, $anioMesAnterior]);
    $conexionesMesAnterior = $stmt->fetch()['total'];

    // Transacciones mes anterior
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total 
        FROM transacciones 
        WHERE (empresa_vendedora_id = ? OR empresa_compradora_id = ?) 
        AND MONTH(fecha_creacion) = ?
        AND YEAR(fecha_creacion) = ?
    ");
    $stmt->execute([$auth['empresa_id'], $auth['empresa_id'], $mesAnterior, $anioMesAnterior]);
    $transaccionesMesAnterior = $stmt->fetch()['total'];

    // Ingresos mes anterior
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(total), 0) as total 
        FROM transacciones 
        WHERE empresa_vendedora_id = ? 
        AND estado = 'completada'
        AND MONTH(fecha_creacion) = ?
        AND YEAR(fecha_creacion) = ?
    ");
    $stmt->execute([$auth['empresa_id'], $mesAnterior, $anioMesAnterior]);
    $ingresosMesAnterior = $stmt->fetch()['total'];

    // Calcular porcentajes de cambio
    $cambioConexiones = $conexionesMesAnterior > 0 ? 
        round((($conexiones - $conexionesMesAnterior) / $conexionesMesAnterior) * 100, 1) : 0;
    
    $cambioTransacciones = $transaccionesMesAnterior > 0 ? 
        round((($transaccionesMes - $transaccionesMesAnterior) / $transaccionesMesAnterior) * 100, 1) : 0;
    
    $cambioIngresos = $ingresosMesAnterior > 0 ? 
        round((($ingresosMes - $ingresosMesAnterior) / $ingresosMesAnterior) * 100, 1) : 0;

    // Obtener datos para el gráfico (últimos 7 días)
    $chartData = [];
    for ($i = 6; $i >= 0; $i--) {
        $fecha = date('Y-m-d', strtotime("-$i days"));
        $diaSemana = date('D', strtotime($fecha));
        
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as total 
            FROM transacciones 
            WHERE (empresa_vendedora_id = ? OR empresa_compradora_id = ?) 
            AND DATE(fecha_creacion) = ?
        ");
        $stmt->execute([$auth['empresa_id'], $auth['empresa_id'], $fecha]);
        
        $chartData[] = [
            'dia' => traducirDiaSemana($diaSemana),
            'transacciones' => $stmt->fetch()['total']
        ];
    }

    responderJSON([
        'success' => true,
        'stats' => [
            'conexionesActivas' => $conexiones,
            'transaccionesMes' => $transaccionesMes,
            'ingresosMes' => $ingresosMes,
            'co2Evitado' => $co2Evitado,
            'cambioConexiones' => $cambioConexiones,
            'cambioTransacciones' => $cambioTransacciones,
            'cambioIngresos' => $cambioIngresos,
            'cambiosCO2' => 15 // Simulado
        ],
        'chartData' => $chartData
    ]);

} catch(PDOException $e) {
    error_log("Error en get_stats: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}

function traducirDiaSemana($dia) {
    $dias = [
        'Mon' => 'Lun',
        'Tue' => 'Mar',
        'Wed' => 'Mié',
        'Thu' => 'Jue',
        'Fri' => 'Vie',
        'Sat' => 'Sáb',
        'Sun' => 'Dom'
    ];
    return $dias[$dia] ?? $dia;
}
?>