<?php

declare(strict_types=1);

function servicos_ensure_schema(PDO $pdo): void
{
    // A estrutura deve existir via scripts SQL versionados.
    // Mantemos a funcao para compatibilidade com chamadas existentes, sem DDL em runtime.
}

function servicos_obter_clientes(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT id_cliente, nome_cliente, telefone_contato, cpf_cnpj, email_contato, endereco FROM clientes ORDER BY nome_cliente");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function servicos_obter_vendedores(PDO $pdo): array
{
    $stmt = $pdo->query(
        "SELECT
            id_usuario,
            usuario,
            COALESCE(NULLIF(TRIM(nome_exibicao), ''), usuario) AS nome_exibicao
         FROM usuarios
         WHERE ativo = 1
         ORDER BY nome_exibicao, usuario"
    );

    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function servicos_cliente_obrigatorio(): bool
{
    $valor = getenv('SERVICOS_CLIENTE_OBRIGATORIO');
    if ($valor === false || trim((string) $valor) === '') {
        return false;
    }

    return (bool) filter_var($valor, FILTER_VALIDATE_BOOLEAN);
}
