<?php

namespace App\Repositories;

use App\Support\AuditLogger;
use PDO;
use Throwable;

class ProdutoRepository
{
    private $pdo;
    private $auditLogger;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->auditLogger = new AuditLogger($pdo);
    }

    public function search(array $filters, $limit = 50)
    {
        $where = [];
        $params = [];

        if (!empty($filters['grupo'])) {
            $where[] = 'grupo LIKE :grupo';
            $params[':grupo'] = '%' . $filters['grupo'] . '%';
        }

        if (!empty($filters['subgrupo'])) {
            $where[] = 'subgrupo LIKE :subgrupo';
            $params[':subgrupo'] = '%' . $filters['subgrupo'] . '%';
        }

        if (!empty($filters['nome'])) {
            $where[] = 'nome LIKE :nome';
            $params[':nome'] = '%' . $filters['nome'] . '%';
        }

        $sql = 'SELECT id, nome, tipo_produto, custo, preco1, preco2, grupo, subgrupo, marca, qtdLoja, qtdEstoque,
                       COALESCE(controle_estoque, 0) AS controle_estoque,
                       estoque_minimo,
                       (COALESCE(qtdLoja, 0) + COALESCE(qtdEstoque, 0)) AS estoque_total
                FROM produtos';

        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY
                  CASE WHEN grupo IS NOT NULL THEN 0 ELSE 1 END,
                  CASE WHEN subgrupo IS NOT NULL THEN 0 ELSE 1 END,
                  nome
                  LIMIT ' . (int) $limit;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listDistinctGroups()
    {
        $stmt = $this->pdo->query('SELECT DISTINCT grupo FROM produtos WHERE grupo IS NOT NULL ORDER BY grupo');
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function listDistinctSubgroupsByGroup($group)
    {
        $stmt = $this->pdo->prepare('SELECT DISTINCT subgrupo FROM produtos WHERE grupo = :grupo AND subgrupo IS NOT NULL ORDER BY subgrupo');
        $stmt->execute([':grupo' => $group]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function listForSales($limit = 500)
    {
        $stmt = $this->pdo->query('SELECT id, nome, tipo_produto, preco1 FROM produtos WHERE COALESCE(preco1, 0) > 0 ORDER BY nome LIMIT ' . (int) $limit);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById($id)
    {
        $stmt = $this->pdo->prepare('SELECT * FROM produtos WHERE id = :id LIMIT 1' . ($this->pdo->inTransaction() ? ' FOR UPDATE' : ''));
        $stmt->execute([':id' => $id]);
        $produto = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($produto) {
            $produto['componentes'] = (new \App\Services\ProdutoComposicaoService($this->pdo))->components((int) $id);
            $produto['versao_produto'] = hash('sha256', json_encode($produto));
        }
        return $produto ?: null;
    }

    public function exists($id)
    {
        $stmt = $this->pdo->prepare('SELECT id FROM produtos WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);

        return (bool) $stmt->fetchColumn();
    }

    public function listNameCandidates()
    {
        $stmt = $this->pdo->query('SELECT id, nome, marca FROM produtos ORDER BY nome');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(array $produto)
    {
        unset($produto['versao_produto']);
        $produto['tipo_produto'] = $produto['tipo_produto'] ?? 'simples';
        $startedTransaction = !$this->pdo->inTransaction();

        try {
            if ($startedTransaction) {
                $this->pdo->beginTransaction();
            }

            $composition = new \App\Services\ProdutoComposicaoService($this->pdo);
            $composition->lock();
            $parts = $produto['componentes'] ?? [];
            unset($produto['componentes']);
            $stmt = $this->pdo->prepare('INSERT INTO produtos (
                    nome, tipo_produto, custo, preco1, preco2, qtdLoja, qtdEstoque,
                    controle_estoque, estoque_minimo, ponto_compra,
                    grupo, subgrupo, marca, observacoes, created_at
                ) VALUES (
                    :nome, :tipo_produto, :custo, :preco1, :preco2, :qtdLoja, :qtdEstoque,
                    :controle_estoque, :estoque_minimo, :ponto_compra,
                    :grupo, :subgrupo, :marca, :observacoes, NOW()
                )');

            $stmt->execute($produto);

            $produtoId = (int) $this->pdo->lastInsertId();
            $composition->validateAndSave($produtoId, $produto, $parts, null);
            $produto['componentes'] = $parts;
            $this->auditLogger->logCreate('produto', 'produtos', $produtoId, $produto);

            if ($startedTransaction) {
                $this->pdo->commit();
            }

            return $produtoId;
        } catch (Throwable $e) {
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    public function update($id, array $produto)
    {
        $before = $this->findById($id);
        if ($before === null) {
            return false;
        }

        $startedTransaction = !$this->pdo->inTransaction();

        try {
            if ($startedTransaction) {
                $this->pdo->beginTransaction();
            }

            $composition = new \App\Services\ProdutoComposicaoService($this->pdo);
            $composition->lock();
            $before = $this->findById($id);
            if (!$before) { throw new \App\Services\DocumentStockException('Produto não encontrado.'); }
            $version = (string) ($produto['versao_produto'] ?? '');
            unset($produto['versao_produto']);
            if ($version === '' || !hash_equals($before['versao_produto'], $version)) {
                throw new \App\Services\DocumentStockException('O produto ou seu estoque mudou desde a abertura do cadastro. Reabra a edição antes de salvar.');
            }
            $parts = $produto['componentes'] ?? [];
            unset($produto['componentes']);
            $composition->validateAndSave((int) $id, $produto, $parts, $before);
            $produto['id'] = $id;

            $stmt = $this->pdo->prepare('UPDATE produtos SET
                    nome = :nome,
                    tipo_produto = :tipo_produto,
                    custo = :custo,
                    preco1 = :preco1,
                    preco2 = :preco2,
                    qtdLoja = :qtdLoja,
                    qtdEstoque = :qtdEstoque,
                    controle_estoque = :controle_estoque,
                    estoque_minimo = :estoque_minimo,
                    ponto_compra = :ponto_compra,
                    grupo = :grupo,
                    subgrupo = :subgrupo,
                    marca = :marca,
                    observacoes = :observacoes
                WHERE id = :id');

            $updated = $stmt->execute($produto);

            if ($updated) {
                $produto['componentes'] = $parts;
                $this->auditLogger->logUpdate('produto', 'produtos', $id, $before, $produto);
            }

            if ($startedTransaction) {
                $this->pdo->commit();
            }

            return $updated;
        } catch (Throwable $e) {
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    public function delete($id)
    {
        $before = $this->findById($id);
        if ($before === null) {
            return false;
        }

        $startedTransaction = !$this->pdo->inTransaction();

        try {
            if ($startedTransaction) {
                $this->pdo->beginTransaction();
            }

            $composition = new \App\Services\ProdutoComposicaoService($this->pdo);
            $composition->lock();
            if ($composition->parents((int) $id)) {
                throw new \App\Services\DocumentStockException('Produto utilizado em uma composição.');
            }
            $references = $this->pdo->prepare('SELECT id FROM produto_estoque_eventos WHERE produto_id = ? LIMIT 1');
            $references->execute([$id]);
            if ($references->fetchColumn()) {
                throw new \App\Services\DocumentStockException('Produto com histórico de estoque não pode ser excluído.');
            }
            foreach (['compra_entrada_itens' => 'id_produto', 'venda_itens' => 'id_produto', 'servicos_itens' => 'produto_id'] as $table => $column) {
                $reference = $this->pdo->prepare("SELECT {$column} FROM {$table} WHERE {$column} = ? LIMIT 1");
                $reference->execute([$id]);
                if ($reference->fetchColumn()) {
                    throw new \App\Services\DocumentStockException('Produto utilizado em um documento não pode ser excluído.');
                }
            }
            $this->pdo->prepare('DELETE FROM produto_componentes WHERE produto_id = ?')->execute([$id]);
            $stmt = $this->pdo->prepare('DELETE FROM produtos WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $deleted = $stmt->rowCount() > 0;

            if ($deleted) {
                $this->auditLogger->logDelete('produto', 'produtos', $id, $before);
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
