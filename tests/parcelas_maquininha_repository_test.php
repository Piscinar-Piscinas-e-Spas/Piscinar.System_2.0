<?php
// Local database, connection-local temporary tables only. Never writes business records.
// Run: C:\xampp\php\php.exe tests/parcelas_maquininha_repository_test.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../servicos/_infra.php';
function auth_user_id() { return 1; }
function auth_user_display_name() { return 'Teste'; }
function require_login() {}
function require_valid_csrf($token) {}
function check($ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function jurosResponse($status, array $payload): array { return ['status_code' => $status, 'payload' => $payload]; }

// Exercise the active service endpoint with injected input/connection and a returning response.
// All validation, SQL, transactions and auditing execute from the actual endpoint source.
function salvarServicoTeste(PDO $pdo, array $payload): array {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $jsonTeste = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $source = file_get_contents(__DIR__ . '/../servicos/salvar.php');
    $source = str_replace(["<?php", "include '../includes/db.php';", "require_once __DIR__ . '/_infra.php';"], '', $source);
    $source = str_replace("file_get_contents('php://input')", '$jsonTeste', $source);
    $source = str_replace('\\App\\Views\\ApiResponse::send(', 'return jurosResponse(', $source);
    return eval($source);
}
$host = getenv('DB_HOST') ?: '127.0.0.1';
check(in_array($host, ['127.0.0.1', 'localhost', '::1'], true), 'Local database required');
$pdo = new PDO('mysql:host=' . $host . ';dbname=' . (getenv('DB_NAME') ?: 'piscinar_db') . ';charset=utf8mb4', getenv('DB_USER'), getenv('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['vendas', 'venda_itens', 'venda_parcelas', 'servicos_pedidos', 'servicos_itens', 'servicos_parcelas', 'estoque_movimentacoes', 'auditoria_logs'] as $table) {
    $definition = $pdo->query('SHOW CREATE TABLE ' . $table)->fetch(PDO::FETCH_NUM)[1];
    $definition = preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $definition);
    $definition = preg_replace('/^\s*CONSTRAINT[^\n]*\n/m', '', $definition);
    $definition = preg_replace('/,\n\)/', "\n)", $definition);
    $pdo->exec($definition);
}
$pdo->exec('CREATE TEMPORARY TABLE clientes (id_cliente INT PRIMARY KEY, nome_cliente VARCHAR(80), telefone_contato VARCHAR(30), cpf_cnpj VARCHAR(30), email_contato VARCHAR(80), endereco VARCHAR(80))');
$pdo->exec('CREATE TEMPORARY TABLE usuarios (id_usuario INT PRIMARY KEY, usuario VARCHAR(80), nome_exibicao VARCHAR(80), perfil VARCHAR(30), ativo INT)');
$pdo->exec('CREATE TEMPORARY TABLE produtos (id INT PRIMARY KEY, nome VARCHAR(80), qtdLoja DECIMAL(12,3), qtdEstoque DECIMAL(12,3), custo DECIMAL(12,4), controle_estoque INT)');
$pdo->exec("INSERT INTO clientes VALUES (1, 'Cliente teste', '', '', '', '')");
$pdo->exec("INSERT INTO usuarios VALUES (1, 'teste', 'Teste', 'admin', 1)");
$pdo->exec("INSERT INTO produtos VALUES (1, 'Produto teste', 100, 100, 10, 1)");
require_once __DIR__ . '/composicao_fixture.php';
composicaoTemporaryTables($pdo);
$parcelas = [['vencimento' => '2025-06-09', 'valor' => 15900, 'tipo_pagamento' => 'PIX', 'tipo' => 'PIX']];
for ($i = 1; $i <= 10; $i++) {
    $parcelas[] = ['vencimento' => '2025-07-09', 'valor' => $i === 10 ? 2384.92 : 2384.96, 'tipo_pagamento' => 'Crédito Stone', 'tipo' => 'Crédito Stone', 'valor_cliente' => 2500];
}
$item = ['produto_id' => 1, 'descricao' => 'Produto teste', 'quantidade' => 1, 'valor_unitario' => 39749.56, 'desconto_valor' => 0, 'frete_valor' => 0, 'origem_estoque' => 'loja'];
$payload = ['cliente_id' => 1, 'vendedor_id' => 1, 'vendedor_nome' => 'Teste', 'data_venda' => '2025-06-09', 'data_servico' => '2025-06-09', 'sem_alterar_estoque' => true, 'condicao_pagamento' => 'parcelado', 'subtotal' => 39749.56, 'subtotal_produtos' => 39749.56, 'subtotal_microservicos' => 0, 'desconto_total' => 0, 'frete_total' => 0, 'total_geral' => 39749.56, 'itens' => [$item], 'itens_produto' => [$item], 'parcelas' => $parcelas];
$vendaRepo = new App\Repositories\VendaRepository($pdo);
$vendaService = new App\Services\VendaService($pdo, $vendaRepo, new App\Repositories\ClienteRepository($pdo), new App\Repositories\ProdutoRepository($pdo), new App\Repositories\UsuarioRepository($pdo));
$servicoRepo = new App\Repositories\ServicoRepository($pdo);
foreach (['venda', 'servico'] as $tipo) {
    $salvar = $tipo === 'venda' ? fn($dados) => $vendaService->createFromPayload($dados) : fn($dados) => salvarServicoTeste($pdo, $dados);
    $repo = $tipo === 'venda' ? $vendaRepo : $servicoRepo;
    $dados = $payload;
    $result = $salvar($dados);
    check($result['status_code'] === ($tipo === 'venda' ? 200 : 201), $tipo . ' create: ' . json_encode($result));
    $id = $result['payload']['id_' . $tipo];
    $details = $repo->findCompleteById($id);
    $resumo = App\Services\ParcelasMaquininha::resumo($details['parcelas']);
    check($resumo['base'] === 39749.56 && $resumo['cliente'] == 40900 && $resumo['juros'] === 1150.44, $tipo . ' persisted totals');
    check((float) $details['parcelas'][10]['valor_parcela'] === 2384.92, $tipo . ' last installment');
    check($details['parcelas'][0]['valor_cliente'] === null, $tipo . ' Pix has no interest');
    check((float) $details[$tipo]['total_geral'] === 39749.56, $tipo . ' revenue unchanged');
    $financeiro = new App\Repositories\FinanceiroRepository($pdo);
    $sourcesProperty = new ReflectionProperty($financeiro, 'sources');
    $sourcesProperty->setAccessible(true);
    $sources = $sourcesProperty->getValue($financeiro);
    $sourceKey = $tipo === 'venda' ? 'vendas' : 'servicos';
    $sourcesProperty->setValue($financeiro, [$sourceKey => $sources[$sourceKey]]);
    $series = $financeiro->getHistoricalSeriesBySource();
    check(abs(array_sum($series[$sourceKey][2025]) - 39749.56) < 0.001, $tipo . ' real financial query excludes operator interest');
    $dados['id_' . $tipo] = $id;
    $dados['parcelas'][1]['valor_cliente'] = 2510;
    check($salvar($dados)['status_code'] === 200, $tipo . ' update');
    check((float) $repo->findCompleteById($id)['parcelas'][1]['valor_cliente'] === 2510.0, $tipo . ' reload updated value');
    foreach (['below_base', 'non_credit', 'malformed', 'changed_total'] as $case) {
        $bad = $dados;
        if ($case === 'below_base') $bad['parcelas'][1]['valor_cliente'] = 2000;
        if ($case === 'non_credit') $bad['parcelas'][0]['valor_cliente'] = 16000;
        if ($case === 'malformed') $bad['parcelas'][1]['valor_cliente'] = 'not-money';
        if ($case === 'changed_total') {
            $bad['itens'][0]['valor_unitario'] = $bad['itens_produto'][0]['valor_unitario'] = 40000;
            $bad['subtotal'] = $bad['subtotal_produtos'] = $bad['total_geral'] = 40000;
        }
        check($salvar($bad)['status_code'] === 422, $tipo . ' must reject ' . $case);
        check((float) $repo->findCompleteById($id)['parcelas'][1]['valor_cliente'] === 2510.0, $tipo . ' invalid request must not change saved record');
    }
    foreach ($dados['parcelas'] as &$parcela) unset($parcela['valor_cliente']);
    unset($parcela);
    check($salvar($dados)['status_code'] === 200, $tipo . ' legacy save');
    check(!App\Services\ParcelasMaquininha::resumo($repo->findCompleteById($id)['parcelas'])['tem_juros'], $tipo . ' disabling interest persists');
}
check((int) $pdo->query("SELECT COUNT(*) FROM auditoria_logs WHERE campos_alterados LIKE '%valor_cliente%2510%'")->fetchColumn() >= 2, 'Both updates audited');
check((float) $pdo->query('SELECT SUM(valor_parcela) FROM venda_parcelas')->fetchColumn() === 39749.56, 'Sales financial principal');
check((float) $pdo->query('SELECT SUM(valor_parcela) FROM servicos_parcelas')->fetchColumn() === 39749.56, 'Service financial principal');
echo "OK: sales service/repository and active service endpoint create, update, reload, validation, legacy, audit and revenue (temporary tables).\n";
