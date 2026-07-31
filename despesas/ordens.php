<?php
include '../includes/db.php';
require_login();
require_once __DIR__ . '/_helpers.php';

despesas_ensure_schema($pdo);

$controller = new \App\Controllers\DespesaController($pdo);
$items = $controller->listOrdensServico(trim((string) ($_GET['q'] ?? '')));

\App\Views\ApiResponse::send(200, ['status' => true, 'items' => $items]);
