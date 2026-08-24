<?php
include '../includes/db.php';
require_login();
require_once __DIR__ . '/_helpers.php';

despesas_ensure_schema($pdo);

$controller = new \App\Controllers\DespesaController($pdo);
$formData = $controller->formData();
$fornecedores = $formData['fornecedores'];
$produtos = $formData['produtos'];
$ordens = $formData['ordens'];
$compradores = $formData['compradores'];
$despesaId = (int) ($_GET['id'] ?? 0);
$detalhes = $despesaId > 0 ? $controller->findCompleteById($despesaId) : null;

if ($despesaId > 0 && !$detalhes) {
    header('Location: ' . app_url('compras/listar.php?tab=despesas'));
    exit;
}

$despesa = $detalhes['despesa'] ?? [];
$itens = $detalhes['itens'] ?? [];
$parcelas = $detalhes['parcelas'] ?? [];
$hoje = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');

include '../includes/header.php';
?>

<div class="card">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <h4 class="mb-0"><i class="fas fa-file-invoice-dollar me-2"></i><?= $despesaId > 0 ? 'Editar Despesa' : 'Despesas' ?></h4>
        <span class="badge bg-light text-dark">Despesa sem movimentar estoque</span>
    </div>
    <div class="card-body">
        <form id="formDespesa" class="row g-3" autocomplete="off">
            <?= csrf_input() ?>
            <input type="hidden" id="idDespesa" value="<?= (int) $despesaId ?>">
            <input type="hidden" id="criadoPor" value="<?= (int) ($despesa['criado_por'] ?? 0) ?>">

            <div class="col-12">
                <div class="card border-primary-subtle">
                    <div class="card-header bg-light">1) Fornecedor e dados do documento</div>
                    <div class="card-body">
                        <div class="row g-2 align-items-end">
                            <div class="col-lg-3"><label class="form-label" for="fornecedorBusca">Fornecedor</label><input type="text" class="form-control" id="fornecedorBusca" list="fornecedoresSugestoes" required><datalist id="fornecedoresSugestoes"><?php foreach ($fornecedores as $fornecedor): ?><option value="<?= htmlspecialchars(despesa_fornecedor_nome($fornecedor), ENT_QUOTES, 'UTF-8') ?>"></option><?php endforeach; ?></datalist></div>
                            <div class="col-lg-3"><label class="form-label" for="fornecedorRazao">Razao social</label><input type="text" class="form-control" id="fornecedorRazao"></div>
                            <div class="col-lg-2"><div class="cnpj-lookup" data-cnpj-lookup data-cnpj-mode="local-first" data-cnpj-local-endpoint="<?= htmlspecialchars(app_url('fornecedores/buscar_documento.php'), ENT_QUOTES, 'UTF-8') ?>" data-cnpj-target-documento="#fornecedorDocumento" data-cnpj-target-razao="#fornecedorRazao" data-cnpj-target-fantasia="#fornecedorBusca" data-cnpj-target-telefone="#fornecedorTelefone" data-cnpj-target-email="#fornecedorEmail" data-cnpj-target-endereco="#fornecedorEndereco" data-cnpj-target-cep="#fornecedorCep"><label class="form-label" for="fornecedorDocumento">CPF ou CNPJ</label><div class="input-group"><input type="text" class="form-control" id="fornecedorDocumento" data-cnpj-input><button type="button" class="btn btn-outline-secondary" data-cnpj-button aria-label="Buscar CNPJ"><i class="fas fa-search" aria-hidden="true"></i></button></div><div class="d-none" data-cnpj-feedback></div></div></div>
                            <div class="col-lg-2"><label class="form-label" for="fornecedorEmail">E-mail</label><input type="email" class="form-control" id="fornecedorEmail"></div>
                            <div class="col-lg-2"><label class="form-label" for="fornecedorTelefone">Telefone</label><input type="text" class="form-control" id="fornecedorTelefone"></div>
                            <div class="col-lg-2"><div class="cep-lookup" data-cep-lookup data-cep-target="#fornecedorEndereco"><label class="form-label" for="fornecedorCep">CEP</label><div class="input-group"><input type="text" class="form-control" id="fornecedorCep" inputmode="numeric" maxlength="9" data-cep-input><button type="button" class="btn btn-outline-secondary" data-cep-button aria-label="Buscar CEP"><i class="fas fa-search" aria-hidden="true"></i></button></div><div class="d-none" data-cep-feedback></div></div></div>
                            <div class="col-lg-4"><label class="form-label" for="fornecedorEndereco">Endereço</label><input type="text" class="form-control" id="fornecedorEndereco"></div>
                            <div class="col-lg-2"><label class="form-label" for="tipoDocumento">Tipo documento</label><input type="text" class="form-control" id="tipoDocumento" value="<?= htmlspecialchars((string) ($despesa['tipo_documento'] ?? 'Recibo'), ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-lg-4"><label class="form-label" for="numeroDocumento">Numero documento</label><input type="text" class="form-control" id="numeroDocumento" value="<?= htmlspecialchars((string) ($despesa['numero_documento'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required></div>
                            <div class="col-lg-2"><label class="form-label" for="dataEmissao">Data emissao</label><input type="date" class="form-control" id="dataEmissao" value="<?= htmlspecialchars((string) ($despesa['data_emissao'] ?? $hoje), ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-lg-3"><label class="form-label" for="ordemServico">Ordem de serviço opcional</label><input type="text" class="form-control" id="ordemServico" list="ordensSugestoes" value="<?= !empty($despesa['ordem_servico_id']) ? str_pad((string) (int) $despesa['ordem_servico_id'], 6, '0', STR_PAD_LEFT) : '' ?>"><datalist id="ordensSugestoes"><?php foreach ($ordens as $ordem): ?><option value="<?= str_pad((string) (int) $ordem['id_servico'], 6, '0', STR_PAD_LEFT) ?>">Serviço <?= despesa_date_br($ordem['data_servico'] ?? '') ?> - <?= htmlspecialchars((string) ($ordem['nome_cliente'] ?? 'Sem cliente'), ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></datalist></div>
                            <div class="col-lg-2"><div class="form-check mt-4"><input class="form-check-input" type="checkbox" id="dataRetroativa" <?= $despesaId > 0 ? 'checked' : '' ?>><label class="form-check-label" for="dataRetroativa">Ativar data retroativa</label></div></div>
                            <div class="col-lg-2"><label class="form-label" for="dataDespesa">Data da despesa</label><input type="date" class="form-control" id="dataDespesa" max="<?= htmlspecialchars($hoje, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars((string) ($despesa['data_despesa'] ?? $hoje), ENT_QUOTES, 'UTF-8') ?>"></div>
                            <div class="col-lg-1 d-none d-lg-block"></div>
                            <div class="col-lg-2 d-grid"><button type="button" class="btn btn-sm btn-outline-primary text-nowrap" id="btnSalvarFornecedorDespesa"><i class="fas fa-building me-1"></i>Salvar fornecedor</button></div>
                            <div class="col-12"><label class="form-label" for="observacoes">Observacoes</label><textarea class="form-control" id="observacoes" rows="2"><?= htmlspecialchars((string) ($despesa['observacoes'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="card border-primary-subtle">
                    <div class="card-header bg-light">2) Itens da despesa</div>
                    <div class="card-body">
                        <div class="row g-2 align-items-end mb-3">
                            <div class="col-lg-2"><label class="form-label" for="tipoItem">Tipo</label><select class="form-select" id="tipoItem"><option value="PRODUTO">Produto cadastrado</option><option value="DESCRITIVO">Item descritivo</option></select></div>
                            <div class="col-lg-4"><label class="form-label" for="itemBusca">Produto ou descrição</label><input type="text" class="form-control" id="itemBusca" list="produtosSugestoes"><datalist id="produtosSugestoes"><?php foreach ($produtos as $produto): ?><option value="<?= htmlspecialchars((string) $produto['nome'], ENT_QUOTES, 'UTF-8') ?>"></option><?php endforeach; ?></datalist></div>
                            <div class="col-lg-1"><label class="form-label" for="itemQtd">Qtd</label><input type="number" min="0.001" step="0.001" class="form-control" id="itemQtd" value="1"></div>
                            <div class="col-lg-2"><label class="form-label" for="itemValor">Valor unitario</label><input type="text" class="form-control" id="itemValor" value="0,00"></div>
                            <div class="col-lg-1"><label class="form-label" for="itemDesconto">Desconto</label><input type="text" class="form-control" id="itemDesconto" value="0,00"></div>
                            <div class="col-lg-2 d-grid"><button type="button" class="btn btn-success" id="btnAdicionarItem"><i class="fas fa-plus me-1"></i>Adicionar item</button></div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle" id="itensDespesaTable">
                                <thead class="table-primary"><tr><th>#</th><th>Tipo</th><th>Produto ou descrição</th><th>Qtd</th><th>Unitário</th><th>Desconto</th><th>Subtotal</th><th>Ações</th></tr></thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card border-primary-subtle h-100">
                    <div class="card-header bg-light">3) Totais da despesa</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-4"><label class="form-label" for="frete">Frete</label><input type="text" class="form-control js-total" id="frete" value="<?= number_format((float) ($despesa['frete'] ?? 0), 2, ',', '.') ?>"></div>
                            <div class="col-md-4"><label class="form-label" for="desconto">Desconto geral</label><input type="text" class="form-control js-total" id="desconto" value="<?= number_format((float) ($despesa['desconto'] ?? 0), 2, ',', '.') ?>"></div>
                            <div class="col-md-4"><label class="form-label" for="acrescimo">Acrescimo</label><input type="text" class="form-control js-total" id="acrescimo" value="<?= number_format((float) ($despesa['acrescimo'] ?? 0), 2, ',', '.') ?>"></div>
                            <div class="col-md-4"><label class="form-label" for="outrasDespesas">Outras despesas</label><input type="text" class="form-control js-total" id="outrasDespesas" value="<?= number_format((float) ($despesa['outras_despesas'] ?? 0), 2, ',', '.') ?>"></div>
                            <div class="col-md-8"><label class="form-label" for="observacoesTotais">Observacoes dos totais</label><input type="text" class="form-control" id="observacoesTotais"></div>
                            <div class="col-md-6">
                                <label class="form-label" for="responsavelCusto">Responsavel pelo custo</label>
                                <select class="form-select" id="responsavelCusto">
                                    <option value="empresa" <?= ($despesa['responsavel_custo'] ?? 'empresa') === 'empresa' ? 'selected' : '' ?>>Empresa</option>
                                    <option value="cliente" <?= ($despesa['responsavel_custo'] ?? 'empresa') === 'cliente' ? 'selected' : '' ?>>Cliente</option>
                                </select>
                            </div>
                            <div class="col-md-6 d-flex align-items-end">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="reembolsoFuncionario" <?= !empty($despesa['reembolso_funcionario']) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="reembolsoFuncionario">Criar aviso de reembolso a funcionario</label>
                                </div>
                            </div>
                            <div class="col-12" id="reembolsoFuncionarioWrap">
                                <label class="form-label" for="reembolsoFuncionarioNome">Funcionario a reembolsar</label>
                                <input type="text" class="form-control" id="reembolsoFuncionarioNome" value="<?= htmlspecialchars((string) ($despesa['reembolso_funcionario_nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Nome informado pelo usuario">
                            </div>
                        </div>
                        <hr>
                        <div class="d-flex justify-content-between"><span>Subtotal dos itens</span><strong id="subtotalLabel">R$ 0,00</strong></div>
                        <div class="d-flex justify-content-between fs-5"><span>Valor total</span><strong id="totalLabel" class="text-success">R$ 0,00</strong></div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card border-primary-subtle h-100">
                    <div class="card-header bg-light">4) Parcelas a pagar</div>
                    <div class="card-body">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-4"><label class="form-label" for="condicaoPagamento">Condicao</label><select class="form-select" id="condicaoPagamento"><option value="vista">A vista</option><option value="parcelado">Parcelado</option></select></div>
                            <div class="col-md-4"><label class="form-label" for="qtdParcelas">Qtd parcelas</label><input type="number" class="form-control" id="qtdParcelas" min="1" max="24" value="1"></div>
                            <div class="col-md-4 d-grid"><button type="button" class="btn btn-outline-primary" id="btnGerarParcelas"><i class="fas fa-calendar-alt me-1"></i>Gerar parcelas</button></div>
                        </div>
                        <div class="table-responsive mt-3">
                            <table class="table table-sm table-bordered align-middle" id="parcelasTable">
                                <thead class="table-secondary"><tr><th>#</th><th>Vencimento</th><th>Valor</th><th>Forma</th><th>Conta</th><th>Centro/Categoria</th><th>Ações</th></tr></thead>
                                <tbody></tbody>
                            </table>
                        </div>
                        <div class="mt-3">
                            <label class="form-label" for="compradorSelect">Comprador responsavel</label>
                            <select id="compradorSelect" class="form-select">
                                <option value="">Selecione um comprador...</option>
                                <?php foreach ($compradores as $comprador): ?>
                                    <option
                                        value="<?= (int) $comprador['id_usuario'] ?>"
                                        data-nome="<?= htmlspecialchars((string) $comprador['nome_exibicao'], ENT_QUOTES, 'UTF-8') ?>"
                                        <?= (int) $comprador['id_usuario'] === (int) ($despesa['comprador_id'] ?? auth_user_id() ?? 0) ? 'selected' : '' ?>
                                    >
                                        <?= htmlspecialchars((string) $comprador['nome_exibicao'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div id="despesaFeedback" class="alert d-none" role="alert"></div>
                <div class="d-flex justify-content-end gap-2">
                    <a href="<?= app_url('compras/listar.php'); ?>?tab=despesas" class="btn btn-outline-secondary">Cancelar</a>
                    <button type="submit" class="btn btn-primary" id="btnSalvarDespesa"><i class="fas fa-save me-1"></i>Salvar despesa</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
window.despesaBootstrap = {
  csrfToken: <?= json_encode(csrf_token(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
  hoje: <?= json_encode($hoje, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
  fornecedorId: <?= (int) ($despesa['fornecedor_id'] ?? 0) ?>,
  fornecedores: <?= json_encode($fornecedores, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
  produtos: <?= json_encode($produtos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
  itens: <?= json_encode($itens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
  parcelas: <?= json_encode($parcelas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
  condicao: <?= json_encode((string) ($despesa['condicao_pagamento'] ?? 'vista'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
  endpoints: {
    salvar: <?= json_encode(app_url('despesas/salvar.php'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    salvarFornecedor: <?= json_encode(app_url('fornecedores/salvar_rapido.php'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    buscarDocumento: <?= json_encode(app_url('fornecedores/buscar_documento.php'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
  }
};
</script>
<script src="<?= htmlspecialchars(app_url('assets/js/despesas_formulario.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars(app_url('assets/js/cep_lookup.js?v=endereco-com-cep-1'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars(app_url('assets/js/cnpj_lookup.js'), ENT_QUOTES, 'UTF-8') ?>"></script>

<?php include '../includes/footer.php'; ?>
