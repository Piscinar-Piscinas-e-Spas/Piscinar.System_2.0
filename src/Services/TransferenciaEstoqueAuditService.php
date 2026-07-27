<?php

namespace App\Services;

use App\Support\AuditLogger;
use PDO;

class TransferenciaEstoqueAuditService
{
    private $pdo;
    private $auditLogger;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->auditLogger = new AuditLogger($pdo);
    }

    public function saveTransferencia(array $payload): int
    {
        $stmtTransferencia = $this->pdo->prepare(
            'INSERT INTO estoque_transferencias (
                origem_estoque,
                destino_estoque,
                usuario_id,
                usuario_nome,
                total_itens,
                total_quantidade,
                created_at
            ) VALUES (
                :origem_estoque,
                :destino_estoque,
                :usuario_id,
                :usuario_nome,
                :total_itens,
                :total_quantidade,
                NOW()
            )'
        );

        $stmtTransferencia->execute([
            ':origem_estoque' => $payload['origem_estoque'],
            ':destino_estoque' => $payload['destino_estoque'],
            ':usuario_id' => $payload['usuario_id'] ?: null,
            ':usuario_nome' => $payload['usuario_nome'] ?: null,
            ':total_itens' => count($payload['itens']),
            ':total_quantidade' => $payload['total_quantidade'],
        ]);

        $transferenciaId = (int) $this->pdo->lastInsertId();

        $stmtItem = $this->pdo->prepare(
            'INSERT INTO estoque_transferencia_itens (
                id_transferencia,
                id_produto,
                produto_nome,
                quantidade,
                saldo_origem_validado,
                created_at
            ) VALUES (
                :id_transferencia,
                :id_produto,
                :produto_nome,
                :quantidade,
                :saldo_origem_validado,
                NOW()
            )'
        );

        foreach ($payload['itens'] as $item) {
            $stmtItem->execute([
                ':id_transferencia' => $transferenciaId,
                ':id_produto' => $item['id_produto'],
                ':produto_nome' => $item['produto_nome'],
                ':quantidade' => $item['quantidade'],
                ':saldo_origem_validado' => $item['saldo_origem_validado'],
            ]);
        }

        $this->auditLogger->logCreate('transferencia_estoque', 'estoque_transferencias', $transferenciaId, [
            'origem_estoque' => $payload['origem_estoque'],
            'destino_estoque' => $payload['destino_estoque'],
            'usuario_id' => $payload['usuario_id'],
            'usuario_nome' => $payload['usuario_nome'],
            'total_itens' => count($payload['itens']),
            'total_quantidade' => $payload['total_quantidade'],
            'itens' => $payload['itens'],
            'origem_fluxo' => 'logistica/processar_transferencia.php',
        ]);

        return $transferenciaId;
    }

}
