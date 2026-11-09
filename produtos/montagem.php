<?php
include '../includes/db.php';
require_login();
$id = (int) ($_GET['id'] ?? 0);
$composition = new \App\Services\ProdutoComposicaoService($pdo);
$service = new \App\Services\ProdutoMontagemService($pdo);
$product = (new \App\Repositories\ProdutoRepository($pdo))->findById($id);
if (!$product || $product['tipo_produto'] !== 'composto') {
    header('Location: ' . app_url('produtos/listar.php'));
    exit;
}
$error = '';
$preview = null;
$token = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    try {
        $action = (string) ($_POST['acao'] ?? '');
        if ($action === 'confirmar') {
            $token = (string) ($_POST['token'] ?? '');
            $stored = $_SESSION['montagem_previas'][$token] ?? null;
            if (!$stored || $stored['expires'] < time() || (int) $stored['plan']['produto_id'] !== $id) {
                throw new \App\Services\DocumentStockException('Prévia expirada. Gere uma nova prévia.');
            }
            $operationId = $service->confirm($stored['plan'], $token, (int) (auth_user_id() ?? 0));
            header('Location: ' . app_url('produtos/montagem.php?id=' . $id . '&sucesso=1&operacao=' . $operationId));
            exit;
        } elseif ($action === 'estornar') {
            $operationId = (int) ($_POST['operacao_id'] ?? 0);
            $check = $pdo->prepare('SELECT id FROM produto_montagens WHERE id = ? AND produto_id = ?');
            $check->execute([$operationId, $id]);
            if (!$check->fetchColumn()) { throw new \App\Services\DocumentStockException('Operação inválida.'); }
            $service->revert($operationId, (int) (auth_user_id() ?? 0));
            header('Location: ' . app_url('produtos/montagem.php?id=' . $id . '&sucesso=1'));
            exit;
        } else {
            $preview = $service->preview($id, $action, (float) str_replace(',', '.', (string) ($_POST['quantidade'] ?? 0)), (string) ($_POST['local'] ?? ''));
            $token = bin2hex(random_bytes(32));
            $_SESSION['montagem_previas'] = array_slice($_SESSION['montagem_previas'] ?? [], -9, null, true);
            $_SESSION['montagem_previas'][$token] = ['plan' => $preview, 'expires' => time() + 1800];
        }
    } catch (\App\Services\DocumentStockException $e) { $error = $e->getMessage(); }
    catch (\Throwable $e) { error_log($e->getMessage()); $error = 'Não foi possível concluir a operação.'; }
}
$stmt = $pdo->prepare('SELECT * FROM produto_montagens WHERE produto_id = ? ORDER BY id DESC LIMIT 50');
$stmt->execute([$id]);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);
$escape = static function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
include '../includes/header.php';
?>
<div class="container mt-4">
    <div class="card mb-4"><div class="card-body">
        <h4>Montar / Desmontar: <?= $escape($product['nome']) ?></h4>
        <p>Escolha o local e confira as movimentações antes de confirmar. Cada operação desmonta apenas um nível.</p>
        <a href="<?= app_url('produtos/editar.php?id=' . $id) ?>">Voltar ao cadastro</a>
        <?php if ($error): ?><div class="alert alert-danger mt-3" role="alert"><?= $escape($error) ?></div><?php endif; ?>
        <?php if (isset($_GET['sucesso'])): ?><div class="alert alert-success mt-3">Operação concluída.</div><?php endif; ?>
        <form method="post" class="row g-3 mt-2">
            <?= csrf_input() ?>
            <div class="col-md-4"><label for="montagem-acao" class="form-label">Ação</label><select class="form-select" id="montagem-acao" name="acao"><option value="montar">Montar produto a partir das peças</option><option value="desmontar" <?= ($_POST['acao'] ?? '') === 'desmontar' ? 'selected' : '' ?>>Desmontar produto e liberar peças</option></select></div>
            <div class="col-md-3"><label for="montagem-quantidade" class="form-label">Quantidade</label><input class="form-control" id="montagem-quantidade" type="number" min="0.001" max="999999999" step="0.001" name="quantidade" required value="<?= $escape($_POST['quantidade'] ?? 1) ?>"></div>
            <div class="col-md-3"><label for="montagem-local" class="form-label">Local</label><select class="form-select" id="montagem-local" name="local"><option value="loja">Loja</option><option value="estoque_auxiliar" <?= ($_POST['local'] ?? '') === 'estoque_auxiliar' ? 'selected' : '' ?>>Estoque Auxiliar</option></select></div>
            <div class="col-md-2 align-self-end"><button class="btn btn-primary" type="submit">Gerar prévia</button></div>
        </form>
    </div></div>
    <?php if ($preview): ?>
        <div class="card mb-4"><div class="card-body"><h5>Confira as movimentações — <?= $preview['local'] === 'loja' ? 'Loja' : 'Estoque Auxiliar' ?></h5>
            <div class="table-responsive"><table class="table"><thead><tr><th>Produto</th><th>Entrada / saída</th><th>Saldo antes</th><th>Saldo depois</th><th>Valor transferido</th></tr></thead><tbody>
                <?php foreach ($preview['movimentos'] as $move): ?><tr><td><?= $escape($move['nome']) ?></td><td><?= $move['quantidade'] > 0 ? '+' : '' ?><?= number_format($move['quantidade'], 3, ',', '.') ?></td><td><?= number_format($move['saldo_antes'], 3, ',', '.') ?></td><td><?= number_format($move['saldo_depois'], 3, ',', '.') ?></td><td>R$ <?= number_format(abs($move['valor']), 4, ',', '.') ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <form method="post"><?= csrf_input() ?><input type="hidden" name="acao" value="confirmar"><input type="hidden" name="token" value="<?= $escape($token) ?>"><button class="btn btn-success" type="submit">Confirmar <?= $preview['acao'] === 'montar' ? 'montagem' : 'desmontagem' ?></button></form>
        </div></div>
    <?php endif; ?>
    <div class="card"><div class="card-body"><h5>Histórico — últimas 50 operações</h5>
        <div class="table-responsive"><table class="table"><thead><tr><th>Operação</th><th>Data</th><th>Local</th><th>Quantidade</th><th>Estado</th><th>Ação</th></tr></thead><tbody>
        <?php foreach ($history as $operation): ?>
            <tr><td>#<?= (int) $operation['id'] ?> <?= $operation['acao'] === 'montar' ? 'Montagem' : 'Desmontagem' ?></td><td><?= $escape($operation['created_at']) ?></td><td><?= $operation['local_estoque'] === 'loja' ? 'Loja' : 'Estoque Auxiliar' ?></td><td><?= $escape($operation['quantidade']) ?></td><td><?= $escape($operation['estado']) ?></td><td>
                <?php if ($operation['estado'] === 'confirmado'): ?><form method="post" onsubmit="return confirm('Estornar esta operação? As entradas e saídas serão revertidas se houver saldo.');"><?= csrf_input() ?><input type="hidden" name="acao" value="estornar"><input type="hidden" name="operacao_id" value="<?= (int) $operation['id'] ?>"><button class="btn btn-outline-danger btn-sm">Estornar</button></form><?php endif; ?>
            </td></tr>
            <tr><td colspan="6"><details><summary>Itens movimentados</summary>
                <?php $eventsQuery = $pdo->prepare('SELECT * FROM produto_estoque_eventos WHERE tipo_origem = ? AND origem_id = ? ORDER BY id'); $eventsQuery->execute(['montagem', $operation['id']]); ?>
                <ul><?php foreach ($eventsQuery->fetchAll(PDO::FETCH_ASSOC) as $event): ?><li><?= $escape($event['nome_snapshot']) ?>: <?= $escape($event['quantidade']) ?> — R$ <?= number_format(abs((float) $event['valor']), 4, ',', '.') ?></li><?php endforeach; ?></ul>
            </details></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </div></div>
</div>
<?php include '../includes/footer.php'; ?>
