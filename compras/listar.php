<?php
include '../includes/db.php';
require_login();
require_once dirname(__DIR__) . '/despesas/_helpers.php';

despesas_ensure_schema($pdo);

$tab = ($_GET['tab'] ?? 'compras') === 'despesas' ? 'despesas' : 'compras';
$compraRepository = new \App\Repositories\CompraEntradaRepository($pdo);
$despesaController = new \App\Controllers\DespesaController($pdo);

$compras = $compraRepository->listWithFornecedor([
    'data_inicial' => despesa_normalize_date($_GET['compra_data_inicial'] ?? ''),
    'data_final' => despesa_normalize_date($_GET['compra_data_final'] ?? ''),
    'nome_fornecedor' => trim((string) ($_GET['compra_fornecedor'] ?? '')),
    'numero_nota' => trim((string) ($_GET['compra_documento'] ?? '')),
    'valor_minimo' => trim((string) ($_GET['compra_valor_minimo'] ?? '')),
    'valor_maximo' => trim((string) ($_GET['compra_valor_maximo'] ?? '')),
]);

$filtrosDespesas = [
    'data_inicial' => despesa_normalize_date($_GET['data_inicial'] ?? ''),
    'data_final' => despesa_normalize_date($_GET['data_final'] ?? ''),
    'fornecedor' => trim((string) ($_GET['fornecedor'] ?? '')),
    'numero_documento' => trim((string) ($_GET['numero_documento'] ?? '')),
    'descricao' => trim((string) ($_GET['descricao'] ?? '')),
    'ordem_servico' => trim((string) ($_GET['ordem_servico'] ?? '')),
    'sem_ordem' => !empty($_GET['sem_ordem']) ? '1' : '',
    'status_financeiro' => trim((string) ($_GET['status_financeiro'] ?? '')),
    'valor_minimo' => trim((string) ($_GET['valor_minimo'] ?? '')),
    'valor_maximo' => trim((string) ($_GET['valor_maximo'] ?? '')),
    'usuario_responsavel' => trim((string) ($_GET['usuario_responsavel'] ?? '')),
];
$page = max(1, (int) ($_GET['page'] ?? 1));
$despesasPage = $despesaController->list($filtrosDespesas, $page, 15);
$despesas = $despesasPage['items'];

$statusMessages = [
    'despesa_removida' => ['success', 'Despesa removida com sucesso.'],
    'despesa_nao_encontrada' => ['warning', 'Despesa nao encontrada.'],
    'erro_remover_despesa' => ['danger', 'Não foi possível remover a despesa.'],
    'excluido' => ['success', 'Compra removida com sucesso.'],
    'erro_exclusao' => ['danger', 'Não foi possível remover a compra.'],
    'firewall' => ['warning', 'Confirmacao de senha obrigatoria para remover a compra.'],
];
$status = (string) ($_GET['status'] ?? '');

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="mb-0"><i class="fas fa-clipboard-list me-2"></i>Gerenciamento de Compras</h4>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= app_url('compras/entrada.php'); ?>" class="btn btn-success btn-sm"><i class="fas fa-truck-loading me-1"></i>Nova compra</a>
                <a href="<?= app_url('despesas/nova.php'); ?>" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i>Nova despesa</a>
            </div>
        </div>
        <div class="card-body">
            <?php if (isset($statusMessages[$status])): ?>
                <div class="alert alert-<?= htmlspecialchars($statusMessages[$status][0], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($statusMessages[$status][1], ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <ul class="nav nav-tabs mb-4">
                <li class="nav-item"><a class="nav-link <?= $tab === 'compras' ? 'active' : '' ?>" href="<?= app_url('compras/listar.php'); ?>?tab=compras">Compras para estoque</a></li>
                <li class="nav-item"><a class="nav-link <?= $tab === 'despesas' ? 'active' : '' ?>" href="<?= app_url('compras/listar.php'); ?>?tab=despesas">Despesas</a></li>
            </ul>

            <?php if ($tab === 'compras'): ?>
                <div class="card border-0 bg-light mb-4">
                    <div class="card-header bg-transparent"><h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filtros de compras para estoque</h5></div>
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <input type="hidden" name="tab" value="compras">
                            <div class="col-md-3"><label class="form-label" for="compra_data_inicial">Data inicial</label><input type="text" class="form-control js-date-br" id="compra_data_inicial" name="compra_data_inicial" value="<?= htmlspecialchars(despesa_date_input(despesa_normalize_date($_GET['compra_data_inicial'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" placeholder="dd/mm/aaaa"></div>
                            <div class="col-md-3"><label class="form-label" for="compra_data_final">Data final</label><input type="text" class="form-control js-date-br" id="compra_data_final" name="compra_data_final" value="<?= htmlspecialchars(despesa_date_input(despesa_normalize_date($_GET['compra_data_final'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" placeholder="dd/mm/aaaa"></div>
                            <div class="col-md-3"><label class="form-label" for="compra_fornecedor">Fornecedor</label><input type="text" class="form-control" id="compra_fornecedor" name="compra_fornecedor" value="<?= htmlspecialchars((string) ($_GET['compra_fornecedor'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-md-3"><label class="form-label" for="compra_documento">Documento</label><input type="text" class="form-control" id="compra_documento" name="compra_documento" value="<?= htmlspecialchars((string) ($_GET['compra_documento'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-md-3"><label class="form-label" for="compra_valor_minimo">Valor minimo</label><input type="number" step="0.01" min="0" class="form-control" id="compra_valor_minimo" name="compra_valor_minimo" value="<?= htmlspecialchars((string) ($_GET['compra_valor_minimo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-md-3"><label class="form-label" for="compra_valor_maximo">Valor máximo</label><input type="number" step="0.01" min="0" class="form-control" id="compra_valor_maximo" name="compra_valor_maximo" value="<?= htmlspecialchars((string) ($_GET['compra_valor_maximo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-12 d-flex justify-content-end gap-2"><a href="<?= app_url('compras/listar.php'); ?>?tab=compras" class="btn btn-outline-secondary">Limpar</a><button class="btn btn-primary" type="submit"><i class="fas fa-search me-1"></i>Filtrar</button></div>
                        </form>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle">
                        <thead class="table-dark"><tr><th>ID</th><th>Data</th><th>Fornecedor</th><th>Documento</th><th>Total</th><th>Status financeiro</th><th>Responsável</th><th>Ações</th></tr></thead>
                        <tbody>
                        <?php if (!$compras): ?><tr><td colspan="8" class="text-center text-muted">Nenhuma compra encontrada.</td></tr><?php endif; ?>
                        <?php foreach ($compras as $compra): ?>
                            <tr>
                                <td><?= str_pad((string) (int) $compra['id_compra_entrada'], 6, '0', STR_PAD_LEFT) ?></td>
                                <td><?= despesa_date_br($compra['data_entrada'] ?? '') ?></td>
                                <td><?= htmlspecialchars(despesa_fornecedor_nome($compra), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) ($compra['numero_nota'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= despesa_money($compra['total_nota'] ?? 0) ?></td>
                                <td><?= htmlspecialchars((string) ($compra['condicao_pagamento'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) ($compra['id_usuario_lancamento'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        <a class="btn btn-sm btn-outline-primary" href="<?= app_url('compras/detalhes.php'); ?>?id=<?= (int) $compra['id_compra_entrada'] ?>"><i class="fas fa-eye me-1"></i>Ver</a>
                                        <button class="btn btn-sm btn-outline-secondary" type="button" disabled title="A compra usa o fluxo atual de entrada de mercadoria, que nao possui edição nesta tela."><i class="fas fa-pen me-1"></i>Editar</button>
                                        <form method="POST" action="<?= app_url('compras/excluir.php'); ?>" class="d-inline-block m-0 js-firewall-form" data-firewall-entity="compra_entrada" data-firewall-intent="delete" data-firewall-record-id="<?= (int) $compra['id_compra_entrada'] ?>" data-firewall-label="remover a compra #<?= str_pad((string) (int) $compra['id_compra_entrada'], 6, '0', STR_PAD_LEFT) ?>">
                                            <?= csrf_input() ?>
                                            <input type="hidden" name="id" value="<?= (int) $compra['id_compra_entrada'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash me-1"></i>Remover</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="card border-0 bg-light mb-4">
                    <div class="card-header bg-transparent"><h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filtros de despesas</h5></div>
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <input type="hidden" name="tab" value="despesas">
                            <div class="col-md-3"><label class="form-label" for="data_inicial">Data inicial</label><input type="text" class="form-control js-date-br" id="data_inicial" name="data_inicial" value="<?= htmlspecialchars(despesa_date_input($filtrosDespesas['data_inicial']), ENT_QUOTES, 'UTF-8') ?>" placeholder="dd/mm/aaaa"></div>
                            <div class="col-md-3"><label class="form-label" for="data_final">Data final</label><input type="text" class="form-control js-date-br" id="data_final" name="data_final" value="<?= htmlspecialchars(despesa_date_input($filtrosDespesas['data_final']), ENT_QUOTES, 'UTF-8') ?>" placeholder="dd/mm/aaaa"></div>
                            <div class="col-md-3"><label class="form-label" for="fornecedor">Fornecedor</label><input type="text" class="form-control" id="fornecedor" name="fornecedor" value="<?= htmlspecialchars($filtrosDespesas['fornecedor'], ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-md-3"><label class="form-label" for="numero_documento">Documento</label><input type="text" class="form-control" id="numero_documento" name="numero_documento" value="<?= htmlspecialchars($filtrosDespesas['numero_documento'], ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-md-3"><label class="form-label" for="descricao">Descrição</label><input type="text" class="form-control" id="descricao" name="descricao" value="<?= htmlspecialchars($filtrosDespesas['descricao'], ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-md-3"><label class="form-label" for="ordem_servico">Ordem de serviço</label><input type="number" class="form-control" id="ordem_servico" name="ordem_servico" value="<?= htmlspecialchars($filtrosDespesas['ordem_servico'], ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-md-3"><label class="form-label" for="status_financeiro">Status financeiro</label><select class="form-select" id="status_financeiro" name="status_financeiro"><option value="">Todos</option><option value="aberto" <?= $filtrosDespesas['status_financeiro'] === 'aberto' ? 'selected' : '' ?>>Aberto</option><option value="pago" <?= $filtrosDespesas['status_financeiro'] === 'pago' ? 'selected' : '' ?>>Pago</option></select></div>
                            <div class="col-md-3"><label class="form-label" for="usuario_responsavel">Responsável</label><input type="text" class="form-control" id="usuario_responsavel" name="usuario_responsavel" value="<?= htmlspecialchars($filtrosDespesas['usuario_responsavel'], ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-md-3"><label class="form-label" for="valor_minimo">Valor minimo</label><input type="number" step="0.01" min="0" class="form-control" id="valor_minimo" name="valor_minimo" value="<?= htmlspecialchars($filtrosDespesas['valor_minimo'], ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-md-3"><label class="form-label" for="valor_maximo">Valor máximo</label><input type="number" step="0.01" min="0" class="form-control" id="valor_maximo" name="valor_maximo" value="<?= htmlspecialchars($filtrosDespesas['valor_maximo'], ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-md-3 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" id="sem_ordem" name="sem_ordem" value="1" <?= $filtrosDespesas['sem_ordem'] ? 'checked' : '' ?>><label class="form-check-label" for="sem_ordem">Listar sem ordem de servico</label></div></div>
                            <div class="col-12 d-flex justify-content-end gap-2"><a href="<?= app_url('compras/listar.php'); ?>?tab=despesas" class="btn btn-outline-secondary">Limpar</a><button class="btn btn-primary" type="submit"><i class="fas fa-search me-1"></i>Filtrar</button></div>
                        </form>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle">
                        <thead class="table-dark"><tr><th>ID</th><th>Data</th><th>Fornecedor</th><th>Documento</th><th>Descrição</th><th>Ordem</th><th>Total</th><th>Status financeiro</th><th>Responsável</th><th>Ações</th></tr></thead>
                        <tbody>
                        <?php if (!$despesas): ?><tr><td colspan="10" class="text-center text-muted">Nenhuma despesa encontrada.</td></tr><?php endif; ?>
                        <?php foreach ($despesas as $despesa): ?>
                            <tr>
                                <td><?= str_pad((string) (int) $despesa['id_despesa'], 6, '0', STR_PAD_LEFT) ?></td>
                                <td><?= despesa_date_br($despesa['data_despesa'] ?? '') ?></td>
                                <td><?= htmlspecialchars(despesa_fornecedor_nome($despesa), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) ($despesa['numero_documento'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars(despesa_resumo_descricao($despesa), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= empty($despesa['ordem_servico_id']) ? 'Sem ordem de servico' : str_pad((string) (int) $despesa['ordem_servico_id'], 6, '0', STR_PAD_LEFT) ?></td>
                                <td><?= despesa_money($despesa['valor_total'] ?? 0) ?></td>
                                <td><?= $despesa['status_financeiro'] === 'aberto' ? 'Aberto' : 'Pago' ?></td>
                                <td><?= htmlspecialchars((string) ($despesa['usuario_nome'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        <a class="btn btn-sm btn-outline-primary" href="<?= app_url('despesas/detalhes.php'); ?>?id=<?= (int) $despesa['id_despesa'] ?>"><i class="fas fa-eye me-1"></i>Ver</a>
                                        <a class="btn btn-sm btn-outline-warning" href="<?= app_url('despesas/nova.php'); ?>?id=<?= (int) $despesa['id_despesa'] ?>"><i class="fas fa-pen me-1"></i>Editar</a>
                                        <form method="POST" action="<?= app_url('despesas/excluir.php'); ?>" class="d-inline-block m-0" onsubmit="return confirm('Remover esta despesa?');">
                                            <?= csrf_input() ?>
                                            <input type="hidden" name="id" value="<?= (int) $despesa['id_despesa'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash me-1"></i>Remover</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (($despesasPage['pages'] ?? 1) > 1): ?>
                    <nav class="mt-3">
                        <ul class="pagination justify-content-end">
                            <?php for ($i = 1; $i <= (int) $despesasPage['pages']; $i++): ?>
                                <?php $params = $_GET; $params['tab'] = 'despesas'; $params['page'] = $i; ?>
                                <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= app_url('compras/listar.php'); ?>?<?= http_build_query($params) ?>"><?= $i ?></a></li>
                            <?php endfor; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php render_action_firewall_modal(); ?>

<script src="<?= app_url('assets/js/action_firewall.js'); ?>"></script>
<script>
document.querySelectorAll('.js-date-br').forEach((input) => {
  input.addEventListener('input', () => {
    const digits = input.value.replace(/\D/g, '').slice(0, 8);
    input.value = digits.length > 4 ? `${digits.slice(0,2)}/${digits.slice(2,4)}/${digits.slice(4)}` : (digits.length > 2 ? `${digits.slice(0,2)}/${digits.slice(2)}` : digits);
  });
});

window.ActionFirewall && window.ActionFirewall.init({
  endpoint: <?= json_encode(app_url('includes/confirmar_senha.php'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
  csrfToken: <?= json_encode(csrf_token(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
});
</script>

<?php include '../includes/footer.php'; ?>
