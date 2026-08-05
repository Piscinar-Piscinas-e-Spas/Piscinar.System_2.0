<?php
include '../includes/db.php';
require_login();

if (!function_exists('relatorio_normalize_date')) {
    function relatorio_normalize_date(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        foreach (['d/m/Y', 'Y-m-d'] as $format) {
            $date = DateTime::createFromFormat($format, $value);
            if ($date instanceof DateTime && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return '';
    }
}

if (!function_exists('relatorio_format_date')) {
    function relatorio_format_date(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            $date = DateTime::createFromFormat($format, $value);
            if ($date instanceof DateTime && $date->format($format) === $value) {
                return $date->format('d/m/Y');
            }
        }

        return $value;
    }
}

if (!function_exists('relatorio_money')) {
    function relatorio_money($value): string
    {
        return 'R$ ' . number_format((float) $value, 2, ',', '.');
    }
}

$origensValidas = ['ambos', 'venda', 'servico'];
$origem = trim((string) ($_GET['origem'] ?? 'ambos'));
$origem = in_array($origem, $origensValidas, true) ? $origem : 'ambos';
$primeiroCarregamento = empty($_GET);
$hoje = new DateTimeImmutable('today');

$filters = [
    'data_inicial' => $primeiroCarregamento ? $hoje->modify('first day of this month')->format('Y-m-d') : relatorio_normalize_date($_GET['data_inicial'] ?? ''),
    'data_final' => $primeiroCarregamento ? $hoje->format('Y-m-d') : relatorio_normalize_date($_GET['data_final'] ?? ''),
    'produto' => trim((string) ($_GET['produto'] ?? '')),
    'origem' => $origem,
];

$repository = new \App\Repositories\RelatorioProdutosVendidosRepository($pdo);
$resumoProdutos = $repository->getResumo($filters);
$detalhes = $repository->getDetalhes($filters);

$totalQuantidade = 0.0;
$totalVendas = 0.0;
$totalServicos = 0.0;
$totalGeral = 0.0;

foreach ($resumoProdutos as $produto) {
    $totalQuantidade += (float) ($produto['quantidade_total'] ?? 0);
    $totalVendas += (float) ($produto['total_vendas'] ?? 0);
    $totalServicos += (float) ($produto['total_servicos'] ?? 0);
    $totalGeral += (float) ($produto['total_geral'] ?? 0);
}

$periodoLabel = 'Todos os periodos';
if ($filters['data_inicial'] !== '' || $filters['data_final'] !== '') {
    $periodoLabel = sprintf(
        '%s a %s',
        $filters['data_inicial'] !== '' ? relatorio_format_date($filters['data_inicial']) : 'inicio',
        $filters['data_final'] !== '' ? relatorio_format_date($filters['data_final']) : 'hoje'
    );
}

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h4 class="mb-0"><i class="fas fa-chart-column me-2"></i>Relatorio de Produtos Vendidos</h4>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                <i class="fas fa-print me-1"></i>Imprimir
            </button>
        </div>

        <div class="card-body">
            <form method="GET" class="mb-4">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label for="data_inicial" class="form-label">Data inicial</label>
                        <input type="text" id="data_inicial" name="data_inicial" class="form-control js-date-br" inputmode="numeric" maxlength="10" placeholder="dd/mm/aaaa" value="<?= htmlspecialchars(relatorio_format_date($filters['data_inicial']), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-3">
                        <label for="data_final" class="form-label">Data final</label>
                        <input type="text" id="data_final" name="data_final" class="form-control js-date-br" inputmode="numeric" maxlength="10" placeholder="dd/mm/aaaa" value="<?= htmlspecialchars(relatorio_format_date($filters['data_final']), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-3">
                        <label for="origem" class="form-label">Origem</label>
                        <select id="origem" name="origem" class="form-select">
                            <option value="ambos" <?= $filters['origem'] === 'ambos' ? 'selected' : '' ?>>Vendas e servicos</option>
                            <option value="venda" <?= $filters['origem'] === 'venda' ? 'selected' : '' ?>>Somente vendas</option>
                            <option value="servico" <?= $filters['origem'] === 'servico' ? 'selected' : '' ?>>Somente servicos</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="produto" class="form-label">Produto</label>
                        <input type="text" id="produto" name="produto" class="form-control" placeholder="Nome do produto" value="<?= htmlspecialchars($filters['produto'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-12 d-flex flex-wrap justify-content-end gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search me-1"></i>Gerar relatorio
                        </button>
                        <a href="<?= app_url('relatorios/produtos_vendidos.php'); ?>" class="btn btn-outline-secondary">Limpar</a>
                    </div>
                </div>
            </form>

            <div class="row g-2 mb-4 dashboard-kpis-compact">
                <div class="col-md-6 col-lg-3">
                    <div class="card border-0 bg-light h-100">
                        <div class="card-body p-3">
                            <small class="text-uppercase text-muted">Periodo</small>
                            <h6 class="mb-0 fw-bold"><?= htmlspecialchars($periodoLabel, ENT_QUOTES, 'UTF-8') ?></h6>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="card border-0 bg-light h-100">
                        <div class="card-body p-3">
                            <small class="text-uppercase text-muted">Produtos encontrados</small>
                            <h5 class="mb-0 fw-bold"><?= number_format(count($resumoProdutos), 0, ',', '.') ?></h5>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="card border-0 bg-light h-100">
                        <div class="card-body p-3">
                            <small class="text-uppercase text-muted">Quantidade total</small>
                            <h5 class="mb-0 fw-bold"><?= number_format($totalQuantidade, 2, ',', '.') ?></h5>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="card border-0 bg-light h-100">
                        <div class="card-body p-3">
                            <small class="text-uppercase text-muted">Valor total</small>
                            <h5 class="mb-0 fw-bold"><?= relatorio_money($totalGeral) ?></h5>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-responsive mb-4">
                <table class="table table-striped table-hover align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>Produto</th>
                            <th>Qtd. em vendas</th>
                            <th>Qtd. em servicos</th>
                            <th>Qtd. total</th>
                            <th>Total em vendas</th>
                            <th>Total em servicos</th>
                            <th>Total geral</th>
                            <th>Itens</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($resumoProdutos)): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted">Nenhum produto vendido no periodo informado.</td>
                            </tr>
                        <?php endif; ?>

                        <?php foreach ($resumoProdutos as $produto): ?>
                            <tr>
                                <td><?= htmlspecialchars((string) ($produto['produto_nome'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= number_format((float) ($produto['quantidade_vendas'] ?? 0), 2, ',', '.') ?></td>
                                <td><?= number_format((float) ($produto['quantidade_servicos'] ?? 0), 2, ',', '.') ?></td>
                                <td class="fw-semibold"><?= number_format((float) ($produto['quantidade_total'] ?? 0), 2, ',', '.') ?></td>
                                <td><?= relatorio_money($produto['total_vendas'] ?? 0) ?></td>
                                <td><?= relatorio_money($produto['total_servicos'] ?? 0) ?></td>
                                <td class="fw-semibold"><?= relatorio_money($produto['total_geral'] ?? 0) ?></td>
                                <td><?= number_format((int) ($produto['total_lancamentos'] ?? 0), 0, ',', '.') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <?php if (!empty($resumoProdutos)): ?>
                        <tfoot>
                            <tr class="table-secondary fw-semibold">
                                <td>Total</td>
                                <td colspan="2"></td>
                                <td><?= number_format($totalQuantidade, 2, ',', '.') ?></td>
                                <td><?= relatorio_money($totalVendas) ?></td>
                                <td><?= relatorio_money($totalServicos) ?></td>
                                <td><?= relatorio_money($totalGeral) ?></td>
                                <td><?= number_format(count($detalhes), 0, ',', '.') ?></td>
                            </tr>
                        </tfoot>
                    <?php endif; ?>
                </table>
            </div>

            <div class="card border-0 bg-light">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0"><i class="fas fa-list me-2"></i>Detalhamento dos lancamentos</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle mb-0 js-lista-paginada" data-page-size="20">
                            <thead class="table-dark">
                                <tr>
                                    <th>Data</th>
                                    <th>Origem</th>
                                    <th>Documento</th>
                                    <th>Cliente</th>
                                    <th>Vendedor</th>
                                    <th>Produto</th>
                                    <th>Qtd.</th>
                                    <th>Valor unit.</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($detalhes)): ?>
                                    <tr>
                                        <td colspan="9" class="text-center text-muted">Sem lancamentos para detalhar.</td>
                                    </tr>
                                <?php endif; ?>

                                <?php foreach ($detalhes as $item): ?>
                                    <?php
                                        $isVenda = ($item['origem'] ?? '') === 'venda';
                                        $documentoUrl = $isVenda
                                            ? app_url('vendas/detalhes.php?id=' . (int) $item['documento_id'])
                                            : app_url('servicos/detalhes.php?id=' . (int) $item['documento_id']);
                                    ?>
                                    <tr data-row-item>
                                        <td><?= htmlspecialchars(relatorio_format_date((string) ($item['data_documento'] ?? '')), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= $isVenda ? 'Venda' : 'Servico' ?></td>
                                        <td><a href="<?= htmlspecialchars($documentoUrl, ENT_QUOTES, 'UTF-8') ?>">#<?= str_pad((string) ((int) $item['documento_id']), 6, '0', STR_PAD_LEFT) ?></a></td>
                                        <td><?= htmlspecialchars((string) ($item['cliente_nome'] ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($item['vendedor_nome'] ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($item['produto_nome'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= number_format((float) ($item['quantidade'] ?? 0), 2, ',', '.') ?></td>
                                        <td><?= relatorio_money($item['valor_unitario'] ?? 0) ?></td>
                                        <td class="fw-semibold"><?= relatorio_money($item['total_item'] ?? 0) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if (!empty($detalhes)): ?>
                        <div class="lista-paginacao p-3" data-pagination-controls>
                            <span class="text-muted small" data-pagination-status></span>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-outline-primary btn-sm" data-action="more">Exibir mais 20</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" data-action="all">Exibir todos</button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        document.querySelectorAll('.js-date-br').forEach((input) => {
            input.addEventListener('input', () => {
                const digits = input.value.replace(/\D/g, '').slice(0, 8);
                let formatted = digits;

                if (digits.length > 4) {
                    formatted = `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
                } else if (digits.length > 2) {
                    formatted = `${digits.slice(0, 2)}/${digits.slice(2)}`;
                }

                input.value = formatted;
            });
        });

        document.querySelectorAll('.js-lista-paginada').forEach((table) => {
            const pageSize = Number.parseInt(table.getAttribute('data-page-size') || '20', 10);
            const rows = Array.from(table.querySelectorAll('tbody tr[data-row-item]'));
            const controls = table.closest('.card-body')?.querySelector('[data-pagination-controls]');
            const status = controls?.querySelector('[data-pagination-status]');
            const moreButton = controls?.querySelector('[data-action="more"]');
            const allButton = controls?.querySelector('[data-action="all"]');

            if (!rows.length || !controls || !status || !moreButton || !allButton) {
                return;
            }

            let visibleCount = Math.min(pageSize, rows.length);

            const renderRows = () => {
                rows.forEach((row, index) => {
                    row.classList.toggle('d-none', index >= visibleCount);
                });

                status.textContent = `Exibindo ${Math.min(visibleCount, rows.length)} de ${rows.length} lancamentos filtrados`;
                moreButton.classList.toggle('d-none', visibleCount >= rows.length);
                allButton.classList.toggle('d-none', visibleCount >= rows.length);
            };

            moreButton.addEventListener('click', () => {
                visibleCount = Math.min(visibleCount + pageSize, rows.length);
                renderRows();
            });

            allButton.addEventListener('click', () => {
                visibleCount = rows.length;
                renderRows();
            });

            renderRows();
        });
    })();
</script>

<?php include '../includes/footer.php'; ?>
