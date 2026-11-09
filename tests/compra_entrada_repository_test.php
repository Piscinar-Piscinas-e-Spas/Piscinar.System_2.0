<?php
// Uses connection-local temporary tables only; existing business records are never modified.
// Run: C:\xampp\php\php.exe tests/compra_entrada_repository_test.php
require_once __DIR__ . '/../src/bootstrap.php';
function auth_user_id() { return 1; }
function check($condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$host = getenv('DB_HOST') ?: '127.0.0.1';
check(in_array($host, ['127.0.0.1', 'localhost', '::1'], true), 'Run against local database only');
$pdo = new PDO('mysql:host=' . $host . ';dbname=' . (getenv('DB_NAME') ?: 'piscinar_db') . ';charset=utf8mb4', getenv('DB_USER'), getenv('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['compra_entradas', 'compra_entrada_itens', 'compra_parcelas', 'estoque_movimentacoes', 'auditoria_logs'] as $table) {
    $definition = $pdo->query('SHOW CREATE TABLE ' . $table)->fetch(PDO::FETCH_NUM)[1];
    $definition = preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $definition);
    $definition = preg_replace('/,\n\s*CONSTRAINT[^\n]*/', '', $definition);
    $pdo->exec($definition);
}
$pdo->exec('CREATE TEMPORARY TABLE produtos (id INT PRIMARY KEY, nome VARCHAR(100), qtdLoja DECIMAL(12,3), qtdEstoque DECIMAL(12,3), custo DECIMAL(12,4))');
$pdo->exec('CREATE TEMPORARY TABLE fornecedores (id_fornecedor INT PRIMARY KEY, razao_social VARCHAR(100), nome_fantasia VARCHAR(100), documento VARCHAR(30), telefone VARCHAR(30), email VARCHAR(100))');
$pdo->exec("INSERT INTO produtos VALUES (1, 'Produto teste', 10, 10, 20)");
require_once __DIR__ . '/composicao_fixture.php';
composicaoTemporaryTables($pdo);
$pdo->exec("INSERT INTO fornecedores VALUES (1, 'Fornecedor teste', 'Fornecedor teste', '', '', '')");
$repository = new App\Repositories\CompraEntradaRepository($pdo);
$service = new App\Services\CompraEntradaService($pdo, $repository, new App\Repositories\FornecedorRepository($pdo), new App\Repositories\ProdutoRepository($pdo));
$item = ['id_produto' => 1, 'descricao' => 'Primeiro', 'quantidade_total' => 3, 'quantidade_loja' => 1, 'quantidade_estoque_auxiliar' => 2, 'custo_unitario' => 10, 'desconto_valor' => 5, 'subtotal_item' => 25];
$freeItem = array_merge($item, ['descricao' => 'Segundo', 'custo_unitario' => 26.325, 'desconto_valor' => 78.98, 'subtotal_item' => 0]);
$payload = ['fornecedor_id' => 1, 'numero_nota' => 'TESTE', 'data_emissao' => '2026-09-24', 'data_entrada' => '2026-09-24', 'condicao_pagamento' => 'vista', 'total_nota' => 25, 'itens' => [$item, $freeItem], 'parcelas' => [['vencimento' => '2026-09-24', 'valor' => 25]]];
$result = $service->createFromPayload($payload);
check($result['status_code'] === 201, 'Purchase must save in temporary tables');
$id = $result['payload']['id_compra_entrada'];
$details = $repository->findCompleteById($id);
check(array_column($details['itens'], 'descricao_snapshot') === ['Primeiro', 'Segundo'], 'Persisted item order');
check((float) $details['itens'][0]['desconto_valor'] === 5.0, 'Persisted item discount');
$product = $pdo->query('SELECT * FROM produtos WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
check((float) $product['qtdLoja'] === 12.0 && (float) $product['qtdEstoque'] === 14.0, 'Stock distribution');
check(abs((float) $product['custo'] - (425 / 26)) < 0.001, 'Weighted cost must account for item discount');
check((float) $pdo->query('SELECT MIN(custo_unitario) FROM estoque_movimentacoes')->fetchColumn() === 0.0, 'Full discount must not create negative movement cost');
$repository->delete($id);
$product = $pdo->query('SELECT * FROM produtos WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
check((float) $product['qtdLoja'] === 10.0 && (float) $product['qtdEstoque'] === 10.0, 'Deleting purchase reverses stock');
check(abs((float) $product['custo'] - 20) < 0.001, 'Deleting purchase reverses discounted cost');
check((int) $pdo->query('SELECT COUNT(*) FROM compra_entrada_itens')->fetchColumn() === 0, 'Deletion removes items');
echo "OK: database persistence, order, discount, stock cost, full discount and reversal (temporary tables only).\n";
