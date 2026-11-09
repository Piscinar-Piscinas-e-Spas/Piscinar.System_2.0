<?php

namespace App\Services;

use PDO;

class ProdutoEstoqueService
{
    private const LOCALS = ['loja' => 'qtdLoja', 'estoque_auxiliar' => 'qtdEstoque'];
    private $pdo;
    private $composition;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->composition = new ProdutoComposicaoService($pdo);
    }

    public function purchase(int $id, int $itemId, array $item, int $user): void
    {
        $this->composition->lock();
        $product = $this->composition->product((int) $item['id_produto']);
        $qty = (float) $item['quantidade_total'];
        $parts = $this->composition->expand((int) $item['id_produto'], $qty);
        $lojaQty = (float) $item['quantidade_loja'];
        $lojaParts = $lojaQty > 0 ? $this->composition->expand((int) $item['id_produto'], $lojaQty) : [];
        $auxParts = $qty - $lojaQty > 0.0001 ? $this->composition->expand((int) $item['id_produto'], round($qty - $lojaQty, 3)) : [];
        $total = max(0, round($qty * (float) $item['custo_unitario'] - (float) $item['desconto_valor'], 2));
        $values = $product['tipo_produto'] === 'kit' ? $this->composition->allocate($parts, $total) : [$product['id'] => $total];
        foreach ($parts as $partId => $partQty) {
            $loja = $lojaParts[$partId] ?? 0;
            $aux = $auxParts[$partId] ?? 0;
            $lojaValue = $aux > 0 ? round($values[$partId] * $loja / $partQty, 4) : $values[$partId];
            foreach (['loja' => [$loja, $lojaValue], 'estoque_auxiliar' => [$aux, round($values[$partId] - $lojaValue, 4)]] as $local => $entry) {
                if ($entry[0] > 0) {
                    $this->move('compra_entrada', $id, $itemId, (int) $partId, $local, $entry[0], $entry[1], true, $user);
                }
            }
        }
    }

    public function issue(string $type, int $id, array $items, int $user): void
    {
        $this->composition->lock();
        foreach ($items as $item) {
            $productId = (int) ($item['produto_id'] ?? $item['id_produto'] ?? 0);
            $qty = round((float) ($item['quantidade'] ?? 0), 3);
            if ($productId <= 0 || $qty <= 0) { continue; }
            $itemId = (int) ($item['id_origem_item'] ?? $item['id_venda_item'] ?? $item['id_item'] ?? 0);
            foreach ($this->composition->expand($productId, $qty) as $partId => $partQty) {
                $part = $this->composition->product((int) $partId);
                if (empty($part['controle_estoque'])) { continue; }
                $this->move($type, $id, $itemId, (int) $partId, (string) ($item['origem_estoque'] ?? ''),
                    -$partQty, -round($partQty * (float) $part['custo'], 4), false, $user);
            }
        }
    }

    public function move(string $type, int $id, int $itemId, int $productId, string $local, float $delta, float $value, bool $cost, int $user): void
    {
        $this->composition->lock();
        if (!isset(self::LOCALS[$local])) { throw new DocumentStockException('Local de estoque inválido.'); }
        $column = self::LOCALS[$local];
        $stmt = $this->pdo->prepare('SELECT * FROM produtos WHERE id = ? FOR UPDATE');
        $stmt->execute([$productId]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$product || ($product['tipo_produto'] ?? 'simples') === 'kit') {
            throw new DocumentStockException('Somente produtos físicos podem receber saldo.');
        }
        $before = (float) $product[$column];
        $after = round($before + $delta, 3);
        if (!is_finite($after) || $after < -0.0001 || $after > 999999999) {
            throw new DocumentStockException('Saldo insuficiente ou quantidade inválida para "' . $product['nome'] . '" em ' . ($local === 'loja' ? 'Loja' : 'Estoque Auxiliar') . '.');
        }
        $totalBefore = (float) $product['qtdLoja'] + (float) $product['qtdEstoque'];
        $totalAfter = round($totalBefore + $delta, 3);
        $oldCost = (float) $product['custo'];
        $newCost = $oldCost;
        if ($cost && $totalAfter > 0) {
            $stockValue = $totalBefore * $oldCost + $value;
            if ($stockValue < -0.01) { throw new DocumentStockException('O estorno produziria custo negativo para: ' . $product['nome']); }
            $newCost = round(max(0, $stockValue) / $totalAfter, 4);
        }
        $this->pdo->prepare("UPDATE produtos SET {$column} = ?, custo = ? WHERE id = ?")->execute([$after, $newCost, $productId]);
        $this->pdo->prepare('INSERT INTO produto_estoque_eventos
            (tipo_origem, origem_id, origem_item_id, produto_id, nome_snapshot, local_estoque, quantidade, valor,
             altera_custo, custo_anterior, custo_posterior, saldo_anterior, saldo_posterior, usuario_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
                $type, $id, $itemId ?: null, $productId, $product['nome'], $local, $delta, $value,
                $cost ? 1 : 0, $oldCost, $newCost, $before, $after, $user ?: null,
            ]);
        $this->pdo->prepare('INSERT INTO estoque_movimentacoes
            (id_produto, tipo_origem, id_origem, id_origem_item, destino_estoque, quantidade,
             custo_unitario, saldo_anterior, saldo_posterior, observacao, id_usuario, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')->execute([
                $productId, $type, $id, $itemId ?: null, $local, abs($delta),
                round(abs($value / $delta), 4), $before, $after, ($delta > 0 ? 'Entrada' : 'Saída') . ' via ' . $type . ' #' . $id, $user ?: null,
            ]);
    }

    /** Retorna false somente para documentos legados, permitindo a reversão antiga. */
    public function revert(string $type, int $id, int $user = 0): bool
    {
        $this->composition->lock();
        $stmt = $this->pdo->prepare('SELECT * FROM produto_estoque_eventos WHERE tipo_origem = ? AND origem_id = ? ORDER BY id DESC FOR UPDATE');
        $stmt->execute([$type, $id]);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$events) { return false; }
        foreach ($events as $event) {
            if (!(int) $event['ativo']) { continue; }
            $column = self::LOCALS[$event['local_estoque']];
            $stmtProduct = $this->pdo->prepare('SELECT * FROM produtos WHERE id = ? FOR UPDATE');
            $stmtProduct->execute([$event['produto_id']]);
            $product = $stmtProduct->fetch(PDO::FETCH_ASSOC);
            if (!$product) { throw new DocumentStockException('Produto do estorno não encontrado.'); }
            $delta = -(float) $event['quantidade'];
            $balance = round((float) $product[$column] + $delta, 3);
            if ($balance < -0.0001) { throw new DocumentStockException('Saldo insuficiente para estornar: ' . $event['nome_snapshot']); }
            if ($product['tipo_produto'] === 'kit' && abs($balance) > 0.0001) {
                throw new DocumentStockException('Este estorno exige um produto físico; o cadastro atual é um kit.');
            }
            $total = (float) $product['qtdLoja'] + (float) $product['qtdEstoque'];
            $cost = (float) $product['custo'];
            if ($event['altera_custo']) {
                $value = $total * $cost - (float) $event['valor'];
                if ($value < -0.01) { throw new DocumentStockException('Custo insuficiente para estornar: ' . $event['nome_snapshot']); }
                $cost = $total + $delta > 0.0001 ? round(max(0, $value) / ($total + $delta), 4) : (float) $event['custo_anterior'];
            }
            $this->pdo->prepare("UPDATE produtos SET {$column} = ?, custo = ? WHERE id = ?")->execute([$balance, $cost, $event['produto_id']]);
            $this->pdo->prepare('UPDATE produto_estoque_eventos SET ativo = 0, estornado_em = NOW(), estornado_por = ? WHERE id = ?')->execute([$user ?: null, $event['id']]);
        }
        $this->pdo->prepare('DELETE FROM estoque_movimentacoes WHERE tipo_origem = ? AND id_origem = ?')->execute([$type, $id]);
        return true;
    }

    public function history(string $type, int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM produto_estoque_eventos WHERE tipo_origem = ? AND origem_id = ? AND ativo = 1 ORDER BY id');
        $stmt->execute([$type, $id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
