<?php
include '../includes/db.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
}

$controller = new \App\Controllers\ProdutoController($pdo);
$result = $controller->create($_POST, $_SERVER['REQUEST_METHOD'], $_GET['duplicar_id'] ?? null);
$produto = $result['data'];
$produtoNomeFalado = '';
$produtoFeedbackFalado = null;

if (($result['alert']['type'] ?? '') === 'success') {
    $partesProdutoNome = preg_split('/\s+/u', trim((string) ($_POST['nome'] ?? ''))) ?: [];
    $produtoNomeFalado = $partesProdutoNome[0] ?? '';
    $produtoFeedbackFalado = [
        'text' => "Produto {$produtoNomeFalado} Salvo.",
        'type' => 'success',
        'code' => 'products.create_success',
    ];
} elseif (!empty($result['alert']['voice']) && is_array($result['alert']['voice'])) {
    $produtoFeedbackFalado = [
        'text' => (string) ($result['alert']['voice']['text'] ?? $result['alert']['message'] ?? ''),
        'type' => (string) ($result['alert']['voice']['type'] ?? $result['alert']['type'] ?? 'info'),
        'code' => (string) ($result['alert']['voice']['code'] ?? 'products.feedback'),
    ];
} elseif (!empty($result['alert']['message']) && in_array(($result['alert']['type'] ?? ''), ['danger', 'warning'], true)) {
    $produtoFeedbackFalado = [
        'text' => (string) $result['alert']['message'],
        'type' => (string) ($result['alert']['type'] ?? 'warning'),
        'code' => 'products.feedback',
    ];
}

include '../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h4><i class="fas fa-plus-circle me-2"></i>Cadastrar Novo Produto</h4>
    </div>
    <div class="card-body">
        <?= \App\Views\AlertRenderer::render($result['alert']) ?>

        <form method="POST">
            <?= csrf_input() ?>
            <input type="hidden" name="produto_origem_id" value="<?= htmlspecialchars((string) ($produto['produto_origem_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <?php if (!empty($result['alert']['requires_confirmation'])): ?>
                <div class="alert alert-warning">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="confirmar_produto_similar" name="confirmar_produto_similar" value="1" required>
                        <label class="form-check-label" for="confirmar_produto_similar">
                            Confirmar cadastro similar
                        </label>
                    </div>
                </div>
            <?php endif; ?>
            <div class="row">
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label" for="produto-form-nome">Nome do Produto</label>
                        <input type="text" class="form-control" id="produto-form-nome" name="nome" value="<?= htmlspecialchars((string) ($produto['nome'] ?? '')) ?>" required>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label" for="produto-form-preco1">Pre&ccedil;o 1 (Varejo)</label>
                                <input type="number" step="0.01" class="form-control" id="produto-form-preco1" name="preco1" value="<?= htmlspecialchars((string) ($produto['preco1'] ?? '')) ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label" for="produto-form-preco2">Pre&ccedil;o 2 (Atacado)</label>
                                <input type="number" step="0.01" class="form-control" id="produto-form-preco2" name="preco2" value="<?= htmlspecialchars((string) ($produto['preco2'] ?? '')) ?>">
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="produto-form-custo">Custo</label>
                        <input type="number" step="0.0001" min="0" class="form-control" id="produto-form-custo" name="custo" value="<?= htmlspecialchars((string) ($produto['custo'] ?? '')) ?>">
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label" for="produto-form-qtd-loja">Quantidade na Loja</label>
                                <input type="number" min="0" step="0.001" class="form-control" id="produto-form-qtd-loja" name="qtdLoja" value="<?= htmlspecialchars((string) ($produto['qtdLoja'] ?? '')) ?>">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label" for="produto-form-qtd-estoque">Quantidade em Estoque</label>
                                <input type="number" min="0" step="0.001" class="form-control" id="produto-form-qtd-estoque" name="qtdEstoque" value="<?= htmlspecialchars((string) ($produto['qtdEstoque'] ?? '')) ?>">
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="produto-form-grupo">Grupo</label>
                        <input type="text" class="form-control" id="produto-form-grupo" name="grupo" value="<?= htmlspecialchars((string) ($produto['grupo'] ?? '')) ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="produto-form-subgrupo">Subgrupo</label>
                        <input type="text" class="form-control" id="produto-form-subgrupo" name="subgrupo" value="<?= htmlspecialchars((string) ($produto['subgrupo'] ?? '')) ?>">
                    </div>

                    <div class="estoque-box mt-4 mb-3">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="controle_estoque" name="controle_estoque" value="1"
                                <?= !empty($produto['controle_estoque']) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="controle_estoque">Controle de estoque</label>
                        </div>
                        <small class="text-muted d-block mb-3">Ativado por padr&atilde;o para novos produtos.</small>

                        <div id="campos-controle-estoque" class="campos-estoque <?= !empty($produto['controle_estoque']) ? '' : 'd-none' ?>">
                            <div class="mb-3">
                                <label class="form-label" for="estoque_minimo">Estoque m&iacute;nimo</label>
                                <input type="number" min="0" class="form-control" id="estoque_minimo" name="estoque_minimo"
                                    value="<?= htmlspecialchars((string) ($produto['estoque_minimo'] ?? '')) ?>"
                                    <?= !empty($produto['controle_estoque']) ? 'required' : '' ?>>
                                <small class="text-muted">Obrigat&oacute;rio quando o controle de estoque estiver ativo.</small>
                            </div>

                            <div class="mb-0">
                                <label class="form-label" for="produto-form-ponto-compra">Ponto de compra</label>
                                <input type="number" min="0" class="form-control" id="produto-form-ponto-compra" name="ponto_compra"
                                    value="<?= htmlspecialchars((string) ($produto['ponto_compra'] ?? '')) ?>">
                                <small class="text-muted">Opcional.</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label" for="produto-form-marca">Marca</label>
                <input type="text" class="form-control" id="produto-form-marca" name="marca" value="<?= htmlspecialchars((string) ($produto['marca'] ?? '')) ?>">
            </div>

            <div class="mb-3">
                <label class="form-label" for="produto-form-observacoes">Observa&ccedil;&otilde;es</label>
                <textarea class="form-control" id="produto-form-observacoes" name="observacoes" rows="3"><?= htmlspecialchars((string) ($produto['observacoes'] ?? '')) ?></textarea>
            </div>

            <?php include __DIR__ . '/_composicao.php'; ?>

            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                <a href="<?php echo app_url('produtos/listar.php'); ?>" class="btn btn-secondary me-md-2">
                    <i class="fas fa-arrow-left me-1"></i> Voltar
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-1"></i> Salvar
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const controleEstoque = document.getElementById('controle_estoque');
        const camposControleEstoque = document.getElementById('campos-controle-estoque');
        const estoqueMinimo = document.getElementById('estoque_minimo');

        function alternarCamposControle() {
            const ativo = controleEstoque.checked;
            camposControleEstoque.classList.toggle('d-none', !ativo);
            estoqueMinimo.required = ativo;

            if (!ativo) {
                estoqueMinimo.value = '';
            }
        }

        controleEstoque.addEventListener('change', alternarCamposControle);
        alternarCamposControle();
    });
</script>

<?php if (!empty($produtoFeedbackFalado['text'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (!window.AppSpeechFeedback) {
        return;
    }

    const produtoFeedback = <?= json_encode([
        'screen' => 'products',
        'type' => (string) $produtoFeedbackFalado['type'],
        'text' => (string) $produtoFeedbackFalado['text'],
        'code' => (string) $produtoFeedbackFalado['code'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

    if (produtoFeedback.type === 'success') {
        window.AppSpeechFeedback.speakText(produtoFeedback.text, {
            screen: produtoFeedback.screen,
            type: produtoFeedback.type
        });
        return;
    }

    window.AppSpeechFeedback.speakFeedback({
        screen: produtoFeedback.screen,
        type: produtoFeedback.type,
        text: produtoFeedback.text
    });
});
</script>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
