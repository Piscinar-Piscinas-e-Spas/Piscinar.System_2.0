<?php

namespace App\Services;

use PDO;

class ProdutoComposicaoService
{
    private $pdo;

    public function __construct(PDO $pdo) { $this->pdo = $pdo; }

    // Todos os escritores de composição/estoque usam a mesma ordem de bloqueio.
    public function lock(): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new \LogicException('A composição exige uma transação ativa.');
        }
        if ($this->pdo->query('SELECT id FROM produto_composicao_lock WHERE id = 1 FOR UPDATE')->fetchColumn() === false) {
            throw new DocumentStockException('Estrutura de composição incompleta. Execute a atualização do banco.');
        }
    }

    public function product(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM produtos WHERE id = ?' . ($this->pdo->inTransaction() ? ' FOR UPDATE' : ''));
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { throw new DocumentStockException('Produto não encontrado: ' . $id); }
        return $row;
    }

    public function components(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT c.componente_id, c.quantidade, p.nome, p.tipo_produto
            FROM produto_componentes c JOIN produtos p ON p.id = c.componente_id
            WHERE c.produto_id = ? ORDER BY c.componente_id' . ($this->pdo->inTransaction() ? ' FOR UPDATE' : ''));
        $stmt->execute([$id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function parents(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT p.id, p.nome, p.tipo_produto, c.quantidade
            FROM produto_componentes c JOIN produtos p ON p.id = c.produto_id
            WHERE c.componente_id = ? ORDER BY p.nome' . ($this->pdo->inTransaction() ? ' FOR UPDATE' : ''));
        $stmt->execute([$id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function validateAndSave(int $id, array $data, array $rows, ?array $before): void
    {
        $type = $data['tipo_produto'];
        if (!in_array($type, ['simples', 'kit', 'composto'], true)) {
            throw new DocumentStockException('Tipo de produto inválido.');
        }
        if ($type === 'kit' && ((float) $data['qtdLoja'] != 0 || (float) $data['qtdEstoque'] != 0 || !empty($data['controle_estoque']))) {
            throw new DocumentStockException('Kit não pode ter saldo nem controle de estoque próprio.');
        }
        if ($type === 'composto' && empty($data['controle_estoque'])) {
            throw new DocumentStockException('Produto composto exige controle de estoque.');
        }
        $parts = [];
        foreach ($rows as $row) {
            $child = (int) ($row['componente_id'] ?? 0);
            $raw = str_replace(',', '.', (string) ($row['quantidade'] ?? ''));
            $qty = is_numeric($raw) ? (float) $raw : 0;
            if ($child <= 0 || !is_finite($qty) || $qty <= 0 || $qty > 999999999 || abs($qty - round($qty, 3)) > 0.000001) {
                throw new DocumentStockException('Informe um componente e uma quantidade positiva com até 3 casas decimais.');
            }
            if (isset($parts[$child])) { throw new DocumentStockException('Componente repetido na composição.'); }
            $part = $this->product($child);
            if ($part['tipo_produto'] !== 'kit' && empty($part['controle_estoque'])) {
                throw new DocumentStockException('Ative o controle de estoque de: ' . $part['nome']);
            }
            $parts[$child] = round($qty, 3);
        }
        ksort($parts);
        if (($type === 'simples') !== ($parts === [])) {
            throw new DocumentStockException($type === 'simples'
                ? 'Produto simples não possui composição. Remova os componentes ou altere o tipo.'
                : 'Adicione pelo menos um componente.');
        }
        if ($before) {
            $old = [];
            foreach ($this->components($id) as $row) { $old[(int) $row['componente_id']] = (float) $row['quantidade']; }
            $hasStock = abs((float) $before['qtdLoja']) > 0.0001 || abs((float) $before['qtdEstoque']) > 0.0001;
            $changingKitType = $before['tipo_produto'] !== $type && ($type === 'kit' || $before['tipo_produto'] === 'kit');
            $changingAssembly = $before['tipo_produto'] === 'composto' && ($type !== 'composto' || $old != $parts);
            if ($hasStock && ($changingKitType || $changingAssembly)) {
                throw new DocumentStockException('Zere o estoque antes de alterar o tipo ou a composição de um produto composto.');
            }
        }
        if ($type !== 'kit' && empty($data['controle_estoque']) && $this->parents($id)) {
            throw new DocumentStockException('Este produto faz parte de uma composição e precisa de controle de estoque.');
        }
        $graph = [];
        foreach ($this->pdo->query('SELECT produto_id, componente_id FROM produto_componentes FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC) as $edge) {
            $graph[(int) $edge['produto_id']][] = (int) $edge['componente_id'];
        }
        $graph[$id] = array_keys($parts);
        $visit = function ($node, array $path) use (&$visit, $graph) {
            if (isset($path[$node]) || count($path) >= 64) {
                throw new DocumentStockException('A composição contém um ciclo ou ultrapassa 64 níveis.');
            }
            $path[$node] = true;
            foreach ($graph[$node] ?? [] as $child) { $visit($child, $path); }
        };
        $visit($id, []);
        $this->pdo->prepare('DELETE FROM produto_componentes WHERE produto_id = ?')->execute([$id]);
        $stmt = $this->pdo->prepare('INSERT INTO produto_componentes (produto_id, componente_id, quantidade) VALUES (?, ?, ?)');
        foreach ($parts as $child => $qty) { $stmt->execute([$id, $child, $qty]); }
    }

    /** Expande apenas kits. Produtos compostos são unidades físicas indivisíveis aqui. */
    public function expand(int $id, float $quantity, array $path = []): array
    {
        if (!is_finite($quantity) || $quantity <= 0 || $quantity > 999999999 || abs($quantity - round($quantity, 3)) > 0.000001) {
            throw new DocumentStockException('Quantidade da composição fora da precisão permitida (3 casas decimais).');
        }
        if (isset($path[$id]) || count($path) >= 64) { throw new DocumentStockException('Composição circular ou muito profunda.'); }
        $product = $this->product($id);
        if (($product['tipo_produto'] ?? 'simples') !== 'kit') { return [$id => round($quantity, 3)]; }
        $path[$id] = true;
        $parts = $this->components($id);
        if (!$parts) { throw new DocumentStockException('Kit sem componentes: ' . $product['nome']); }
        $result = [];
        foreach ($parts as $part) {
            foreach ($this->expand((int) $part['componente_id'], $quantity * (float) $part['quantidade'], $path) as $child => $qty) {
                $result[$child] = round(($result[$child] ?? 0) + $qty, 3);
            }
        }
        ksort($result);
        return $result;
    }

    public function assemblyParts(int $id, float $quantity): array
    {
        $parts = $this->components($id);
        if (!$parts) { throw new DocumentStockException('Produto composto sem componentes.'); }
        $result = [];
        foreach ($parts as $part) {
            foreach ($this->expand((int) $part['componente_id'], $quantity * (float) $part['quantidade'], [$id => true]) as $child => $qty) {
                $result[$child] = round(($result[$child] ?? 0) + $qty, 3);
            }
        }
        ksort($result);
        return $result;
    }

    public function allocate(array $quantities, float $total): array
    {
        $weights = [];
        foreach ($quantities as $id => $qty) {
            $product = $this->product((int) $id);
            if ((float) $product['custo'] <= 0) {
                throw new DocumentStockException('Preencha um custo de referência positivo para: ' . $product['nome']);
            }
            $weights[$id] = $qty * (float) $product['custo'];
        }
        $weightTotal = array_sum($weights);
        $remaining = round($total, 4);
        $result = [];
        $last = array_key_last($weights);
        foreach ($weights as $id => $weight) {
            $value = $id === $last ? $remaining : min($remaining, round($total * $weight / $weightTotal, 4));
            $result[$id] = $value;
            $remaining = round($remaining - $value, 4);
        }
        return $result;
    }
}
