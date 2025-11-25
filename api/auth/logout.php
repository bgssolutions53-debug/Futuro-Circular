<?php
// api/auth/logout.php
require_once '../../config/database.php';

configurarCORS();

iniciarSesion();

try {
    if (isset($_SESSION['user_id']) && isset($_SESSION['empresa_id'])) {
        // Log de logout
        $stmt = $pdo->prepare("
            INSERT INTO logs_actividad (usuario_id, empresa_id, accion, descripcion, ip_address) 
            VALUES (?, ?, 'logout', 'Usuario cerró sesión', ?)
        ");
        $stmt->execute([
            $_SESSION['user_id'], 
            $_SESSION['empresa_id'], 
            $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
    }

    // Limpiar sesión
    session_unset();
    session_destroy();

    responderJSON([
        'success' => true,
        'message' => 'Sesión cerrada exitosamente',
        'redirect' => '/index.html'
    ]);

} catch(PDOException $e) {
    error_log("Error en logout: " . $e->getMessage());
    responderJSON(['error' => 'Error interno del servidor'], 500);
}
?>