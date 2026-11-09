<?php
// Reuses the isolated sales/service fixture and real endpoint execution helper.
require __DIR__ . '/parcelas_maquininha_repository_test.php';
$pdo->exec("INSERT INTO produtos (id, nome, qtdLoja, qtdEstoque, custo, controle_estoque, tipo_produto) VALUES (2, 'Kit de teste', 0, 0, 20, 0, 'kit')");
$pdo->exec('INSERT INTO produto_componentes VALUES (2, 1, 2)');
foreach (['venda', 'servico'] as $tipo) {
    $salvar = $tipo === 'venda' ? fn($dados) => $vendaService->createFromPayload($dados) : fn($dados) => salvarServicoTeste($pdo, $dados);
    $repo = $tipo === 'venda' ? $vendaRepo : $servicoRepo;
    $dados = $payload;
    $dados['sem_alterar_estoque'] = false;
    $dados['itens'][0]['produto_id'] = $dados['itens_produto'][0]['produto_id'] = 2;
    $saldo = (float) $pdo->query('SELECT qtdLoja FROM produtos WHERE id = 1')->fetchColumn();
    $response = $salvar($dados);
    check($response['status_code'] === ($tipo === 'venda' ? 200 : 201), $tipo . ' kit save: ' . json_encode($response));
    $id = $response['payload']['id_' . $tipo];
    check((float) $pdo->query('SELECT qtdLoja FROM produtos WHERE id = 1')->fetchColumn() === $saldo - 2, $tipo . ' expands kit');
    check((float) $pdo->query('SELECT qtdLoja FROM produtos WHERE id = 2')->fetchColumn() === 0.0, $tipo . ' kit stays zero');
    $details = $repo->findCompleteById($id);
    check(count($details['itens']) === 1, $tipo . ' one commercial line');
    check((float) $details[$tipo]['total_geral'] === 39749.56, $tipo . ' no double charging');
    $pdo->exec('UPDATE produto_componentes SET quantidade = 3 WHERE produto_id = 2');
    $dados['id_' . $tipo] = $id;
    check($salvar($dados)['status_code'] === 200, $tipo . ' update kit');
    check((float) $pdo->query('SELECT qtdLoja FROM produtos WHERE id = 1')->fetchColumn() === $saldo - 3, $tipo . ' reverses original two and applies new three');
    $pdo->exec('UPDATE produto_componentes SET quantidade = 1000 WHERE produto_id = 2');
    check($salvar($dados)['status_code'] === 422, $tipo . ' insufficient stock rejected');
    check((float) $pdo->query('SELECT qtdLoja FROM produtos WHERE id = 1')->fetchColumn() === $saldo - 3, $tipo . ' failed edit preserves stock and document');
    $pdo->beginTransaction();
    (new App\Services\DocumentStockService($pdo))->revertDocumentStock($tipo, $id);
    $pdo->commit();
    check((float) $pdo->query('SELECT qtdLoja FROM produtos WHERE id = 1')->fetchColumn() === $saldo, $tipo . ' snapshot reversal ignores changed kit');
    $pdo->exec('UPDATE produto_componentes SET quantidade = 2 WHERE produto_id = 2');
}
echo "OK: kits through real sale service/repository and active service endpoint, edits, totals, insufficient stock and snapshot reversal.\n";
