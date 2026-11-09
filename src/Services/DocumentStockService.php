<?php

namespace App\Services;

use PDO;

class DocumentStockService
{
    private const ORIGIN_COLUMNS = [
        'loja' => 'qtdLoja',
        'estoque_auxiliar' => 'qtdEstoque',
    ];

    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function applyDocumentStock(string $tipoOrigem, int $origemId, array $itens, int $usuarioId = 0): void
    {
        (new ProdutoEstoqueService($this->pdo))->issue($tipoOrigem, $origemId, $itens, $usuarioId);
    }

    public function revertDocumentStock(string $tipoOrigem, int $origemId): void
    {
        if ((new ProdutoEstoqueService($this->pdo))->revert($tipoOrigem, $origemId, (int) (auth_user_id() ?? 0))) {
            return;
        }
        $stmtMovimentos = $this->pdo->prepare(
            'SELECT
                id_estoque_movimentacao,
                id_produto,
                destino_estoque,
                quantidade
             FROM estoque_movimentacoes
             WHERE tipo_origem = :tipo_origem
               AND id_origem = :id_origem
             ORDER BY id_estoque_movimentacao DESC'
        );
        $stmtMovimentos->execute([
            ':tipo_origem' => $tipoOrigem,
            ':id_origem' => $origemId,
        ]);
        $movimentos = $stmtMovimentos->fetchAll(PDO::FETCH_ASSOC);

        if (!$movimentos) {
            return;
        }

        $stmtProduto = $this->pdo->prepare(
            'SELECT
                id,
                nome,
                tipo_produto,
                COALESCE(qtdLoja, 0) AS qtdLoja,
                COALESCE(qtdEstoque, 0) AS qtdEstoque
             FROM produtos
             WHERE id = :id
             LIMIT 1
             FOR UPDATE'
        );

        $stmtAtualiza = $this->pdo->prepare(
            'UPDATE produtos
             SET qtdLoja = :qtdLoja,
                 qtdEstoque = :qtdEstoque
             WHERE id = :id'
        );

        foreach ($movimentos as $movimento) {
            $produtoId = (int) ($movimento['id_produto'] ?? 0);
            $quantidade = round((float) ($movimento['quantidade'] ?? 0), 3);
            if ($produtoId <= 0 || $quantidade <= 0) {
                continue;
            }

            $origemEstoque = $this->normalizeOrigin($movimento['destino_estoque'] ?? null);
            $stmtProduto->execute([':id' => $produtoId]);
            $produto = $stmtProduto->fetch(PDO::FETCH_ASSOC);
            if (!$produto) {
                throw new DocumentStockException('Produto nao encontrado durante a reversao do estoque.');
            }
            if ($produto['tipo_produto'] === 'kit') {
                throw new DocumentStockException('Este documento antigo movimentou um produto físico que agora está cadastrado como kit. Revise o tipo antes do estorno.');
            }

            $novoSaldoLoja = (float) ($produto['qtdLoja'] ?? 0);
            $novoSaldoEstoque = (float) ($produto['qtdEstoque'] ?? 0);
            if ($origemEstoque === 'loja') {
                $novoSaldoLoja = round($novoSaldoLoja + $quantidade, 3);
            } else {
                $novoSaldoEstoque = round($novoSaldoEstoque + $quantidade, 3);
            }

            $stmtAtualiza->execute([
                ':id' => $produtoId,
                ':qtdLoja' => $novoSaldoLoja,
                ':qtdEstoque' => $novoSaldoEstoque,
            ]);
        }

        $this->deleteDocumentMovements($tipoOrigem, $origemId);
    }

    public function deleteDocumentMovements(string $tipoOrigem, int $origemId): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM estoque_movimentacoes
             WHERE tipo_origem = :tipo_origem
               AND id_origem = :id_origem'
        );
        $stmt->execute([
            ':tipo_origem' => $tipoOrigem,
            ':id_origem' => $origemId,
        ]);
    }

    private function normalizeOrigin($origem): string
    {
        $valor = trim((string) $origem);
        if (!isset(self::ORIGIN_COLUMNS[$valor])) {
            throw new DocumentStockException('Origem de estoque invalida para o item.');
        }

        return $valor;
    }

}
