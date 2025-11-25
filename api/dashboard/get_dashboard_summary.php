<?php
// api/dashboard/get_dashboard_summary.php
require_once '../../config/database.php';
configurarCORS();
iniciarSesion();

$user = verificarAutenticacion();
$empresa_id = $user['empresa_id'];

try {
    // 1. Conexiones activas (aceptadas)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM conexiones
        WHERE estado = 'aceptada'
        AND (empresa_origen_id = :id OR empresa_destino_id = :id)
    ");
    $stmt->execute(['id' => $empresa_id]);
    $conexiones_activas = (int) $stmt->fetchColumn();

    // 2. Transacciones en el mes actual
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM transacciones
        WHERE (empresa_vendedora_id = :id OR empresa_compradora_id = :id)
        AND MONTH(fecha_creacion) = MONTH(CURRENT_DATE())
        AND YEAR(fecha_creacion) = YEAR(CURRENT_DATE())
    ");
    $stmt->execute(['id' => $empresa_id]);
    $transacciones_mes = (int) $stmt->fetchColumn();

    // 3. Ingresos como vendedor este mes
    $stmt = $pdo->prepare("
        SELECT SUM(total) FROM transacciones
        WHERE empresa_vendedora_id = :id
        AND MONTH(fecha_creacion) = MONTH(CURRENT_DATE())
        AND YEAR(fecha_creacion) = YEAR(CURRENT_DATE())
    ");
    $stmt->execute(['id' => $empresa_id]);
    $ingresos_mes = round($stmt->fetchColumn() ?? 0, 2);

    // 4. CO2 ahorrado estimado (supongamos 0.02 toneladas por transacción)
    $co2_ahorrado = round($transacciones_mes * 0.02, 2);

    responderJSON([
        'conexiones_activas' => $conexiones_activas,
        'transacciones_mes' => $transacciones_mes,
        'ingresos_mes' => $ingresos_mes,
        'co2_ahorrado' => $co2_ahorrado
    ]);

} catch (Exception $e) {
    responderJSON(['error' => 'Error al cargar KPIs: ' . $e->getMessage()], 500);
}
