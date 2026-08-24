<?php

function despesas_ensure_schema(PDO $pdo): void
{
    static $checked = false;

    if ($checked) {
        return;
    }

    $checked = true;
    $schemaPath = dirname(__DIR__) . '/database/despesas.sql';

    if (!is_file($schemaPath) || !is_readable($schemaPath)) {
        throw new RuntimeException('Arquivo de schema de despesas não encontrado.');
    }

    $sql = trim((string) file_get_contents($schemaPath));
    if ($sql === '') {
        return;
    }

    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        if ($statement !== '') {
            $pdo->exec($statement);
        }
    }
}

function despesa_money($value): string
{
    return 'R$ ' . number_format((float) $value, 2, ',', '.');
}

function despesa_date_br(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '-';
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date ? $date->format('d/m/Y') : $value;
}

function despesa_date_input(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date ? $date->format('d/m/Y') : $value;
}

function despesa_normalize_date(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }

    foreach (['Y-m-d', 'd/m/Y'] as $format) {
        $date = DateTime::createFromFormat($format, $value);
        if ($date instanceof DateTime && $date->format($format) === $value) {
            return $date->format('Y-m-d');
        }
    }

    return '';
}

function despesa_fornecedor_nome(array $row): string
{
    return (string) (($row['nome_fantasia'] ?? '') !== ''
        ? $row['nome_fantasia']
        : (($row['razao_social'] ?? '') !== '' ? $row['razao_social'] : ($row['nome_fornecedor'] ?? '-')));
}

function despesa_resumo_descricao(array $row): string
{
    $text = trim((string) ($row['observacoes'] ?? ''));
    if ($text === '') {
        return '-';
    }

    return mb_strlen($text, 'UTF-8') > 80 ? mb_substr($text, 0, 77, 'UTF-8') . '...' : $text;
}
