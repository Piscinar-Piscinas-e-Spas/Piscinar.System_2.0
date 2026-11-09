<?php
// Apenas tabelas temporárias da conexão de teste. Nunca cria tabelas permanentes.
function composicaoTemporaryTables(PDO $pdo): void
{
    $sql = file_get_contents(__DIR__ . '/../database/produtos_composicao.sql');
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (explode(';', $sql) as $statement) {
        $statement = trim($statement);
        if ($statement === '' || stripos($statement, 'ALTER TABLE') === 0) { continue; }
        $statement = str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE', $statement);
        $pdo->exec($statement);
    }
    $pdo->exec("ALTER TABLE produtos ADD COLUMN IF NOT EXISTS tipo_produto VARCHAR(20) NOT NULL DEFAULT 'simples'");
}
