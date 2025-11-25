<?php
require_once __DIR__.'/../../config/database.php';
iniciarSesion();
configurarCORS();

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo json_encode([
  'session'       => $_SESSION,
  'headers_sent?' => headers_sent() ? 'sí' : 'no'
]);
