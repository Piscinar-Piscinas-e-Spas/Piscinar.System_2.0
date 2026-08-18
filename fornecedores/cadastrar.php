<?php
include '../includes/db.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
}

$controller = new \App\Controllers\FornecedorController($pdo);
$result = $controller->create($_POST, $_SERVER['REQUEST_METHOD']);
$fornecedor = $result['data'];
$fornecedorFaladoComSucesso = (($result['alert']['type'] ?? '') === 'success');

include '../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h4><i class="fas fa-building-circle-check me-2"></i>Cadastrar Novo Fornecedor</h4>
    </div>
    <div class="card-body">
        <?= \App\Views\AlertRenderer::render($result['alert']) ?>

        <form method="POST">
            <?= csrf_input() ?>
            <div class="row">
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label" for="fornecedor-form-razao-social">Razao Social</label>
                        <input type="text" class="form-control" id="fornecedor-form-razao-social" name="razao_social" value="<?= htmlspecialchars((string) ($fornecedor['razao_social'] ?? $fornecedor['nome_fornecedor'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label" for="fornecedor-form-nome-fantasia">Nome Fantasia</label>
                        <input type="text" class="form-control" id="fornecedor-form-nome-fantasia" name="nome_fantasia" value="<?= htmlspecialchars((string) ($fornecedor['nome_fantasia'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <div class="mb-3">
                        <div class="cnpj-lookup" data-cnpj-lookup data-cnpj-mode="direct" data-cnpj-target-documento="#fornecedor-form-documento" data-cnpj-target-razao="#fornecedor-form-razao-social" data-cnpj-target-fantasia="#fornecedor-form-nome-fantasia" data-cnpj-target-telefone="#fornecedor-form-telefone" data-cnpj-target-email="#fornecedor-form-email" data-cnpj-target-endereco="#fornecedor-form-endereco" data-cnpj-target-cep="#fornecedor-form-cep">
                            <label class="form-label" for="fornecedor-form-documento">Documento (opcional)</label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="fornecedor-form-documento" name="documento" value="<?= htmlspecialchars((string) ($fornecedor['documento'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" maxlength="18" data-cnpj-input>
                                <button type="button" class="btn btn-outline-secondary" data-cnpj-button aria-label="Buscar CNPJ">
                                    <i class="fas fa-search" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="d-none" data-cnpj-feedback></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="mb-3 cep-lookup" data-cep-lookup data-cep-target="#fornecedor-form-endereco">
                        <label class="form-label" for="fornecedor-form-cep">CEP</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="fornecedor-form-cep" inputmode="numeric" maxlength="9" data-cep-input>
                            <button type="button" class="btn btn-outline-secondary" data-cep-button aria-label="Buscar CEP">
                                <i class="fas fa-search" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="d-none" data-cep-feedback></div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label" for="fornecedor-form-telefone">Telefone (opcional)</label>
                        <input type="text" class="form-control" id="fornecedor-form-telefone" name="telefone" value="<?= htmlspecialchars((string) ($fornecedor['telefone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label" for="fornecedor-form-email">E-mail (opcional)</label>
                        <input type="email" class="form-control" id="fornecedor-form-email" name="email" value="<?= htmlspecialchars((string) ($fornecedor['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label" for="fornecedor-form-endereco">Endereço</label>
                <textarea class="form-control" id="fornecedor-form-endereco" name="endereco" rows="2"><?= htmlspecialchars((string) ($fornecedor['endereco'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                <a href="<?= app_url('fornecedores/listar.php'); ?>" class="btn btn-secondary me-md-2">
                    <i class="fas fa-arrow-left me-1"></i> Voltar
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-1"></i> Salvar
                </button>
            </div>
        </form>
    </div>
</div>

<script src="<?= app_url('assets/js/cep_lookup.js?v=endereco-com-cep-1'); ?>"></script>
<script src="<?= app_url('assets/js/cnpj_lookup.js'); ?>"></script>
<?php if ($fornecedorFaladoComSucesso): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (!window.AppSpeechFeedback) {
        return;
    }

    window.AppSpeechFeedback.speakText('Fornecedor Salvo.', {
        screen: 'suppliers',
        type: 'success'
    });
});
</script>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
