<?php
// api/dashboard/get_chart_data.php
require_once '../../config/database.php';
configurarCORS();
iniciarSesion();

$user = verificarAutenticacion();
$empresa_id = $user['empresa_id'];

$period = $_GET['period'] ?? 'week';
$validPeriods = ['week', 'month', 'quarter'];
if (!in_array($period, $validPeriods)) {
    responderJSON(['error' => 'Periodo inválido'], 400);
}

try {
    $labels = [];
    $data = [];

    switch ($period) {
        case 'week':
            // Últimos 7 días
            for ($i = 6; $i >= 0; $i--) {
                $labels[] = date('d M', strtotime("-$i days"));
            }

            $stmt = $pdo->prepare("
                SELECT DATE(fecha_creacion) as dia, COUNT(*) as total
                FROM transacciones
                WHERE (empresa_vendedora_id = :empresa_id OR empresa_compradora_id = :empresa_id)
                AND fecha_creacion >= CURDATE() - INTERVAL 6 DAY
                GROUP BY dia
            ");
            break;

        case 'month':
            // Últimos 30 días
            for ($i = 29; $i >= 0; $i--) {
                $labels[] = date('d M', strtotime("-$i days"));
            }

            $stmt = $pdo->prepare("
                SELECT DATE(fecha_creacion) as dia, COUNT(*) as total
                FROM transacciones
                WHERE (empresa_vendedora_id = :empresa_id OR empresa_compradora_id = :empresa_id)
                AND fecha_creacion >= CURDATE() - INTERVAL 29 DAY
                GROUP BY dia
            ");
            break;

        case 'quarter':
            // Últimas 12 semanas
            for ($i = 11; $i >= 0; $i--) {
                $labels[] = 'Sem ' . date('W', strtotime("-$i week"));
            }

            $stmt = $pdo->prepare("
                SELECT WEEK(fecha_creacion, 1) as semana, COUNT(*) as total
                FROM transacciones
                WHERE (empresa_vendedora_id = :empresa_id OR empresa_compradora_id = :empresa_id)
                AND fecha_creacion >= CURDATE() - INTERVAL 11 WEEK
                GROUP BY semana
            ");
            break;
    }

    $stmt->execute(['empresa_id' => $empresa_id]);
    $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // Construir dataset alineado con las etiquetas
    foreach ($labels as $label) {
        if ($period === 'quarter') {
            $semana = (int) filter_var($label, FILTER_SANITIZE_NUMBER_INT);
            $data[] = $rows[$semana] ?? 0;
        } else {
            $fecha = date('Y-m-d', strtotime($label));
            $data[] = $rows[$fecha] ?? 0;
        }
    }

    responderJSON([
        'labels' => $labels,
        'data' => $data
    ]);

} catch (Exception $e) {
    responderJSON(['error' => 'Error al obtener datos del gráfico: ' . $e->getMessage()], 500);
}
