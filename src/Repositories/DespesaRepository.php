<?php

namespace App\Repositories;

use App\Support\AuditLogger;
use PDO;
use Throwable;

class DespesaRepository
{
    private PDO $pdo;
    private AuditLogger $auditLogger;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->auditLogger = new AuditLogger($pdo);
    }

    public function create(array $despesa, array $itens, array $parcelas): int
    {
        $startedTransaction = !$this->pdo->inTransaction();

        try {
            if ($startedTransaction) {
                $this->pdo->beginTransaction();
            }

            $stmt = $this->pdo->prepare('INSERT INTO despesas (
                fornecedor_id, ordem_servico_id, tipo_documento, numero_documento,
                data_emissao, data_despesa, condicao_pagamento, subtotal, frete, desconto, acrescimo,
                outras_despesas, valor_total, observacoes, responsavel_custo, reembolso_funcionario,
                reembolso_funcionario_nome, status, comprador_id, comprador_nome, criado_por, alterado_por, created_at, updated_at
            ) VALUES (
                :fornecedor_id, :ordem_servico_id, :tipo_documento, :numero_documento,
                :data_emissao, :data_despesa, :condicao_pagamento, :subtotal, :frete, :desconto, :acrescimo,
                :outras_despesas, :valor_total, :observacoes, :responsavel_custo, :reembolso_funcionario,
                :reembolso_funcionario_nome, :status, :comprador_id, :comprador_nome, :criado_por, :alterado_por, NOW(), NOW()
            )');
            $stmt->execute($despesa);
            $despesaId = (int) $this->pdo->lastInsertId();

            $this->insertItens($despesaId, $itens);
            $this->insertParcelas($despesaId, $parcelas);

            $this->auditLogger->logCreate('despesa', 'despesas', $despesaId, [
                'despesa' => $despesa,
                'itens' => $itens,
                'parcelas' => $parcelas,
            ]);

            if ($startedTransaction) {
                $this->pdo->commit();
            }

            return $despesaId;
        } catch (Throwable $e) {
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function update(int $despesaId, array $despesa, array $itens, array $parcelas): bool
    {
        $before = $this->findCompleteById($despesaId);
        if (!$before) {
            return false;
        }

        if ($this->hasProtectedParcelas($despesaId)) {
            throw new \RuntimeException('Nao e possivel editar uma despesa com parcela paga ou baixada.');
        }

        $startedTransaction = !$this->pdo->inTransaction();

        try {
            if ($startedTransaction) {
                $this->pdo->beginTransaction();
            }

            $despesa['id_despesa'] = $despesaId;
            $stmt = $this->pdo->prepare('UPDATE despesas SET
                fornecedor_id = :fornecedor_id,
                ordem_servico_id = :ordem_servico_id,
                tipo_documento = :tipo_documento,
                numero_documento = :numero_documento,
                data_emissao = :data_emissao,
                data_despesa = :data_despesa,
                condicao_pagamento = :condicao_pagamento,
                subtotal = :subtotal,
                frete = :frete,
                desconto = :desconto,
                acrescimo = :acrescimo,
                outras_despesas = :outras_despesas,
                valor_total = :valor_total,
                observacoes = :observacoes,
                responsavel_custo = :responsavel_custo,
                reembolso_funcionario = :reembolso_funcionario,
                reembolso_funcionario_nome = :reembolso_funcionario_nome,
                status = :status,
                comprador_id = :comprador_id,
                comprador_nome = :comprador_nome,
                criado_por = :criado_por,
                alterado_por = :alterado_por,
                updated_at = NOW()
            WHERE id_despesa = :id_despesa');
            $stmt->execute($despesa);

            $this->pdo->prepare('DELETE FROM despesa_itens WHERE despesa_id = :id')->execute([':id' => $despesaId]);
            $this->pdo->prepare('DELETE FROM despesa_parcelas WHERE despesa_id = :id')->execute([':id' => $despesaId]);
            $this->insertItens($despesaId, $itens);
            $this->insertParcelas($despesaId, $parcelas);

            $after = $this->findCompleteById($despesaId) ?: [];
            $this->auditLogger->logUpdate('despesa', 'despesas', $despesaId, $before['despesa'] ?? [], $after['despesa'] ?? []);

            if ($startedTransaction) {
                $this->pdo->commit();
            }

            return true;
        } catch (Throwable $e) {
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function list(array $filters = [], int $page = 1, int $perPage = 15): array
    {
        [$where, $params] = $this->buildWhere($filters);
        $offset = max(0, ($page - 1) * $perPage);

        $count = $this->pdo->prepare('SELECT COUNT(*) FROM despesas d LEFT JOIN fornecedores f ON f.id_fornecedor = d.fornecedor_id LEFT JOIN usuarios u ON u.id_usuario = d.criado_por ' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $sql = 'SELECT
                d.id_despesa, d.data_despesa, d.numero_documento, d.observacoes, d.ordem_servico_id,
                d.valor_total, d.status, d.criado_por, d.condicao_pagamento, d.responsavel_custo,
                d.reembolso_funcionario, d.reembolso_funcionario_nome,
                f.razao_social, f.nome_fantasia, f.nome_fornecedor,
                COALESCE(NULLIF(TRIM(d.comprador_nome), ""), u.nome_exibicao) AS usuario_nome,
                COALESCE(MIN(CASE WHEN dp.data_pagamento IS NULL THEN "aberto" ELSE "pago" END), "sem_parcelas") AS status_financeiro
            FROM despesas d
            LEFT JOIN fornecedores f ON f.id_fornecedor = d.fornecedor_id
            LEFT JOIN usuarios u ON u.id_usuario = d.criado_por
            LEFT JOIN despesa_parcelas dp ON dp.despesa_id = d.id_despesa
            ' . $where . '
            GROUP BY d.id_despesa
            ORDER BY d.data_despesa DESC, d.id_despesa DESC
            LIMIT :limit OFFSET :offset';

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => max(1, (int) ceil($total / max($perPage, 1))),
        ];
    }

    public function findCompleteById(int $despesaId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT
                d.*,
                f.razao_social, f.nome_fantasia, f.nome_fornecedor, f.documento, f.telefone, f.email,
                COALESCE(NULLIF(TRIM(d.comprador_nome), ""), u.nome_exibicao) AS usuario_nome,
                s.data_servico, s.total_geral AS ordem_total, s.cliente_id,
                c.nome_cliente
            FROM despesas d
            LEFT JOIN fornecedores f ON f.id_fornecedor = d.fornecedor_id
            LEFT JOIN usuarios u ON u.id_usuario = d.criado_por
            LEFT JOIN servicos_pedidos s ON s.id_servico = d.ordem_servico_id
            LEFT JOIN clientes c ON c.id_cliente = s.cliente_id
            WHERE d.id_despesa = :id
            LIMIT 1');
        $stmt->execute([':id' => $despesaId]);
        $despesa = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$despesa) {
            return null;
        }

        $itens = $this->pdo->prepare('SELECT di.*, p.nome AS produto_nome FROM despesa_itens di LEFT JOIN produtos p ON p.id = di.produto_id WHERE di.despesa_id = :id ORDER BY di.ordem ASC, di.id_despesa_item ASC');
        $itens->execute([':id' => $despesaId]);

        $parcelas = $this->pdo->prepare('SELECT * FROM despesa_parcelas WHERE despesa_id = :id ORDER BY numero_parcela ASC, id_despesa_parcela ASC');
        $parcelas->execute([':id' => $despesaId]);

        return [
            'despesa' => $despesa,
            'itens' => $itens->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'parcelas' => $parcelas->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ];
    }

    public function listOrdensServico(string $term = '', int $limit = 50): array
    {
        $sql = 'SELECT s.id_servico, s.data_servico, s.total_geral, c.nome_cliente
            FROM servicos_pedidos s
            LEFT JOIN clientes c ON c.id_cliente = s.cliente_id';
        $params = [];
        if ($term !== '') {
            $sql .= ' WHERE CAST(s.id_servico AS CHAR) LIKE :term OR c.nome_cliente LIKE :term';
            $params[':term'] = '%' . $term . '%';
        }
        $sql .= ' ORDER BY s.id_servico DESC LIMIT ' . (int) $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function ordemServicoExists(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT id_servico FROM servicos_pedidos WHERE id_servico = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    private function insertItens(int $despesaId, array $itens): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO despesa_itens (
            despesa_id, tipo_item, produto_id, descricao, quantidade, valor_unitario, desconto, subtotal, ordem, created_at, updated_at
        ) VALUES (
            :despesa_id, :tipo_item, :produto_id, :descricao, :quantidade, :valor_unitario, :desconto, :subtotal, :ordem, NOW(), NOW()
        )');

        foreach ($itens as $index => $item) {
            $stmt->execute([
                ':despesa_id' => $despesaId,
                ':tipo_item' => $item['tipo_item'],
                ':produto_id' => $item['produto_id'],
                ':descricao' => $item['descricao'],
                ':quantidade' => $item['quantidade'],
                ':valor_unitario' => $item['valor_unitario'],
                ':desconto' => $item['desconto'],
                ':subtotal' => $item['subtotal'],
                ':ordem' => $item['ordem'] ?? ($index + 1),
            ]);
        }
    }

    private function insertParcelas(int $despesaId, array $parcelas): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO despesa_parcelas (
            despesa_id, numero_parcela, vencimento, valor_parcela, tipo_pagamento, conta_financeira,
            centro_custo, categoria_financeira, qtd_parcelas, total_parcelas, created_at, updated_at
        ) VALUES (
            :despesa_id, :numero_parcela, :vencimento, :valor_parcela, :tipo_pagamento, :conta_financeira,
            :centro_custo, :categoria_financeira, :qtd_parcelas, :total_parcelas, NOW(), NOW()
        )');

        foreach ($parcelas as $parcela) {
            $stmt->execute([
                ':despesa_id' => $despesaId,
                ':numero_parcela' => $parcela['numero_parcela'],
                ':vencimento' => $parcela['vencimento'],
                ':valor_parcela' => $parcela['valor'],
                ':tipo_pagamento' => $parcela['tipo_pagamento'],
                ':conta_financeira' => $parcela['conta_financeira'],
                ':centro_custo' => $parcela['centro_custo'],
                ':categoria_financeira' => $parcela['categoria_financeira'],
                ':qtd_parcelas' => $parcela['qtd_parcelas'],
                ':total_parcelas' => $parcela['total_parcelas'],
            ]);
        }
    }

    private function hasProtectedParcelas(int $despesaId): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM despesa_parcelas WHERE despesa_id = :id AND data_pagamento IS NOT NULL');
        $stmt->execute([':id' => $despesaId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function buildWhere(array $filters): array
    {
        $conditions = [];
        $params = [];

        if (!empty($filters['data_inicial'])) {
            $conditions[] = 'd.data_despesa >= :data_inicial';
            $params[':data_inicial'] = $filters['data_inicial'];
        }
        if (!empty($filters['data_final'])) {
            $conditions[] = 'd.data_despesa <= :data_final';
            $params[':data_final'] = $filters['data_final'];
        }
        if (!empty($filters['fornecedor'])) {
            $conditions[] = '(f.nome_fantasia LIKE :fornecedor OR f.razao_social LIKE :fornecedor OR f.nome_fornecedor LIKE :fornecedor)';
            $params[':fornecedor'] = '%' . $filters['fornecedor'] . '%';
        }
        if (!empty($filters['numero_documento'])) {
            $conditions[] = 'd.numero_documento LIKE :numero_documento';
            $params[':numero_documento'] = '%' . $filters['numero_documento'] . '%';
        }
        if (!empty($filters['descricao'])) {
            $conditions[] = 'EXISTS (SELECT 1 FROM despesa_itens di WHERE di.despesa_id = d.id_despesa AND di.descricao LIKE :descricao)';
            $params[':descricao'] = '%' . $filters['descricao'] . '%';
        }
        if (!empty($filters['ordem_servico'])) {
            $conditions[] = 'd.ordem_servico_id = :ordem_servico';
            $params[':ordem_servico'] = (int) $filters['ordem_servico'];
        }
        if (!empty($filters['sem_ordem'])) {
            $conditions[] = 'd.ordem_servico_id IS NULL';
        }
        if (!empty($filters['status_financeiro'])) {
            if ($filters['status_financeiro'] === 'aberto') {
                $conditions[] = 'EXISTS (SELECT 1 FROM despesa_parcelas dp_status WHERE dp_status.despesa_id = d.id_despesa AND dp_status.data_pagamento IS NULL)';
            } elseif ($filters['status_financeiro'] === 'pago') {
                $conditions[] = 'NOT EXISTS (SELECT 1 FROM despesa_parcelas dp_status WHERE dp_status.despesa_id = d.id_despesa AND dp_status.data_pagamento IS NULL)';
            }
        }
        if (($filters['valor_minimo'] ?? '') !== '' && is_numeric((string) $filters['valor_minimo'])) {
            $conditions[] = 'd.valor_total >= :valor_minimo';
            $params[':valor_minimo'] = (float) $filters['valor_minimo'];
        }
        if (($filters['valor_maximo'] ?? '') !== '' && is_numeric((string) $filters['valor_maximo'])) {
            $conditions[] = 'd.valor_total <= :valor_maximo';
            $params[':valor_maximo'] = (float) $filters['valor_maximo'];
        }
        if (!empty($filters['usuario_responsavel'])) {
            $conditions[] = '(d.comprador_nome LIKE :usuario_responsavel OR u.nome_exibicao LIKE :usuario_responsavel)';
            $params[':usuario_responsavel'] = '%' . $filters['usuario_responsavel'] . '%';
        }

        return [$conditions ? ' WHERE ' . implode(' AND ', $conditions) : '', $params];
    }

    public function delete(int $despesaId): bool
    {
        $snapshot = $this->findCompleteById($despesaId);
        if (!$snapshot) {
            return false;
        }

        if ($this->hasProtectedParcelas($despesaId)) {
            throw new \RuntimeException('Nao e possivel remover uma despesa com parcela paga ou baixada.');
        }

        $startedTransaction = !$this->pdo->inTransaction();
        try {
            if ($startedTransaction) {
                $this->pdo->beginTransaction();
            }

            $stmt = $this->pdo->prepare('DELETE FROM despesas WHERE id_despesa = :id');
            $stmt->execute([':id' => $despesaId]);
            $deleted = $stmt->rowCount() > 0;

            if ($deleted) {
                $this->auditLogger->logDelete('despesa', 'despesas', $despesaId, $snapshot);
            }

            if ($startedTransaction) {
                $this->pdo->commit();
            }

            return $deleted;
        } catch (Throwable $e) {
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
