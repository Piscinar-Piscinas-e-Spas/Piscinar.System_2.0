<?php
include '../includes/db.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
}

$controller = new \App\Controllers\ClienteController($pdo);
$result = $controller->create($_POST, $_SERVER['REQUEST_METHOD']);
$cliente = $result['data'];
$clienteNomeFalado = '';

if (($result['alert']['type'] ?? '') === 'success') {
    $partesClienteNome = preg_split('/\s+/u', trim((string) ($_POST['nome_cliente'] ?? ''))) ?: [];
    $clienteNomeFalado = $partesClienteNome[0] ?? '';
}

include '../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h4><i class="fas fa-user-plus me-2"></i>Cadastrar Novo Cliente</h4>
    </div>
    <div class="card-body">
        <?= \App\Views\AlertRenderer::render($result['alert']) ?>

        <form method="POST">
            <?= csrf_input() ?>
            <div class="row">
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label" for="cliente-form-nome">Nome do Cliente</label>
                        <input type="text" class="form-control" id="cliente-form-nome" name="nome_cliente" value="<?= htmlspecialchars((string) ($cliente['nome_cliente'] ?? '')) ?>" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label" for="cliente-form-telefone">Contato (Fone)</label>
                        <input type="text" class="form-control" id="cliente-form-telefone" name="telefone_contato" value="<?= htmlspecialchars((string) ($cliente['telefone_contato'] ?? '')) ?>" required>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label" for="cliente-form-cpf-cnpj">CPF/CNPJ (opcional)</label>
                        <input type="text" class="form-control" id="cliente-form-cpf-cnpj" name="cpf_cnpj" value="<?= htmlspecialchars((string) ($cliente['cpf_cnpj'] ?? '')) ?>" maxlength="18" inputmode="numeric" placeholder="000.000.000-00 ou 00.000.000/0000-00">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label" for="cliente-form-email">Contato (E-mail) (opcional)</label>
                        <input type="email" class="form-control" id="cliente-form-email" name="email_contato" value="<?= htmlspecialchars((string) ($cliente['email_contato'] ?? '')) ?>">
                    </div>
                </div>
            </div>

            <div class="row align-items-start">
                <div class="col-md-3">
                    <div class="mb-3 cep-lookup" data-cep-lookup data-cep-target="#cliente-form-endereco">
                        <label class="form-label" for="cliente-form-cep">CEP</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="cliente-form-cep" inputmode="numeric" maxlength="9" data-cep-input>
                            <button type="button" class="btn btn-outline-secondary" data-cep-button aria-label="Buscar CEP">
                                <i class="fas fa-search" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="d-none" data-cep-feedback></div>
                    </div>
                </div>
                <div class="col-md-9">
                    <div class="mb-3">
                        <label class="form-label" for="cliente-form-endereco">Endereço</label>
                        <textarea class="form-control" id="cliente-form-endereco" name="endereco" rows="3"><?= htmlspecialchars((string) ($cliente['endereco'] ?? '')) ?></textarea>
                    </div>
                </div>
            </div>

            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                <a href="<?= app_url('clientes/listar.php'); ?>" class="btn btn-secondary me-md-2">
                    <i class="fas fa-arrow-left me-1"></i> Voltar
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-1"></i> Salvar
                </button>
            </div>
        </form>
    </div>
</div>

<script src="<?= app_url('assets/js/br_input_masks.js?v=telefone-mask-3'); ?>"></script>
<script src="<?= app_url('assets/js/clientes_form.js'); ?>"></script>
<script src="<?= app_url('assets/js/cep_lookup.js?v=endereco-com-cep-1'); ?>"></script>
<?php if ($clienteNomeFalado !== ''): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (!window.AppSpeechFeedback) {
        return;
    }

    window.AppSpeechFeedback.speakText('<?= htmlspecialchars("Cliente {$clienteNomeFalado} Salvo.", ENT_QUOTES, 'UTF-8') ?>', {
        screen: 'customers',
        type: 'success'
    });
});
</script>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
