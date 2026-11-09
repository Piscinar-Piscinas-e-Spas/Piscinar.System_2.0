<?php

namespace App\Services;

use PDO;
use Throwable;

class ProdutoMontagemService
{
    private $pdo;
    private $composition;
    private $stock;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->composition = new ProdutoComposicaoService($pdo);
        $this->stock = new ProdutoEstoqueService($pdo);
    }

    private function plan(int $id, string $action, float $quantity, string $local): array
    {
        if (!in_array($action, ['montar', 'desmontar'], true) || !in_array($local, ['loja', 'estoque_auxiliar'], true)
            || !is_finite($quantity) || $quantity <= 0 || $quantity > 999999999 || abs($quantity - round($quantity, 3)) > 0.000001) {
            throw new DocumentStockException('Informe ação, local e quantidade positiva válida.');
        }
        $product = $this->composition->product($id);
        if ($product['tipo_produto'] !== 'composto' || empty($product['controle_estoque'])) {
            throw new DocumentStockException('Montagem e desmontagem exigem um produto composto com controle de estoque.');
        }
        $parts = $this->composition->assemblyParts($id, $quantity);
        $values = [];
        if ($action === 'desmontar') {
            $total = round($quantity * (float) $product['custo'], 4);
            $values = $this->composition->allocate($parts, $total);
        } else {
            foreach ($parts as $partId => $qty) {
                $part = $this->composition->product((int) $partId);
                $values[$partId] = round($qty * (float) $part['custo'], 4);
            }
            $total = array_sum($values);
        }
        $moves = [];
        $sign = $action === 'montar' ? -1 : 1;
        foreach ($parts as $partId => $qty) { $moves[] = ['id' => $partId, 'quantidade' => $sign * $qty, 'valor' => $sign * $values[$partId]]; }
        $parent = ['id' => $id, 'quantidade' => -$sign * $quantity, 'valor' => -$sign * $total];
        if ($action === 'desmontar') { array_unshift($moves, $parent); } else { $moves[] = $parent; }
        $column = $local === 'loja' ? 'qtdLoja' : 'qtdEstoque';
        foreach ($moves as &$move) {
            $part = $this->composition->product((int) $move['id']);
            if (empty($part['controle_estoque'])) { throw new DocumentStockException('Ative o controle de estoque de: ' . $part['nome']); }
            $move['nome'] = $part['nome'];
            $move['saldo_antes'] = (float) $part[$column];
            $move['saldo_depois'] = round($move['saldo_antes'] + $move['quantidade'], 3);
            $move['custo_referencia'] = (float) $part['custo'];
            if ($move['saldo_depois'] < -0.0001) { throw new DocumentStockException('Saldo insuficiente para: ' . $part['nome']); }
        }
        unset($move);
        return ['produto_id' => $id, 'produto_nome' => $product['nome'], 'acao' => $action,
            'quantidade' => $quantity, 'local' => $local, 'movimentos' => $moves];
    }

    public function preview(int $id, string $action, float $quantity, string $local): array
    {
        $this->pdo->beginTransaction();
        try {
            $this->composition->lock();
            $plan = $this->plan($id, $action, $quantity, $local);
            $plan['hash'] = hash('sha256', json_encode($plan, JSON_PRESERVE_ZERO_FRACTION));
            $this->pdo->commit();
            return $plan;
        } catch (Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    public function confirm(array $preview, string $token, int $user): int
    {
        $this->pdo->beginTransaction();
        try {
            $this->composition->lock();
            $existing = $this->pdo->prepare('SELECT id FROM produto_montagens WHERE token = ?');
            $existing->execute([$token]);
            if ($id = $existing->fetchColumn()) { $this->pdo->commit(); return (int) $id; }
            $plan = $this->plan((int) $preview['produto_id'], $preview['acao'], (float) $preview['quantidade'], $preview['local']);
            if (!hash_equals($preview['hash'], hash('sha256', json_encode($plan, JSON_PRESERVE_ZERO_FRACTION)))) {
                throw new DocumentStockException('Estoque, custo ou composição mudou. Gere uma nova prévia.');
            }
            $this->pdo->prepare('INSERT INTO produto_montagens (produto_id, produto_nome, acao, quantidade, local_estoque, token, usuario_id) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$plan['produto_id'], $plan['produto_nome'], $plan['acao'], $plan['quantidade'], $plan['local'], $token, $user ?: null]);
            $id = (int) $this->pdo->lastInsertId();
            foreach ($plan['movimentos'] as $move) {
                $this->stock->move('montagem', $id, 0, (int) $move['id'], $plan['local'], $move['quantidade'], $move['valor'], true, $user);
            }
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    public function revert(int $id, int $user): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->composition->lock();
            $stmt = $this->pdo->prepare('SELECT * FROM produto_montagens WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $operation = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$operation) { throw new DocumentStockException('Operação não encontrada.'); }
            if ($operation['estado'] === 'confirmado') {
                $this->stock->revert('montagem', $id, $user);
                $this->pdo->prepare("UPDATE produto_montagens SET estado = 'estornado', estornado_em = NOW() WHERE id = ?")->execute([$id]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }
}
