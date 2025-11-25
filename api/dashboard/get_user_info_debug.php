<?php
require_once __DIR__ . '/../../config/database.php';
iniciarSesion();
configurarCORS();

try {
    $usuario = verificarAutenticacion();
    echo json_encode([
        'debug' => 'Sesión válida',
        'usuario' => $usuario
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Excepción atrapada',
        'mensaje' => $e->getMessage()
    ]);
}
