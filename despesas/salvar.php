<?php
include '../includes/db.php';
require_login();
require_once __DIR__ . '/_helpers.php';

despesas_ensure_schema($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    \App\Views\ApiResponse::send(405, ['status' => false, 'mensagem' => 'Metodo POST obrigatorio.']);
}

$dados = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($dados)) {
    \App\Views\ApiResponse::send(400, ['status' => false, 'mensagem' => 'JSON invalido.']);
}

require_valid_csrf(is_string($dados['csrf_token'] ?? null) ? $dados['csrf_token'] : null);

$controller = new \App\Controllers\DespesaController($pdo);
$despesaId = (int) ($dados['id_despesa'] ?? 0);
$resultado = $controller->saveFromPayload($dados, $despesaId);

\App\Views\ApiResponse::send($resultado['status_code'], $resultado['payload']);
