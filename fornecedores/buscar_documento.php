<?php
include '../includes/db.php';
require_login();

$documento = preg_replace('/\D+/', '', (string) ($_GET['documento'] ?? ''));

if (strlen($documento) !== 14) {
    \App\Views\ApiResponse::send(422, [
        'status' => false,
        'mensagem' => 'Informe um CNPJ com 14 digitos.',
    ]);
}

$enderecoFornecedorSelect = 'NULL AS endereco';
try {
    $colunaEnderecoStmt = $pdo->query("SHOW COLUMNS FROM fornecedores LIKE 'endereco'");
    if ($colunaEnderecoStmt && $colunaEnderecoStmt->fetch(PDO::FETCH_ASSOC)) {
        $enderecoFornecedorSelect = 'endereco';
    }
} catch (Throwable $e) {
    $enderecoFornecedorSelect = 'NULL AS endereco';
}

$fornecedorStmt = $pdo->prepare(
    'SELECT
        id_fornecedor,
        razao_social,
        nome_fantasia,
        nome_fornecedor,
        documento,
        telefone,
        email,
        ' . $enderecoFornecedorSelect . '
     FROM fornecedores
     WHERE documento = :documento
       AND ativo = 1
     LIMIT 1'
);
$fornecedorStmt->execute([':documento' => $documento]);
$fornecedor = $fornecedorStmt->fetch(PDO::FETCH_ASSOC);

if ($fornecedor) {
    \App\Views\ApiResponse::send(200, [
        'status' => true,
        'tipo' => 'fornecedor',
        'fornecedor' => $fornecedor,
    ]);
}

$clienteStmt = $pdo->prepare(
    'SELECT
        id_cliente,
        nome_cliente,
        telefone_contato,
        cpf_cnpj,
        endereco,
        email_contato
     FROM clientes
     WHERE cpf_cnpj = :documento
     LIMIT 1'
);
$clienteStmt->execute([':documento' => $documento]);
$cliente = $clienteStmt->fetch(PDO::FETCH_ASSOC);

if ($cliente) {
    \App\Views\ApiResponse::send(200, [
        'status' => true,
        'tipo' => 'cliente',
        'cliente' => $cliente,
    ]);
}

\App\Views\ApiResponse::send(404, [
    'status' => false,
    'tipo' => 'nao_encontrado',
    'mensagem' => 'Documento não encontrado na base local.',
]);
