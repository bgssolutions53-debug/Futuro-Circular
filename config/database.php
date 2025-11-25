<?php
// config/database.php
session_start();

// Configuración de la base de datos
$host = 'mx72.hostgator.mx';
$dbname = 'bingarci_futurocircular'; // Reemplaza con el nombre de tu base de datos
$username = "bingarci_bin";
$password = "yu}1D3P0p&G-";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}

// Función para configurar CORS
function configurarCORS() {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Content-Type: application/json');
    
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit();
    }
}

// Función para responder en JSON
function responderJSON($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data);
    exit();
}

// Función para verificar autenticación
function verificarAutenticacion() {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['empresa_id'])) {
        responderJSON(['error' => 'No autorizado'], 401);
    }
    
    return [
        'user_id' => $_SESSION['user_id'],
        'empresa_id' => $_SESSION['empresa_id'],
        'user_name' => $_SESSION['user_name'] ?? '',
        'empresa_nombre' => $_SESSION['empresa_nombre'] ?? ''
    ];
}

// Función para iniciar sesión de manera segura
function iniciarSesion() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}
?>