<?php

namespace App\Repositories;

use App\Support\AuditLogger;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class FinanceiroRepository
{
    private PDO $pdo;
    private AuditLogger $auditLogger;

    /** @var array<string, array<string, string>> */
    private array $sources = [
        'vendas' => [
            'table' => 'venda_parcelas',
            'id_column' => 'id_venda_parcela',
            'document_table' => 'vendas',
            'parcela_fk_column' => 'id_venda',
            'document_id_column' => 'id_venda',
            'document_date_column' => 'data_venda',
            'party_join' => 'LEFT JOIN clientes c ON c.id_cliente = d.id_cliente',
            'party_expr' => 'COALESCE(NULLIF(TRIM(c.nome_cliente), ""), CONCAT("Cliente #", LPAD(d.id_cliente, 6, "0")))',
            'type_column' => 'tipo_pagamento',
            'document_prefix' => 'Venda',
            'status_prefix' => 'receita',
            'impact_condition' => '1 = 1',
            'responsavel_custo_expr' => 'NULL',
        ],
        'servicos' => [
            'table' => 'servicos_parcelas',
            'id_column' => 'id_parcela',
            'document_table' => 'servicos_pedidos',
            'parcela_fk_column' => 'servico_id',
            'document_id_column' => 'id_servico',
            'document_date_column' => 'data_servico',
            'party_join' => 'LEFT JOIN clientes c ON c.id_cliente = d.cliente_id',
            'party_expr' => 'COALESCE(NULLIF(TRIM(c.nome_cliente), ""), CONCAT("Cliente servico #", LPAD(d.id_servico, 6, "0")))',
            'type_column' => 'tipo_pagamento',
            'document_prefix' => 'Servico',
            'status_prefix' => 'receita',
            'impact_condition' => '1 = 1',
            'responsavel_custo_expr' => 'NULL',
        ],
        'compras' => [
            'table' => 'compra_parcelas',
            'id_column' => 'id_compra_parcela',
            'document_table' => 'compra_entradas',
            'parcela_fk_column' => 'id_compra_entrada',
            'document_id_column' => 'id_compra_entrada',
            'document_date_column' => 'data_entrada',
            'party_join' => 'LEFT JOIN fornecedores f ON f.id_fornecedor = d.id_fornecedor',
            'party_expr' => 'COALESCE(NULLIF(TRIM(f.nome_fantasia), ""), NULLIF(TRIM(f.razao_social), ""), CONCAT("Fornecedor #", LPAD(d.id_fornecedor, 6, "0")))',
            'type_column' => 'tipo_pagamento_previsto',
            'document_prefix' => 'Compra',
            'status_prefix' => 'despesa',
            'impact_condition' => '1 = 1',
            'responsavel_custo_expr' => 'NULL',
        ],
        'despesas' => [
            'table' => 'despesa_parcelas',
            'id_column' => 'id_despesa_parcela',
            'document_table' => 'despesas',
            'parcela_fk_column' => 'despesa_id',
            'document_id_column' => 'id_despesa',
            'document_date_column' => 'data_despesa',
            'party_join' => 'LEFT JOIN fornecedores f ON f.id_fornecedor = d.fornecedor_id LEFT JOIN servicos_pedidos s ON s.id_servico = d.ordem_servico_id LEFT JOIN clientes c ON c.id_cliente = s.cliente_id',
            'party_expr' => 'CASE WHEN d.responsavel_custo = "cliente" THEN COALESCE(NULLIF(TRIM(c.nome_cliente), ""), NULLIF(TRIM(f.nome_fantasia), ""), NULLIF(TRIM(f.razao_social), ""), CONCAT("Cliente despesa #", LPAD(d.id_despesa, 6, "0"))) ELSE COALESCE(NULLIF(TRIM(f.nome_fantasia), ""), NULLIF(TRIM(f.razao_social), ""), CONCAT("Fornecedor #", LPAD(d.fornecedor_id, 6, "0"))) END',
            'type_column' => 'tipo_pagamento',
            'document_prefix' => 'Despesa',
            'status_prefix' => 'despesa',
            'impact_condition' => 'NOT (d.responsavel_custo = "cliente" AND p.data_pagamento IS NOT NULL)',
            'responsavel_custo_expr' => 'd.responsavel_custo',
        ],
    ];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->auditLogger = new AuditLogger($pdo);
    }

    public function getHistoricalSeriesBySource(?DateTimeImmutable $today = null): array
    {
        $timezone = new DateTimeZone('America/Sao_Paulo');
        $today = ($today ?? new DateTimeImmutable('today', $timezone))->setTimezone($timezone);
        $nextMonth = $today->modify('first day of next month')->format('Y-m-d');
        $series = [];

        foreach ($this->sources as $sourceKey => $config) {
            $sql = sprintf(
                'SELECT YEAR(p.vencimento) AS ano, MONTH(p.vencimento) AS mes, COALESCE(SUM(p.valor_parcela), 0) AS total
                 FROM %s p
                 INNER JOIN %s d ON d.%s = p.%s
                 WHERE (%s) AND p.vencimento < :next_month
                 GROUP BY YEAR(p.vencimento), MONTH(p.vencimento)
                 ORDER BY ano ASC, mes ASC',
                $config['table'],
                $config['document_table'],
                $config['document_id_column'],
                $config['parcela_fk_column'],
                $config['impact_condition']
            );

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':next_month' => $nextMonth]);
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

            $mapped = [];
            foreach ($rows as $row) {
                $year = (int) ($row['ano'] ?? 0);
                $month = (int) ($row['mes'] ?? 0);
                if ($year <= 0 || $month < 1 || $month > 12) {
                    continue;
                }

                if (!isset($mapped[$year])) {
                    $mapped[$year] = [];
                }

                $mapped[$year][$month] = (float) ($row['total'] ?? 0);
            }

            $series[$sourceKey] = $mapped;
        }

        return $series;
    }

    public function getCurrentMonthCashKpis(?DateTimeImmutable $today = null): array
    {
        $today = $today ?? new DateTimeImmutable('today');
        $month = (int) $today->format('n');
        $year = (int) $today->format('Y');
        $todaySql = $today->format('Y-m-d');

        $receitasPrevistas = $this->sumByMonthAndYear('vendas', $month, $year)
            + $this->sumByMonthAndYear('servicos', $month, $year);
        $receitasRecebidas = $this->sumByMonthAndYear('vendas', $month, $year, $todaySql)
            + $this->sumByMonthAndYear('servicos', $month, $year, $todaySql);
        $despesasPrevistas = $this->sumByMonthAndYear('compras', $month, $year)
            + $this->sumByMonthAndYear('despesas', $month, $year);
        $despesasPagas = $this->sumByMonthAndYear('compras', $month, $year, $todaySql)
            + $this->sumByMonthAndYear('despesas', $month, $year, $todaySql);

        return [
            'month' => $month,
            'year' => $year,
            'receitas_previstas' => $receitasPrevistas,
            'receitas_recebidas' => $receitasRecebidas,
            'receitas_a_receber' => max($receitasPrevistas - $receitasRecebidas, 0),
            'despesas_previstas' => $despesasPrevistas,
            'despesas_pagas' => $despesasPagas,
            'despesas_a_pagar' => max($despesasPrevistas - $despesasPagas, 0),
            'saldo_projetado' => $receitasPrevistas - $despesasPrevistas,
        ];
    }

    public function getAvailableFluxoYears(): array
    {
        $years = [];

        foreach ($this->sources as $config) {
            $sql = sprintf(
                'SELECT DISTINCT YEAR(p.vencimento) AS ano
                 FROM %s p
                 INNER JOIN %s d ON d.%s = p.%s
                 WHERE p.vencimento IS NOT NULL
                 ORDER BY ano DESC',
                $config['table'],
                $config['document_table'],
                $config['document_id_column'],
                $config['parcela_fk_column']
            );
            $stmt = $this->pdo->query($sql);
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

            foreach ($rows as $row) {
                $year = (int) ($row['ano'] ?? 0);
                if ($year > 0) {
                    $years[$year] = $year;
                }
            }
        }

        rsort($years, SORT_NUMERIC);

        return array_values($years);
    }

    public function getFluxoCaixaRows(array $filters): array
    {
        $month = max(1, min(12, (int) ($filters['mes'] ?? date('n'))));
        $year = max(2000, (int) ($filters['ano'] ?? date('Y')));
        $sourceFilter = (string) ($filters['origem'] ?? 'todas');
        $statusFilter = (string) ($filters['status'] ?? 'todas');
        $paymentTypeFilter = trim((string) ($filters['tipo_pagamento'] ?? ''));
        $dueDateFilter = trim((string) ($filters['vencimento'] ?? ''));
        $counterpartyFilter = trim((string) ($filters['contraparte'] ?? ''));

        $queries = [];
        $params = [
            ':mes' => $month,
            ':ano' => $year,
        ];

        foreach ($this->sources as $sourceKey => $config) {
            if ($sourceFilter !== 'todas' && $sourceFilter !== $sourceKey) {
                continue;
            }

            $queries[] = sprintf(
                "SELECT
                    CAST('%s' AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci AS origem,
                    CAST('%s' AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci AS categoria,
                    p.%s AS parcela_id,
                    d.%s AS documento_id,
                    p.numero_parcela,
                    p.qtd_parcelas,
                    p.vencimento,
                    p.valor_parcela,
                    p.data_pagamento,
                    CONVERT(%s USING utf8mb4) COLLATE utf8mb4_unicode_ci AS responsavel_custo,
                    CASE WHEN %s THEN 1 ELSE 0 END AS impacta_empresa,
                    CONVERT(p.%s USING utf8mb4) COLLATE utf8mb4_unicode_ci AS tipo_pagamento,
                    CONVERT(%s USING utf8mb4) COLLATE utf8mb4_unicode_ci AS contraparte,
                    CONVERT(CONCAT('%s #', LPAD(d.%s, 6, '0')) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS documento_codigo,
                    d.%s AS data_documento
                FROM %s p
                INNER JOIN %s d ON d.%s = p.%s
                %s
                WHERE MONTH(p.vencimento) = :mes
                  AND YEAR(p.vencimento) = :ano",
                $sourceKey,
                $config['status_prefix'],
                $config['id_column'],
                $config['document_id_column'],
                $config['responsavel_custo_expr'],
                $config['impact_condition'],
                $config['type_column'],
                $config['party_expr'],
                $config['document_prefix'],
                $config['document_id_column'],
                $config['document_date_column'],
                $config['table'],
                $config['document_table'],
                $config['document_id_column'],
                $config['parcela_fk_column'],
                $config['party_join']
            );
        }

        if (empty($queries)) {
            return [];
        }

        $sql = 'SELECT * FROM (' . implode(' UNION ALL ', $queries) . ') fluxo WHERE 1 = 1';

        if ($statusFilter === 'pagas') {
            $sql .= ' AND fluxo.data_pagamento IS NOT NULL';
        } elseif ($statusFilter === 'abertas') {
            $sql .= ' AND fluxo.data_pagamento IS NULL';
        }

        if ($paymentTypeFilter !== '') {
            $sql .= ' AND fluxo.tipo_pagamento = :tipo_pagamento';
            $params[':tipo_pagamento'] = $paymentTypeFilter;
        }

        if ($dueDateFilter !== '') {
            $sql .= ' AND fluxo.vencimento = :vencimento';
            $params[':vencimento'] = $dueDateFilter;
        }

        if ($counterpartyFilter !== '') {
            $sql .= ' AND fluxo.contraparte LIKE :contraparte';
            $params[':contraparte'] = '%' . $counterpartyFilter . '%';
        }

        $sql .= ' ORDER BY fluxo.vencimento ASC, fluxo.origem ASC, fluxo.documento_id ASC, fluxo.numero_parcela ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function summarizeFluxoCaixa(array $rows): array
    {
        $summary = [
            'receitas_previstas' => 0.0,
            'receitas_recebidas' => 0.0,
            'despesas_previstas' => 0.0,
            'despesas_pagas' => 0.0,
        ];

        foreach ($rows as $row) {
            $amount = (float) ($row['valor_parcela'] ?? 0);
            $isPaid = !empty($row['data_pagamento']);
            $category = (string) ($row['categoria'] ?? '');

            if ($category === 'receita') {
                $summary['receitas_previstas'] += $amount;
                if ($isPaid) {
                    $summary['receitas_recebidas'] += $amount;
                }
                continue;
            }

            if ($category === 'despesa') {
                if ((int) ($row['impacta_empresa'] ?? 1) !== 1) {
                    continue;
                }
                $summary['despesas_previstas'] += $amount;
                if ($isPaid) {
                    $summary['despesas_pagas'] += $amount;
                }
            }
        }

        $summary['receitas_a_receber'] = max($summary['receitas_previstas'] - $summary['receitas_recebidas'], 0);
        $summary['despesas_a_pagar'] = max($summary['despesas_previstas'] - $summary['despesas_pagas'], 0);
        $summary['saldo_projetado'] = $summary['receitas_previstas'] - $summary['despesas_previstas'];

        return $summary;
    }

    public function updateParcelaPayment(string $sourceKey, int $parcelaId, ?string $paymentDate): void
    {
        if (!isset($this->sources[$sourceKey])) {
            throw new \InvalidArgumentException('Origem financeira invalida.');
        }

        $config = $this->sources[$sourceKey];
        $paymentDate = $paymentDate !== null && trim($paymentDate) !== '' ? trim($paymentDate) : null;

        if ($paymentDate !== null) {
            $date = DateTimeImmutable::createFromFormat('Y-m-d', $paymentDate);
            if (!$date || $date->format('Y-m-d') !== $paymentDate) {
                throw new \InvalidArgumentException('Data de pagamento invalida.');
            }
        }

        $before = $this->fetchParcelaSnapshot($sourceKey, $parcelaId);
        if ($before === null) {
            throw new \RuntimeException('Parcela nao encontrada.');
        }

        $sql = sprintf(
            'UPDATE %s SET data_pagamento = :data_pagamento WHERE %s = :id',
            $config['table'],
            $config['id_column']
        );
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':data_pagamento', $paymentDate, $paymentDate === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':id', $parcelaId, PDO::PARAM_INT);
        $stmt->execute();

        $after = $this->fetchParcelaSnapshot($sourceKey, $parcelaId);
        if ($after !== null) {
            $this->auditLogger->logUpdate('parcela_financeira', $config['table'], $parcelaId, $before, $after);
        }
    }

    public function getSourceLabels(): array
    {
        return [
            'vendas' => 'Vendas',
            'servicos' => 'Servicos',
            'compras' => 'Compras',
            'despesas' => 'Despesas',
        ];
    }

    public function getFluxoPaymentTypes(): array
    {
        $queries = [];

        foreach ($this->sources as $config) {
            $queries[] = sprintf(
                'SELECT DISTINCT CONVERT(TRIM(%s) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS tipo_pagamento FROM %s WHERE %s IS NOT NULL AND TRIM(%s) <> ""',
                $config['type_column'],
                $config['table'],
                $config['type_column'],
                $config['type_column']
            );
        }

        if (empty($queries)) {
            return [];
        }

        $sql = 'SELECT DISTINCT tipo_pagamento FROM (' . implode(' UNION ALL ', $queries) . ') tipos ORDER BY tipo_pagamento ASC';
        $stmt = $this->pdo->query($sql);
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        return array_values(array_filter(array_map(static fn (array $row): string => (string) ($row['tipo_pagamento'] ?? ''), $rows)));
    }

    private function sumByMonthAndYear(string $sourceKey, int $month, int $year, ?string $paidUntil = null): float
    {
        $config = $this->sources[$sourceKey];
        $sql = sprintf(
            'SELECT COALESCE(SUM(p.valor_parcela), 0) AS total
             FROM %s p
             INNER JOIN %s d ON d.%s = p.%s
             WHERE MONTH(p.vencimento) = :mes
               AND YEAR(p.vencimento) = :ano
               AND %s',
            $config['table'],
            $config['document_table'],
            $config['document_id_column'],
            $config['parcela_fk_column'],
            $config['impact_condition']
        );

        if ($paidUntil !== null) {
            $sql .= ' AND p.data_pagamento IS NOT NULL AND p.data_pagamento <= :data_pagamento';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':mes', $month, PDO::PARAM_INT);
        $stmt->bindValue(':ano', $year, PDO::PARAM_INT);
        if ($paidUntil !== null) {
            $stmt->bindValue(':data_pagamento', $paidUntil, PDO::PARAM_STR);
        }
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return (float) ($row['total'] ?? 0);
    }

    private function fetchParcelaSnapshot(string $sourceKey, int $parcelaId): ?array
    {
        if (!isset($this->sources[$sourceKey])) {
            return null;
        }

        $config = $this->sources[$sourceKey];
        $sql = sprintf(
            'SELECT * FROM %s WHERE %s = :id LIMIT 1',
            $config['table'],
            $config['id_column']
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $parcelaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }
}
