<?php
include '../includes/db.php';
require_login();
require_once __DIR__ . '/_helpers.php';

despesas_ensure_schema($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('compras/listar.php?tab=despesas&status=metodo_invalido'));
    exit;
}

require_valid_csrf();

$despesaId = (int) ($_POST['id'] ?? 0);
$redirect = app_url('compras/listar.php') . '?tab=despesas';

if ($despesaId <= 0) {
    header('Location: ' . $redirect . '&status=despesa_invalida');
    exit;
}

try {
    $controller = new \App\Controllers\DespesaController($pdo);
    $deleted = $controller->delete($despesaId);
    header('Location: ' . $redirect . '&status=' . ($deleted ? 'despesa_removida' : 'despesa_nao_encontrada'));
    exit;
} catch (Throwable $e) {
    error_log('Erro ao remover despesa: ' . $e->getMessage());
    header('Location: ' . $redirect . '&status=erro_remover_despesa');
    exit;
}
