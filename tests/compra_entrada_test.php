<?php
// Run: C:\xampp\php\php.exe tests/compra_entrada_test.php
require_once __DIR__ . '/../src/bootstrap.php';

function auth_user_id() { return 1; }
function check($condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
class PurchaseTestPdo extends PDO { public function __construct() {} }
class PurchaseTestRepository extends App\Repositories\CompraEntradaRepository {
    public $saved;
    public function __construct() {}
    public function create(array $cabecalho, array $itens, array $parcelas, int $usuarioId): int {
        $this->saved = compact('cabecalho', 'itens', 'parcelas');
        return 123;
    }
}
class PurchaseTestSupplier extends App\Repositories\FornecedorRepository {
    public function __construct() {}
    public function exists(int $id): bool { return $id > 0; }
}
class PurchaseTestProduct extends App\Repositories\ProdutoRepository {
    public function __construct() {}
    public function exists($id) { return $id > 0; }
}

$repository = new PurchaseTestRepository();
$service = new App\Services\CompraEntradaService(new PurchaseTestPdo(), $repository, new PurchaseTestSupplier(), new PurchaseTestProduct());
$item = ['id_produto' => 3, 'descricao' => 'Teste', 'quantidade_total' => 3, 'quantidade_loja' => 1, 'quantidade_estoque_auxiliar' => 2, 'custo_unitario' => 10, 'desconto_valor' => 5, 'subtotal_item' => 25];
$payload = ['fornecedor_id' => 1, 'numero_nota' => 'TESTE', 'data_emissao' => '2026-09-24', 'data_entrada' => '2026-09-24', 'condicao_pagamento' => 'vista', 'valor_frete' => 2, 'valor_desconto' => 1, 'total_nota' => 26, 'itens' => [$item], 'parcelas' => [['vencimento' => '2026-09-24', 'valor' => 26]]];
check($service->createFromPayload($payload)['status_code'] === 201, 'Discounted purchase should save');
check($repository->saved['itens'][0]['desconto_valor'] === 5.0, 'Item discount must be persisted');
check($repository->saved['cabecalho']['subtotal_itens'] === 25.0, 'Net subtotal must subtract the discount once');
check($repository->saved['cabecalho']['total_nota'] === 26.0, 'Charges and additional discount must compose total');

foreach ([['desconto_valor', -1], ['desconto_valor', 31], ['quantidade_total', 0], ['quantidade_loja', -1], ['quantidade_loja', 2], ['custo_unitario', 0], ['subtotal_item', 30]] as [$field, $value]) {
    $invalid = $payload;
    $invalid['itens'][0][$field] = $value;
    check($service->createFromPayload($invalid)['status_code'] === 422, 'Must reject invalid ' . $field);
}
$invalid = $payload;
$invalid['parcelas'][0]['valor'] = 30;
check($service->createFromPayload($invalid)['status_code'] === 422, 'Must reject stale installments');

$legacy = $payload;
unset($legacy['itens'][0]['desconto_valor']);
$legacy['itens'][0]['subtotal_item'] = 30;
$legacy['total_nota'] = $legacy['parcelas'][0]['valor'] = 31;
check($service->createFromPayload($legacy)['status_code'] === 201, 'Old payload without item discount must work');

$ordered = $payload;
$ordered['itens'] = [$item, array_merge($item, ['id_produto' => 1])];
$ordered['total_nota'] = $ordered['parcelas'][0]['valor'] = 51;
check($service->createFromPayload($ordered)['status_code'] === 201, 'Reordered items should save');
check(array_column($repository->saved['itens'], 'id_produto') === [3, 1], 'Selected order must reach persistence');

$fractional = $payload;
$fractional['itens'][0] = array_merge($item, ['quantidade_total' => '1,125', 'quantidade_loja' => '0,125', 'quantidade_estoque_auxiliar' => 1, 'custo_unitario' => '26,3250', 'desconto_valor' => '0,62', 'subtotal_item' => '29,00']);
$fractional['total_nota'] = $fractional['parcelas'][0]['valor'] = 30;
check($service->createFromPayload($fractional)['status_code'] === 201, 'Fractional quantity and Brazilian currency must work');
echo "OK: purchase totals, item discounts, validation, rounding, legacy payload and order.\n";
