<?php
include '../includes/db.php';
require_login();
require_valid_csrf();

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    header('Location: ' . app_url('logistica/inventario.php'));
    exit;
}

$modo = (string) ($_POST['local'] ?? 'loja');
$modo = $modo === 'barracao' ? 'barracao' : 'loja';
$coluna = $modo === 'barracao' ? 'qtdEstoque' : 'qtdLoja';
$tituloLocal = $modo === 'barracao' ? 'Estoque Auxiliar' : 'Loja';

$itens = $_POST['itens'] ?? [];
$busca = trim((string) ($_POST['busca'] ?? ''));
$grupo = trim((string) ($_POST['grupo'] ?? ''));
$situacao = trim((string) ($_POST['situacao'] ?? ''));
$pagina = max(1, (int) ($_POST['pagina'] ?? 1));
$porPagina = max(1, (int) ($_POST['por_pagina'] ?? 50));

$updates = [];
if (is_array($itens)) {
    foreach ($itens as $id => $quantidade) {
        $produtoId = (int) $id;
        if ($produtoId <= 0 || $quantidade === '' || $quantidade === null) {
            continue;
        }

        $updates[$produtoId] = round((float) $quantidade, 3);
    }
}

$redirectParams = [
    'local' => $modo,
    'busca' => $busca,
    'grupo' => $grupo,
    'situacao' => $situacao,
    'pagina' => $pagina,
    'por_pagina' => $porPagina,
];

if ($updates === []) {
    header('Location: ' . app_url('logistica/inventario.php?' . http_build_query($redirectParams + ['status' => 'balanco_vazio'])));
    exit;
}

$inventarioLogRepository = new \App\Repositories\InventarioLogRepository($pdo);
$inventarioLogService = new \App\Services\InventarioLogService($inventarioLogRepository);
$logFilePath = null;

try {
    $pdo->beginTransaction();
    (new \App\Services\ProdutoComposicaoService($pdo))->lock();

    $ids = array_keys($updates);
    $placeholders = implode(', ', array_fill(0, count($ids), '?'));
    $stmtProdutos = $pdo->prepare("SELECT id, nome, tipo_produto, {$coluna} AS saldo_anterior FROM produtos WHERE id IN ({$placeholders}) FOR UPDATE");
    $stmtProdutos->execute($ids);

    $produtos = [];
    foreach ($stmtProdutos->fetchAll(PDO::FETCH_ASSOC) as $produto) {
        $produtos[(int) $produto['id']] = $produto;
    }

    $stmtAtual = $pdo->prepare("UPDATE produtos SET {$coluna} = :quantidade WHERE id = :id");
    $itensRelatorio = [];

    foreach ($updates as $produtoId => $quantidadeInformada) {
        $produto = $produtos[$produtoId] ?? null;
        if (!$produto) {
            throw new RuntimeException('Produto não encontrado para o balanço.');
        }

        if ($produto['tipo_produto'] === 'kit') { throw new RuntimeException('Kits não possuem saldo próprio.'); }
        if (!is_finite($quantidadeInformada) || $quantidadeInformada < 0 || $quantidadeInformada > 999999999) {
            throw new RuntimeException('Quantidade inválida para o inventário.');
        }
        $saldoAnterior = (float) ($produto['saldo_anterior'] ?? 0);
        $diferenca = $quantidadeInformada - $saldoAnterior;
        if ($diferenca === 0) {
            continue;
        }

        $stmtAtual->execute([
            ':quantidade' => $quantidadeInformada,
            ':id' => $produtoId,
        ]);

        $itensRelatorio[] = [
            'id_produto' => $produtoId,
            'produto_nome' => (string) ($produto['nome'] ?? ''),
            'saldo_anterior' => $saldoAnterior,
            'saldo_informado' => $quantidadeInformada,
            'diferenca' => $diferenca,
            'coluna_afetada' => $coluna,
            'local_inventario' => $tituloLocal,
        ];
    }

    if ($itensRelatorio === []) {
        $pdo->rollBack();
        header('Location: ' . app_url('logistica/inventario.php?' . http_build_query($redirectParams + ['status' => 'balanco_vazio'])));
        exit;
    }

    $logResult = $inventarioLogService->recordBalanceEvent([
        'local' => $modo,
        'coluna' => $coluna,
        'busca' => $busca,
        'grupo' => $grupo,
        'pagina' => $pagina,
        'por_pagina' => $porPagina,
        'usuario_id' => (int) (auth_user_id() ?? 0),
        'usuario_nome' => auth_user_display_name(),
    ], $itensRelatorio);
    $logFilePath = (string) ($logResult['path'] ?? '');

    $pdo->commit();

    header('Location: ' . app_url('logistica/inventario.php?' . http_build_query($redirectParams + ['status' => 'balanco_salvo'])));
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($logFilePath !== '' && is_file($logFilePath)) {
        @unlink($logFilePath);
    }

    header('Location: ' . app_url('logistica/inventario.php?' . http_build_query($redirectParams + ['status' => 'balanco_erro'])));
    exit;
}
