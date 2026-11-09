<?php
// Run: C:\xampp\php\php.exe tests/produto_composicao_test.php
// All records and migrations below target connection-local TEMPORARY tables.
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/composicao_fixture.php';
function auth_user_id() { return 1; }
function auth_user_display_name() { return 'Teste composição'; }
function check($ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function fails(callable $action, string $message): void {
    try { $action(); } catch (App\Services\DocumentStockException $e) { return; }
    throw new RuntimeException($message);
}
$host = getenv('DB_HOST') ?: '127.0.0.1';
check(in_array($host, ['127.0.0.1', 'localhost', '::1'], true), 'Local database only');
$pdo = new PDO('mysql:host=' . $host . ';dbname=' . (getenv('DB_NAME') ?: 'piscinar_db') . ';charset=utf8mb4', getenv('DB_USER'), getenv('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['produtos', 'compra_entradas', 'compra_entrada_itens', 'compra_parcelas', 'estoque_movimentacoes', 'auditoria_logs'] as $table) {
    $definition = $pdo->query('SHOW CREATE TABLE ' . $table)->fetch(PDO::FETCH_NUM)[1];
    $definition = preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $definition);
    $definition = preg_replace('/^\s*CONSTRAINT[^\n]*\n/m', '', $definition);
    $definition = preg_replace('/,\n\)/', "\n)", $definition);
    $pdo->exec($definition);
}
$pdo->exec('ALTER TABLE produtos MODIFY qtdLoja DECIMAL(12,3), MODIFY qtdEstoque DECIMAL(12,3), MODIFY custo DECIMAL(18,4)');
composicaoTemporaryTables($pdo);
$pdo->exec('CREATE TEMPORARY TABLE fornecedores (id_fornecedor INT PRIMARY KEY, razao_social VARCHAR(100), nome_fantasia VARCHAR(100), documento VARCHAR(30), telefone VARCHAR(30), email VARCHAR(80))');
$pdo->exec("INSERT INTO fornecedores VALUES (1, 'Teste', 'Teste', '', '', '')");
$repo = new App\Repositories\ProdutoRepository($pdo);
$service = new App\Services\ProdutoService($repo);
$composition = new App\Services\ProdutoComposicaoService($pdo);
$stock = new App\Services\ProdutoEstoqueService($pdo);
$document = new App\Services\DocumentStockService($pdo);
$assembly = new App\Services\ProdutoMontagemService($pdo);
$purchaseRepo = new App\Repositories\CompraEntradaRepository($pdo);
$purchaseService = new App\Services\CompraEntradaService($pdo, $purchaseRepo, new App\Repositories\FornecedorRepository($pdo), $repo);
function createProduct(string $name, float $cost, string $type = 'simples', array $parts = []): int {
    global $repo, $service;
    $data = $service->normalize(['nome' => $name, 'custo' => $cost, 'preco1' => max(1, $cost * 2), 'tipo_produto' => $type,
        'controle_estoque' => 1, 'estoque_minimo' => 0, 'componentes' => $parts]);
    unset($data['produto_origem_id'], $data['confirmar_produto_similar']);
    return $repo->create($data);
}
function parts(array $map): array { $rows = []; foreach ($map as $id => $qty) { $rows[] = ['componente_id' => $id, 'quantidade' => $qty]; } return $rows; }
function balance(int $id, string $local = 'qtdLoja'): float { global $composition; return (float) $composition->product($id)[$local]; }
function transaction(callable $action) { global $pdo; $pdo->beginTransaction(); try { $value = $action(); $pdo->commit(); return $value; } catch (Throwable $e) { $pdo->rollBack(); throw $e; } }
function buy(int $id, float $qty, float $cost, float $loja): int {
    global $purchaseService;
    $total = round($qty * $cost, 2);
    $response = $purchaseService->createFromPayload(['fornecedor_id' => 1, 'numero_nota' => 'TESTE', 'data_emissao' => '2026-10-23', 'data_entrada' => '2026-10-23', 'total_nota' => $total,
        'itens' => [['id_produto' => $id, 'quantidade_total' => $qty, 'quantidade_loja' => $loja, 'quantidade_estoque_auxiliar' => $qty - $loja, 'custo_unitario' => $cost, 'subtotal_item' => $total]],
        'parcelas' => [['vencimento' => '2026-10-23', 'valor' => $total]]]);
    check($response['status_code'] === 201, 'Purchase failed: ' . json_encode($response));
    return $response['payload']['id_compra_entrada'];
}
$asp = createProduct('Aspiração', 20);
$nivel = createProduct('Nível', 20);
$dreno = createProduct('Dreno', 40);
$screw = createProduct('Parafuso', 1);
$ring = createProduct('Anel', 5);
$flange = createProduct('Flange', 10);
$cap = createProduct('Tampa', 10);
$ball = createProduct('Bolinha', 10);
$finish = createProduct('Acabamento', 20, 'composto', parts([$cap => 1, $ball => 1]));
$return = createProduct('Retorno', 80, 'composto', parts([$ring => 1, $finish => 1, $flange => 1, $screw => 4]));
$kit = createProduct('Kit vinil', 240, 'kit', parts([$asp => 1, $nivel => 1, $dreno => 1, $return => 2]));
$existing = createProduct('Unidade já cadastrada', 30);
$pdo->prepare('UPDATE produtos SET qtdLoja = 2 WHERE id = ?')->execute([$existing]);
$existingData = $repo->findById($existing);
$existingData['tipo_produto'] = 'composto'; $existingData['componentes'] = parts([$screw => 2]);
check($service->update($existing, $existingData)['ok'] && balance($existing) === 2.0 && balance($screw) === 0.0, 'Existing simple product can acquire composition without moving stock');
$staleProduct = $repo->findById($existing);
$pdo->prepare('UPDATE produtos SET qtdLoja = 3 WHERE id = ?')->execute([$existing]);
check(!$service->update($existing, $staleProduct)['ok'] && balance($existing) === 3.0, 'Stale product form cannot overwrite concurrent stock changes');
check(count($composition->parents($return)) === 1, 'Reverse membership');
$purchaseId = buy($kit, 1, 240, 1);
fails(function () use ($repo, $kit) { $repo->delete($kit); }, 'Kit used in purchase cannot be deleted');
check(balance($kit) === 0.0 && balance($return) === 2.0 && balance($screw) === 0.0, 'Kit receipt must stop at assembled returns');
check(abs(array_sum(array_column($stock->history('compra_entrada', $purchaseId), 'valor')) - 240) < 0.0001, 'Purchase allocation must conserve value');

$preview = $assembly->preview($return, 'desmontar', 1, 'loja');
$operation = $assembly->confirm($preview, str_repeat('a', 64), 1);
check(balance($return) === 1.0 && balance($screw) === 4.0 && balance($finish) === 1.0 && balance($ball) === 0.0, 'Disassembly is one level only');
check(abs(array_sum(array_column($stock->history('montagem', $operation), 'valor'))) < 0.0001, 'Disassembly conserves value');
check($assembly->confirm($preview, str_repeat('a', 64), 1) === $operation && balance($screw) === 4.0, 'Duplicate confirmation is idempotent');
$nested = $assembly->confirm($assembly->preview($finish, 'desmontar', 1, 'loja'), str_repeat('b', 64), 1);
check(balance($finish) === 0.0 && balance($cap) === 1.0 && balance($ball) === 1.0, 'Explicit nested disassembly');
$assembly->revert($nested, 1);
$assembly->revert($operation, 1);
check(balance($return) === 2.0 && balance($screw) === 0.0, 'Assembly reversal uses original movement');

transaction(function () use ($document, $kit) { $document->applyDocumentStock('venda', 1, [['produto_id' => $kit, 'quantidade' => 1, 'origem_estoque' => 'loja']], 1); });
check(balance($return) === 0.0 && balance($kit) === 0.0, 'Selling kit consumes physical units');
transaction(function () use ($document) { $document->revertDocumentStock('venda', 1); });
fails(function () use ($document, $kit, $return) { transaction(function () use ($document, $kit, $return) {
    $document->applyDocumentStock('servico', 2, [['produto_id' => $kit, 'quantidade' => 1, 'origem_estoque' => 'loja'], ['produto_id' => $return, 'quantidade' => 1, 'origem_estoque' => 'loja']], 1);
}); }, 'Shared demand must not overdraw');
check(balance($return) === 2.0 && balance($asp) === 1.0, 'Failed document rolls back all lines');

// Change the kit after purchase: reversal must follow the saved physical items.
$data = $repo->findById($kit);
$data['componentes'] = parts([$screw => 6]);
check($service->update($kit, $data)['ok'], 'Kit composition can be edited');
$purchaseRepo->delete($purchaseId);
check(balance($return) === 0.0 && balance($asp) === 0.0 && balance($screw) === 0.0, 'Purchase reversal must ignore current kit definition');

$buyReturn = buy($return, 2, 80, 1);
check(balance($return) === 1.0 && balance($return, 'qtdEstoque') === 1.0 && balance($screw) === 0.0, 'Direct purchase does not expand composed item');
$data = $repo->findById($return); $data['componentes'] = parts([$screw => 5]);
check(!$service->update($return, $data)['ok'], 'Cannot change physical composition with stock');
$stale = $assembly->preview($return, 'desmontar', 1, 'loja');
transaction(function () use ($document, $return) { $document->applyDocumentStock('servico', 3, [['produto_id' => $return, 'quantidade' => 1, 'origem_estoque' => 'loja']], 1); });
fails(function () use ($assembly, $stale) { $assembly->confirm($stale, str_repeat('c', 64), 1); }, 'Stale preview must fail');
check(balance($return, 'qtdEstoque') === 1.0, 'Other stock location unchanged');
transaction(function () use ($document) { $document->revertDocumentStock('servico', 3); });
$op = $assembly->confirm($assembly->preview($return, 'desmontar', 1, 'loja'), str_repeat('d', 64), 1);
$assembled = $assembly->confirm($assembly->preview($return, 'montar', 1, 'loja'), str_repeat('e', 64), 1);
check(balance($return) === 1.0 && balance($screw) === 0.0, 'Manual assembly consumes parts');
$assembly->revert($assembled, 1); $assembly->revert($op, 1);

$otherKit = createProduct('Kit aninhado', 10, 'kit', parts([$kit => 2, $screw => 1]));
check($composition->expand($otherKit, 1) === [$screw => 13.0], 'Nested kits aggregate shared items');
$data = $repo->findById($kit); $data['componentes'] = parts([$otherKit => 1]);
check(!$service->update($kit, $data)['ok'], 'Indirect cycles blocked');
$data['componentes'] = parts([$kit => 1]);
check(!$service->update($kit, $data)['ok'], 'Direct cycle blocked');
$data['componentes'] = parts([$screw => 1]); $data['componentes'][] = ['componente_id' => $screw, 'quantidade' => 2];
check(!$service->update($kit, $data)['ok'], 'Duplicate components blocked');
fails(function () use ($repo, $screw) { $repo->delete($screw); }, 'Referenced products cannot be deleted');

$zero = createProduct('Sem custo', 0);
$zeroKit = createProduct('Kit sem referência', 1, 'kit', parts([$zero => 1]));
fails(function () use ($stock, $zeroKit) { transaction(function () use ($stock, $zeroKit) {
    $stock->purchase(999, 999, ['id_produto' => $zeroKit, 'quantidade_total' => 1, 'quantidade_loja' => 1, 'custo_unitario' => 20, 'desconto_valor' => 0], 1);
}); }, 'Missing allocation costs blocked');
check(balance($zero) === 0.0, 'Missing reference cost must not mutate stock');

$distributed = buy($kit, 2, 12, 1);
check(balance($kit) === 0.0 && balance($screw) === 6.0 && balance($screw, 'qtdEstoque') === 6.0, 'Kit purchase distribution respects both locations');
$purchaseRepo->delete($distributed);
check(balance($screw) === 0.0 && balance($screw, 'qtdEstoque') === 0.0, 'Distributed kit reversal');
$pdo->prepare("DELETE FROM produto_estoque_eventos WHERE tipo_origem = 'compra_entrada' AND origem_id = ?")->execute([$buyReturn]);
$purchaseRepo->delete($buyReturn);
check(balance($return) === 0.0 && balance($return, 'qtdEstoque') === 0.0, 'Legacy purchase fallback still reverses physical products');
$pdo->prepare("INSERT INTO estoque_movimentacoes (id_produto, tipo_origem, id_origem, destino_estoque, quantidade, custo_unitario, saldo_anterior, saldo_posterior) VALUES (?, 'venda', 9000, 'loja', 1, 1, 1, 0)")->execute([$screw]);
transaction(function () use ($document) { $document->revertDocumentStock('venda', 9000); });
check(balance($screw) === 1.0, 'Legacy sale fallback still returns stock');
transaction(function () use ($document) { $document->revertDocumentStock('venda', 9000); });
check(balance($screw) === 1.0, 'Repeated legacy reversal does not duplicate stock');
echo "OK: kit receipt/sale/service, one-level disassembly, assembly, costs, snapshots, reversals, locations, cycles, rollback and idempotency (temporary tables).\n";

if (in_array('--render', $argv, true)) {
    function app_url($path) { return '/' . $path; }
    $produto = $repo->findById($kit);
    $id = $kit;
    ob_start();
    echo '<form id="test-form"><input id="controle_estoque" type="checkbox" checked><input id="produto-form-qtd-loja" value="0"><input id="produto-form-qtd-estoque" value="0">';
    include __DIR__ . '/../produtos/_composicao.php';
    echo '</form>';
    echo '<div id="test-product-ids" data-return="' . $return . '" data-screw="' . $screw . '"></div>';
    echo "\nFIXTURE_END";
    $markup = ob_get_clean();
    echo 'FIXTURE_BASE64:' . base64_encode($markup) . PHP_EOL;
}
