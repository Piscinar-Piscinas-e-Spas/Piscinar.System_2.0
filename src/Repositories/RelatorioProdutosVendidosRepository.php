<?php

namespace App\Repositories;

use PDO;

class RelatorioProdutosVendidosRepository
{
    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getResumo(array $filters = []): array
    {
        [$unionSql, $params] = $this->buildMovimentosSql($filters);

        if ($unionSql === '') {
            return [];
        }

        $sql = "SELECT
                produto_id,
                produto_nome,
                SUM(CASE WHEN origem = 'venda' THEN quantidade ELSE 0 END) AS quantidade_vendas,
                SUM(CASE WHEN origem = 'servico' THEN quantidade ELSE 0 END) AS quantidade_servicos,
                SUM(quantidade) AS quantidade_total,
                SUM(CASE WHEN origem = 'venda' THEN total_item ELSE 0 END) AS total_vendas,
                SUM(CASE WHEN origem = 'servico' THEN total_item ELSE 0 END) AS total_servicos,
                SUM(total_item) AS total_geral,
                COUNT(*) AS total_lancamentos
            FROM ({$unionSql}) movimentos
            GROUP BY produto_id, produto_nome
            ORDER BY produto_nome ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDetalhes(array $filters = []): array
    {
        [$unionSql, $params] = $this->buildMovimentosSql($filters);

        if ($unionSql === '') {
            return [];
        }

        $sql = "SELECT *
            FROM ({$unionSql}) movimentos
            ORDER BY data_documento DESC, origem ASC, documento_id DESC, produto_nome ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function buildMovimentosSql(array $filters): array
    {
        $origem = (string) ($filters['origem'] ?? 'ambos');
        $includeVendas = $origem === 'ambos' || $origem === 'venda';
        $includeServicos = $origem === 'ambos' || $origem === 'servico';

        $parts = [];
        $params = [];

        if ($includeVendas) {
            [$where, $whereParams] = $this->buildWhereClause($filters, 'v.data_venda', 'p.nome', 'venda');
            $params += $whereParams;
            $parts[] = "SELECT
                    CONVERT('venda' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS origem,
                    v.id_venda AS documento_id,
                    v.data_venda AS data_documento,
                    CONVERT(c.nome_cliente USING utf8mb4) COLLATE utf8mb4_unicode_ci AS cliente_nome,
                    CONVERT(v.vendedor_nome USING utf8mb4) COLLATE utf8mb4_unicode_ci AS vendedor_nome,
                    vi.id_produto AS produto_id,
                    CONVERT(COALESCE(p.nome, CONCAT('Produto #', vi.id_produto)) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS produto_nome,
                    vi.quantidade,
                    vi.valor_unitario,
                    vi.desconto_valor,
                    vi.frete_valor,
                    vi.total_item
                FROM venda_itens vi
                INNER JOIN vendas v ON v.id_venda = vi.id_venda
                LEFT JOIN produtos p ON p.id = vi.id_produto
                LEFT JOIN clientes c ON c.id_cliente = v.id_cliente
                {$where}";
        }

        if ($includeServicos) {
            [$where, $whereParams] = $this->buildWhereClause($filters, 's.data_servico', 'COALESCE(p.nome, si.descricao)', 'servico');
            $params += $whereParams;
            $parts[] = "SELECT
                    CONVERT('servico' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS origem,
                    s.id_servico AS documento_id,
                    s.data_servico AS data_documento,
                    CONVERT(c.nome_cliente USING utf8mb4) COLLATE utf8mb4_unicode_ci AS cliente_nome,
                    CONVERT(s.vendedor_nome USING utf8mb4) COLLATE utf8mb4_unicode_ci AS vendedor_nome,
                    si.produto_id AS produto_id,
                    CONVERT(COALESCE(p.nome, si.descricao, CONCAT('Produto #', si.produto_id)) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS produto_nome,
                    si.quantidade,
                    si.valor_unitario,
                    si.desconto_valor,
                    si.frete_valor,
                    si.total_item
                FROM servicos_itens si
                INNER JOIN servicos_pedidos s ON s.id_servico = si.servico_id
                LEFT JOIN produtos p ON p.id = si.produto_id
                LEFT JOIN clientes c ON c.id_cliente = s.cliente_id
                {$where}";
        }

        return [implode(' UNION ALL ', $parts), $params];
    }

    private function buildWhereClause(array $filters, string $dateColumn, string $productColumn, string $prefix): array
    {
        $conditions = [];
        $params = [];

        if ($prefix === 'servico') {
            $conditions[] = 'si.tipo_item = "produto"';
        }

        if (!empty($filters['data_inicial'])) {
            $param = ':' . $prefix . '_data_inicial';
            $conditions[] = "{$dateColumn} >= {$param}";
            $params[$param] = $filters['data_inicial'];
        }

        if (!empty($filters['data_final'])) {
            $param = ':' . $prefix . '_data_final';
            $conditions[] = "{$dateColumn} <= {$param}";
            $params[$param] = $filters['data_final'];
        }

        if (!empty($filters['produto'])) {
            $param = ':' . $prefix . '_produto';
            $conditions[] = "{$productColumn} LIKE {$param}";
            $params[$param] = '%' . $filters['produto'] . '%';
        }

        if (empty($conditions)) {
            return ['', $params];
        }

        return ['WHERE ' . implode(' AND ', $conditions), $params];
    }
}
