<?php

namespace App\Services;

use InvalidArgumentException;

final class ParcelasMaquininha
{
    public const TIPOS_CREDITO = ['Crédito PagSeguro', 'Crédito Stone', 'Crédito Infinite'];

    public static function moeda($valor): float
    {
        if (!is_int($valor) && !is_float($valor) && !is_string($valor)) {
            throw new InvalidArgumentException('Valor monetário inválido.');
        }
        $texto = trim((string) $valor);
        if (strpos($texto, ',') !== false) {
            if (!preg_match('/^-?(?:\d+|\d{1,3}(?:\.\d{3})+),\d{1,2}$/D', $texto)) {
                throw new InvalidArgumentException('Valor monetário inválido.');
            }
            $texto = str_replace(',', '.', str_replace('.', '', $texto));
        }
        if (!preg_match('/^-?\d+(?:\.\d+)?$/D', $texto) || !is_finite((float) $texto)
            || (float) $texto < 0 || (float) $texto > 9999999999.99) {
            throw new InvalidArgumentException('Valor monetário inválido.');
        }
        return round((float) $texto, 2);
    }

    /** Preserva o principal em valor; valor_cliente nunca compõe a receita. */
    public static function normalizar(array $parcelas, float $total): array
    {
        if (!$parcelas) {
            throw new InvalidArgumentException('Informe ao menos uma parcela.');
        }
        $parcelas = array_values($parcelas);
        $soma = 0;
        foreach ($parcelas as $index => &$parcela) {
            if (!is_array($parcela)) {
                throw new InvalidArgumentException('Parcela inválida.');
            }
            try {
                $parcela['valor'] = self::moeda($parcela['valor'] ?? null);
                $cliente = $parcela['valor_cliente'] ?? null;
                $parcela['valor_cliente'] = $cliente === null ? null : self::moeda($cliente);
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException('Valor inválido na parcela ' . ($index + 1) . '.');
            }
            $tipo = $parcela['tipo_pagamento'] ?? $parcela['tipo'] ?? 'PIX';
            if ($parcela['valor_cliente'] !== null) {
                if (!in_array($tipo, self::TIPOS_CREDITO, true)) {
                    throw new InvalidArgumentException('Juros da maquininha são permitidos apenas nas parcelas de crédito.');
                }
                if ($parcela['valor_cliente'] < $parcela['valor']) {
                    throw new InvalidArgumentException('O valor cobrado do cliente não pode ser menor que a base da parcela ' . ($index + 1) . '.');
                }
            }
            $vencimento = $parcela['vencimento'] ?? '';
            $data = is_string($vencimento) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $vencimento)
                ? \DateTimeImmutable::createFromFormat('!Y-m-d', $vencimento) : false;
            if (!$data || $data->format('Y-m-d') !== $vencimento || !is_string($tipo) || trim($tipo) === '') {
                throw new InvalidArgumentException('Vencimento ou tipo de pagamento inválido na parcela ' . ($index + 1) . '.');
            }
            // Os dois endpoints usam nomes diferentes; persistir sempre o tipo validado.
            $parcela['tipo_pagamento'] = $tipo;
            $parcela['tipo'] = $tipo;
            $soma += (int) round($parcela['valor'] * 100);
        }
        unset($parcela);
        // Mesma tolerância de cinco centavos já usada no salvamento de vendas.
        if (!is_finite($total) || $total < 0 || abs($soma - (int) round($total * 100)) > 5) {
            throw new InvalidArgumentException('A soma original das parcelas difere do total. Refaça a divisão dos pagamentos antes de informar os juros.');
        }
        return array_values($parcelas);
    }

    public static function resumo(array $parcelas): array
    {
        $base = 0;
        $cliente = 0;
        $temJuros = false;
        foreach ($parcelas as $parcela) {
            $valor = (float) ($parcela['valor_parcela'] ?? $parcela['valor'] ?? 0);
            $base += (int) round($valor * 100);
            $cliente += (int) round((float) ($parcela['valor_cliente'] ?? $valor) * 100);
            $temJuros = $temJuros || isset($parcela['valor_cliente']);
        }
        return ['base' => $base / 100, 'cliente' => $cliente / 100, 'juros' => ($cliente - $base) / 100, 'tem_juros' => $temJuros];
    }
}
