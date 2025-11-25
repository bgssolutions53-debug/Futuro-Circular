<?php
// api/dashboard/init_test_data.php
// ESTE ARCHIVO ES SOLO PARA DESARROLLO - NO USAR EN PRODUCCIÓN

require_once '../../config/database.php';

configurarCORS();
$auth = verificarAutenticacion();

try {
    $pdo->beginTransaction();
    
    // Crear algunas empresas de prueba si no existen
    $empresasPrueba = [
        ['nombre' => 'Reciclados del Norte', 'rfc' => 'RDN123456ABC', 'sector' => 'manufactura'],
        ['nombre' => 'Granja Ecológica', 'rfc' => 'GEC789012DEF', 'sector' => 'alimentario'],
        ['nombre' => 'Plásticos Industriales', 'rfc' => 'PIN345678GHI', 'sector' => 'quimico']
    ];
    
    $empresasIds = [];
    
    foreach ($empresasPrueba as $empresa) {
        // Verificar si existe
        $stmt = $pdo->prepare("SELECT id FROM empresas WHERE rfc = ?");
        $stmt->execute([$empresa['rfc']]);
        $existe = $stmt->fetch();
        
        if (!$existe) {
            // Crear usuario
            $stmt = $pdo->prepare("
                INSERT INTO usuarios (nombre, apellido, email, password, activo) 
                VALUES (?, ?, ?, ?, 1)
            ");
            $stmt->execute([
                'Usuario',
                $empresa['nombre'],
                strtolower(str_replace(' ', '', $empresa['nombre'])) . '@test.com',
                password_hash('password123', PASSWORD_DEFAULT)
            ]);
            $userId = $pdo->lastInsertId();
            
            // Crear empresa
            $stmt = $pdo->prepare("
                INSERT INTO empresas (
                    usuario_id, nombre, rfc, sector, direccion, ciudad, estado,
                    numero_empleados, tipo_empresa, activa, verificada
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1)
            ");
            $stmt->execute([
                $userId,
                $empresa['nombre'],
                $empresa['rfc'],
                $empresa['sector'],
                'Dirección de prueba',
                'Gómez Palacio',
                'Durango',
                '11-50',
                'ambos'
            ]);
            $empresasIds[] = $pdo->lastInsertId();
        } else {
            $empresasIds[] = $existe['id'];
        }
    }
    
    // Crear algunas conexiones de prueba
    foreach ($empresasIds as $empresaId) {
        if ($empresaId != $auth['empresa_id']) {
            // Verificar si ya existe conexión
            $stmt = $pdo->prepare("
                SELECT id FROM conexiones 
                WHERE ((empresa_origen_id = ? AND empresa_destino_id = ?) 
                    OR (empresa_origen_id = ? AND empresa_destino_id = ?))
                AND material_id = 1
            ");
            $stmt->execute([
                $auth['empresa_id'], $empresaId,
                $empresaId, $auth['empresa_id']
            ]);
            
            if (!$stmt->fetch()) {
                // Crear conexión
                $stmt = $pdo->prepare("
                    INSERT INTO conexiones (
                        empresa_origen_id, empresa_destino_id, material_id,
                        estado, fecha_solicitud, fecha_respuesta, puntuacion_compatibilidad
                    ) VALUES (?, ?, 1, 'aceptada', NOW(), NOW(), 0.85)
                ");
                $stmt->execute([$auth['empresa_id'], $empresaId]);
                $conexionId = $pdo->lastInsertId();
                
                // Crear conversación
                $stmt = $pdo->prepare("INSERT INTO conversaciones (conexion_id) VALUES (?)");
                $stmt->execute([$conexionId]);
                $conversacionId = $pdo->lastInsertId();
                
                // Crear algunos mensajes
                $mensajes = [
                    ['remitente' => $auth['empresa_id'], 'mensaje' => 'Hola, estamos interesados en intercambiar materiales'],
                    ['remitente' => $empresaId, 'mensaje' => 'Excelente, nosotros también estamos interesados'],
                    ['remitente' => $auth['empresa_id'], 'mensaje' => '¿Qué cantidad pueden manejar mensualmente?']
                ];
                
                foreach ($mensajes as $msg) {
                    $stmt = $pdo->prepare("
                        INSERT INTO mensajes (conversacion_id, remitente_empresa_id, mensaje, fecha_envio)
                        VALUES (?, ?, ?, DATE_SUB(NOW(), INTERVAL FLOOR(RAND() * 10) DAY))
                    ");
                    $stmt->execute([$conversacionId, $msg['remitente'], $msg['mensaje']]);
                }
                
                // Crear algunas transacciones
                if (rand(0, 1)) {
                    $stmt = $pdo->prepare("
                        INSERT INTO transacciones (
                            conexion_id, empresa_vendedora_id, empresa_compradora_id,
                            material_id, cantidad, precio_unitario, total,
                            fecha_acordada, estado, fecha_creacion
                        ) VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, ?)
                    ");
                    
                    $cantidad = rand(100, 1000);
                    $precioUnitario = rand(10, 100);
                    $total = $cantidad * $precioUnitario;
                    $estados = ['completada', 'en_transito', 'acordada'];
                    $estado = $estados[array_rand($estados)];
                    
                    $stmt->execute([
                        $conexionId,
                        rand(0, 1) ? $auth['empresa_id'] : $empresaId,
                        rand(0, 1) ? $empresaId : $auth['empresa_id'],
                        $cantidad,
                        $precioUnitario,
                        $total,
                        date('Y-m-d', strtotime('+' . rand(1, 30) . ' days')),
                        $estado,
                        date('Y-m-d H:i:s', strtotime('-' . rand(0, 30) . ' days'))
                    ]);
                }
            }
        }
    }
    
    // Crear notificaciones
    $notificaciones = [
        ['tipo' => 'sistema', 'titulo' => 'Bienvenido a Futuro Circular', 'mensaje' => 'Tu cuenta ha sido activada exitosamente'],
        ['tipo' => 'nueva_conexion', 'titulo' => 'Nueva solicitud de conexión', 'mensaje' => 'Reciclados del Norte quiere conectar contigo'],
        ['tipo' => 'transaccion', 'titulo' => 'Transacción completada', 'mensaje' => 'La transacción #001234 ha sido completada']
    ];
    
    foreach ($notificaciones as $notif) {
        $stmt = $pdo->prepare("
            INSERT INTO notificaciones (empresa_id, tipo, titulo, mensaje, fecha_creacion)
            VALUES (?, ?, ?, ?, DATE_SUB(NOW(), INTERVAL FLOOR(RAND() * 7) DAY))
        ");
        $stmt->execute([$auth['empresa_id'], $notif['tipo'], $notif['titulo'], $notif['mensaje']]);
    }
    
    $pdo->commit();
    
    responderJSON([
        'success' => true,
        'message' => 'Datos de prueba creados exitosamente'
    ]);

} catch(Exception $e) {
    $pdo->rollback();
    error_log("Error creando datos de prueba: " . $e->getMessage());
    responderJSON(['error' => 'Error creando datos de prueba'], 500);
}
?>