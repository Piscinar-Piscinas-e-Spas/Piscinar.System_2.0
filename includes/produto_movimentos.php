<?php
if (!isset($pdo, $movimentoTipo, $movimentoDocumentoId)) { http_response_code(404); exit; }
// O chamador fornece $movimentoTipo e $movimentoDocumentoId.
$physicalMovements = (new \App\Services\ProdutoEstoqueService($pdo))->history($movimentoTipo, (int) $movimentoDocumentoId);
if ($physicalMovements): ?>
<div class="container my-4"><div class="card"><div class="card-body">
    <h5>Produtos movimentados no estoque</h5>
    <p class="text-muted">Composição registrada na operação. Os valores comerciais permanecem nos itens do documento.</p>
    <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Produto</th><th>Local</th><th>Entrada / saída</th><th>Saldo após operação</th></tr></thead><tbody>
        <?php foreach ($physicalMovements as $movement): ?><tr>
            <td><?= htmlspecialchars($movement['nome_snapshot'], ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= $movement['local_estoque'] === 'loja' ? 'Loja' : 'Estoque Auxiliar' ?></td>
            <td><?= number_format((float) $movement['quantidade'], 3, ',', '.') ?></td>
            <td><?= number_format((float) $movement['saldo_posterior'], 3, ',', '.') ?></td>
        </tr><?php endforeach; ?>
    </tbody></table></div>
</div></div></div>
<?php endif; ?>
