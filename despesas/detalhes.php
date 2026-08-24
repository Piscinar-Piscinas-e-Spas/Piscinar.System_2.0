<?php
include '../includes/db.php';
require_login();
require_once __DIR__ . '/_helpers.php';

despesas_ensure_schema($pdo);

$despesaId = (int) ($_GET['id'] ?? 0);
$controller = new \App\Controllers\DespesaController($pdo);
$detalhes = $despesaId > 0 ? $controller->findCompleteById($despesaId) : null;

if (!$detalhes) {
    header('Location: ' . app_url('compras/listar.php?tab=despesas'));
    exit;
}

$despesa = $detalhes['despesa'];
$itens = $detalhes['itens'];
$parcelas = $detalhes['parcelas'];
$responsavelCusto = (string) ($despesa['responsavel_custo'] ?? 'empresa');
$responsavelCustoLabel = $responsavelCusto === 'cliente' ? 'Cliente' : 'Empresa';

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="mb-0"><i class="fas fa-file-invoice-dollar me-2"></i>Detalhes da Despesa</h4>
            <div class="d-flex gap-2">
                <a href="<?= app_url('despesas/nova.php'); ?>?id=<?= (int) $despesa['id_despesa'] ?>" class="btn btn-sm btn-outline-warning"><i class="fas fa-pen me-1"></i>Editar</a>
                <a href="<?= app_url('compras/listar.php'); ?>?tab=despesas" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Voltar</a>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3"><small class="text-uppercase text-muted">Codigo</small><div class="fw-semibold"><?= str_pad((string) (int) $despesa['id_despesa'], 6, '0', STR_PAD_LEFT) ?></div></div>
                <div class="col-md-3"><small class="text-uppercase text-muted">Fornecedor</small><div class="fw-semibold"><?= htmlspecialchars(despesa_fornecedor_nome($despesa), ENT_QUOTES, 'UTF-8') ?></div></div>
                <div class="col-md-3"><small class="text-uppercase text-muted">Documento</small><div><?= htmlspecialchars((string) $despesa['tipo_documento'] . ' ' . $despesa['numero_documento'], ENT_QUOTES, 'UTF-8') ?></div></div>
                <div class="col-md-3"><small class="text-uppercase text-muted">Status</small><div><?= htmlspecialchars((string) $despesa['status'], ENT_QUOTES, 'UTF-8') ?></div></div>
                <div class="col-md-3"><small class="text-uppercase text-muted">Data emissao</small><div><?= despesa_date_br($despesa['data_emissao'] ?? '') ?></div></div>
                <div class="col-md-3"><small class="text-uppercase text-muted">Data despesa</small><div><?= despesa_date_br($despesa['data_despesa'] ?? '') ?></div></div>
                <div class="col-md-3"><small class="text-uppercase text-muted">Responsável</small><div><?= htmlspecialchars((string) ($despesa['usuario_nome'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></div></div>
                <div class="col-md-3"><small class="text-uppercase text-muted">Responsavel pelo custo</small><div><?= htmlspecialchars($responsavelCustoLabel, ENT_QUOTES, 'UTF-8') ?></div></div>
                <div class="col-md-3"><small class="text-uppercase text-muted">Aviso de reembolso</small><div><?= !empty($despesa['reembolso_funcionario']) ? htmlspecialchars((string) ($despesa['reembolso_funcionario_nome'] ?? '-'), ENT_QUOTES, 'UTF-8') : 'Nao' ?></div></div>
                <div class="col-md-3"><small class="text-uppercase text-muted">Criada em</small><div><?= htmlspecialchars((string) ($despesa['created_at'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></div></div>
                <div class="col-md-3"><small class="text-uppercase text-muted">Ultima alteracao</small><div><?= htmlspecialchars((string) ($despesa['updated_at'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></div></div>
                <div class="col-12"><small class="text-uppercase text-muted">Observacoes</small><div><?= nl2br(htmlspecialchars((string) ($despesa['observacoes'] ?? '-'), ENT_QUOTES, 'UTF-8')) ?></div></div>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0"><i class="fas fa-list me-2"></i>Itens</h5></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped align-middle mb-0">
                    <thead class="table-dark"><tr><th>#</th><th>Tipo</th><th>Produto ou descrição</th><th>Qtd</th><th>Unitário</th><th>Desconto</th><th>Subtotal</th></tr></thead>
                    <tbody>
                    <?php foreach ($itens as $item): ?>
                        <tr>
                            <td><?= (int) $item['ordem'] ?></td>
                            <td><?= htmlspecialchars((string) $item['tipo_item'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) (($item['tipo_item'] === 'PRODUTO' ? ($item['produto_nome'] ?? '') : ($item['descricao'] ?? '')) ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= number_format((float) $item['quantidade'], 3, ',', '.') ?></td>
                            <td><?= despesa_money($item['valor_unitario']) ?></td>
                            <td><?= despesa_money($item['desconto']) ?></td>
                            <td><?= despesa_money($item['subtotal']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h5 class="mb-0"><i class="fas fa-calculator me-2"></i>Totais</h5></div>
                <div class="card-body">
                    <div class="d-flex justify-content-between"><span>Subtotal</span><strong><?= despesa_money($despesa['subtotal']) ?></strong></div>
                    <div class="d-flex justify-content-between"><span>Desconto</span><strong><?= despesa_money($despesa['desconto']) ?></strong></div>
                    <div class="d-flex justify-content-between"><span>Frete</span><strong><?= despesa_money($despesa['frete']) ?></strong></div>
                    <div class="d-flex justify-content-between"><span>Acrescimo</span><strong><?= despesa_money($despesa['acrescimo']) ?></strong></div>
                    <div class="d-flex justify-content-between"><span>Outras despesas</span><strong><?= despesa_money($despesa['outras_despesas']) ?></strong></div>
                    <hr>
                    <div class="d-flex justify-content-between fs-5"><span>Total</span><strong class="text-success"><?= despesa_money($despesa['valor_total']) ?></strong></div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h5 class="mb-0"><i class="fas fa-tools me-2"></i>Ordem de serviço e cliente</h5></div>
                <div class="card-body">
                    <?php if (!empty($despesa['ordem_servico_id'])): ?>
                        <div class="mb-2"><small class="text-uppercase text-muted">Ordem</small><div class="fw-semibold">#<?= str_pad((string) (int) $despesa['ordem_servico_id'], 6, '0', STR_PAD_LEFT) ?></div></div>
                        <div class="mb-2"><small class="text-uppercase text-muted">Serviço</small><div><?= despesa_date_br($despesa['data_servico'] ?? '') ?> - <?= despesa_money($despesa['ordem_total'] ?? 0) ?></div></div>
                        <div class="mb-3"><small class="text-uppercase text-muted">Cliente</small><div><?= htmlspecialchars((string) ($despesa['nome_cliente'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></div></div>
                        <a href="<?= app_url('servicos/detalhes.php'); ?>?id=<?= (int) $despesa['ordem_servico_id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-eye me-1"></i>Ver ordem</a>
                    <?php else: ?>
                        <div class="text-muted">Sem ordem de servico</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-header"><h5 class="mb-0"><i class="fas fa-money-bill-wave me-2"></i>Financeiro</h5></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped align-middle mb-0">
                    <thead class="table-dark"><tr><th>#</th><th>Vencimento</th><th>Valor</th><th>Forma</th><th>Conta</th><th>Centro custo</th><th>Categoria</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($parcelas as $parcela): ?>
                        <tr>
                            <td><?= (int) $parcela['numero_parcela'] ?>/<?= (int) $parcela['qtd_parcelas'] ?></td>
                            <td><?= despesa_date_br($parcela['vencimento'] ?? '') ?></td>
                            <td><?= despesa_money($parcela['valor_parcela']) ?></td>
                            <td><?= htmlspecialchars((string) $parcela['tipo_pagamento'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($parcela['conta_financeira'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($parcela['centro_custo'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($parcela['categoria_financeira'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= empty($parcela['data_pagamento']) ? 'Aberto' : 'Pago' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
