<?php
if (!isset($pdo, $produto)) { http_response_code(404); exit; }
$compositionService = new \App\Services\ProdutoComposicaoService($pdo);
$compositionProductId = (int) ($id ?? 0);
$compositionOptions = $pdo->query('SELECT id, nome, tipo_produto FROM produtos ORDER BY nome')->fetchAll(PDO::FETCH_ASSOC);
$compositionParts = $produto['componentes'] ?? [];
$compositionParents = $compositionProductId > 0 ? $compositionService->parents($compositionProductId) : [];
$compositionEscape = static function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
?>
<fieldset class="border rounded p-3 mb-3" id="produto-composicao">
    <input type="hidden" name="versao_produto" value="<?= $compositionEscape($produto['versao_produto'] ?? '') ?>">
    <legend class="float-none w-auto px-2 fs-5">Tipo e composição do produto</legend>
    <label for="tipo-produto" class="form-label">Tipo de produto</label>
    <select id="tipo-produto" name="tipo_produto" class="form-select mb-2">
        <?php foreach (['simples' => 'Produto simples', 'kit' => 'Kit de produtos — sem estoque próprio', 'composto' => 'Produto composto — unidade montada com estoque próprio'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($produto['tipo_produto'] ?? 'simples') === $value ? 'selected' : '' ?>><?= $compositionEscape($label) ?></option>
        <?php endforeach; ?>
    </select>
    <p class="text-muted" id="composicao-explicacao"></p>
    <div id="composicao-editor">
        <label for="componente-busca" class="form-label">Buscar componente</label>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <input id="componente-busca" type="search" class="form-control" placeholder="Filtrar pelo nome ou código" style="max-width: 280px">
            <select id="componente-selecao" class="form-select flex-grow-1" aria-label="Produto componente" style="max-width: 550px">
                <option value="">Selecione um produto</option>
                <?php foreach ($compositionOptions as $option): if ((int) $option['id'] === $compositionProductId) { continue; } ?>
                    <option value="<?= (int) $option['id'] ?>"><?= $compositionEscape('#' . $option['id'] . ' — ' . $option['nome']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" id="componente-adicionar" class="btn btn-outline-primary">Adicionar componente</button>
        </div>
        <p id="composicao-erro" class="text-danger" role="alert"></p>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead><tr><th>Componente</th><th>Quantidade por unidade</th><th>Ação</th></tr></thead>
                <tbody id="composicao-linhas">
                    <?php foreach ($compositionParts as $index => $part): ?>
                        <?php $componentId = (int) ($part['componente_id'] ?? 0); $componentName = $part['nome'] ?? ('Produto #' . $componentId);
                        foreach ($compositionOptions as $option) { if ((int) $option['id'] === $componentId) { $componentName = $option['nome']; break; } } ?>
                        <tr data-componente-id="<?= $componentId ?>">
                            <td><?= $compositionEscape($componentName) ?><input type="hidden" name="componentes[<?= (int) $index ?>][componente_id]" value="<?= $componentId ?>"></td>
                            <td><input aria-label="Quantidade de <?= $compositionEscape($componentName) ?>" class="form-control" type="number" min="0.001" max="999999999" step="0.001" required name="componentes[<?= (int) $index ?>][quantidade]" value="<?= $compositionEscape($part['quantidade'] ?? 1) ?>"></td>
                            <td><button type="button" class="btn btn-outline-danger btn-sm" data-remover-componente>Remover</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <small class="text-muted">Cadastre as peças como produtos antes de vinculá-las. Cada peça pode participar de vários conjuntos.</small>
    </div>
    <?php if ($compositionProductId > 0 && ($produto['tipo_produto'] ?? '') === 'composto'): ?>
        <p class="mt-3 mb-0"><a class="btn btn-outline-primary" href="<?= app_url('produtos/montagem.php?id=' . $compositionProductId) ?>">Montar / Desmontar e consultar histórico</a></p>
    <?php endif; ?>
    <?php if ($compositionParents): ?>
        <h5 class="mt-3">Faz parte de</h5>
        <ul class="mb-0">
            <?php foreach ($compositionParents as $parent): ?>
                <li><a href="<?= app_url('produtos/editar.php?id=' . (int) $parent['id']) ?>"><?= $compositionEscape($parent['nome']) ?></a>
                    — <?= $parent['tipo_produto'] === 'kit' ? 'Kit' : 'Produto composto' ?>, <?= $compositionEscape($parent['quantidade']) ?> por unidade</li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</fieldset>
<script src="<?= app_url('assets/js/produto_composicao.js') ?>"></script>
