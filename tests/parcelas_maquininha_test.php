<?php
// Run: C:\xampp\php\php.exe tests/parcelas_maquininha_test.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../src/bootstrap.php';
use App\Services\ParcelasMaquininha;

function check($ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function rejeita(array $parcelas, float $total): void {
    try { ParcelasMaquininha::normalizar($parcelas, $total); }
    catch (InvalidArgumentException $e) { return; }
    throw new RuntimeException('Invalid installments accepted');
}
$parcelas = [['vencimento' => '2026-10-19', 'valor' => 15900, 'tipo' => 'PIX']];
for ($i = 1; $i <= 10; $i++) {
    $parcelas[] = ['vencimento' => '2026-11-19', 'valor' => $i === 10 ? 2384.92 : 2384.96, 'tipo' => 'Crédito Stone', 'valor_cliente' => '2.500,00'];
}
$normalizadas = ParcelasMaquininha::normalizar($parcelas, 39749.56);
$resumo = ParcelasMaquininha::resumo($normalizadas);
check($resumo['base'] === 39749.56 && $resumo['cliente'] == 40900 && $resumo['juros'] === 1150.44, 'Example totals');
check($normalizadas[0]['valor_cliente'] === null && $normalizadas[10]['valor'] === 2384.92, 'Pix and rounding preserved');
foreach ([-1, 'abc', '', '2.50,00', [], true, INF, 10000000000, 2000] as $valor) {
    $bad = $parcelas; $bad[1]['valor_cliente'] = $valor; rejeita($bad, 39749.56);
}
foreach (['PIX', 'Débito Stone', 'Boleto', 'Crédito inexistente'] as $tipo) {
    $bad = $parcelas; $bad[1]['tipo'] = $tipo; rejeita($bad, 39749.56);
}
$bad = $parcelas; $bad[1]['vencimento'] = '2026-02-30'; rejeita($bad, 39749.56);
$bad = $parcelas; $bad[1]['valor'] = 'inválido'; rejeita($bad, 39749.56);
rejeita($parcelas, 40000);
check(count(ParcelasMaquininha::normalizar($parcelas, 39749.57)) === 11, 'Existing rounding tolerance');
$aliases = $parcelas;
$aliases[1]['tipo_pagamento'] = 'Crédito Stone';
$aliases[1]['tipo'] = 'PIX';
check(ParcelasMaquininha::normalizar($aliases, 39749.56)[1]['tipo'] === 'Crédito Stone', 'Persist the validated payment type');
foreach ($parcelas as &$parcela) unset($parcela['valor_cliente']);
unset($parcela);
check(!ParcelasMaquininha::resumo(ParcelasMaquininha::normalizar($parcelas, 39749.56))['tem_juros'], 'Legacy installments');
echo "OK: principal, customer totals, cents, Brazilian format, invalid values, credit types and legacy payload.\n";
