<?php

namespace App\Services;

use App\Repositories\DespesaRepository;
use App\Repositories\FornecedorRepository;
use App\Repositories\ProdutoRepository;
use App\Repositories\UsuarioRepository;
use Throwable;

class DespesaService
{
    private DespesaRepository $repository;
    private FornecedorRepository $fornecedorRepository;
    private ProdutoRepository $produtoRepository;
    private UsuarioRepository $usuarioRepository;

    public function __construct(
        DespesaRepository $repository,
        FornecedorRepository $fornecedorRepository,
        ProdutoRepository $produtoRepository,
        UsuarioRepository $usuarioRepository
    ) {
        $this->repository = $repository;
        $this->fornecedorRepository = $fornecedorRepository;
        $this->produtoRepository = $produtoRepository;
        $this->usuarioRepository = $usuarioRepository;
    }

    public function buildFormData(): array
    {
        return [
            'fornecedores' => $this->fornecedorRepository->listForPurchase(),
            'produtos' => $this->produtoRepository->search([], 600),
            'ordens' => $this->repository->listOrdensServico('', 80),
            'compradores' => $this->usuarioRepository->listActiveForSellerAssignment(),
        ];
    }

    public function saveFromPayload(array $dados, int $despesaId = 0): array
    {
        $fornecedorId = (int) ($dados['fornecedor_id'] ?? 0);
        $ordemServicoId = (int) ($dados['ordem_servico_id'] ?? 0);
        $tipoDocumento = trim((string) ($dados['tipo_documento'] ?? 'Recibo'));
        $numeroDocumento = trim((string) ($dados['numero_documento'] ?? ''));
        $dataEmissao = trim((string) ($dados['data_emissao'] ?? ''));
        $dataDespesa = trim((string) ($dados['data_despesa'] ?? date('Y-m-d')));
        $retroativaAtiva = !empty($dados['data_retroativa_ativa']);
        $condicaoPagamento = trim((string) ($dados['condicao_pagamento'] ?? 'vista'));
        $compradorId = (int) ($dados['comprador_id'] ?? auth_user_id() ?? 0);
        $responsavelCusto = strtolower(trim((string) ($dados['responsavel_custo'] ?? 'empresa')));
        $reembolsoFuncionario = !empty($dados['reembolso_funcionario']);
        $reembolsoFuncionarioNome = trim((string) ($dados['reembolso_funcionario_nome'] ?? ''));
        $itens = is_array($dados['itens'] ?? null) ? $dados['itens'] : [];
        $parcelas = is_array($dados['parcelas'] ?? null) ? $dados['parcelas'] : [];

        if ($fornecedorId <= 0 || !$this->fornecedorRepository->exists($fornecedorId)) {
            return $this->error(422, 'Fornecedor invalido para a despesa.');
        }
        if ($numeroDocumento === '') {
            return $this->error(422, 'Informe o numero do documento.');
        }
        if ($tipoDocumento === '') {
            return $this->error(422, 'Informe o tipo do documento.');
        }
        if (!$this->isValidDate($dataDespesa) || ($dataEmissao !== '' && !$this->isValidDate($dataEmissao))) {
            return $this->error(422, 'Datas invalidas na despesa.');
        }
        $hoje = date('Y-m-d');
        if ($dataDespesa > $hoje) {
            return $this->error(422, 'A data da despesa nao pode ser futura.');
        }
        if ($dataDespesa < $hoje && !$retroativaAtiva) {
            return $this->error(422, 'Ative a data retroativa para salvar despesa em data anterior.');
        }
        if ($ordemServicoId > 0 && !$this->repository->ordemServicoExists($ordemServicoId)) {
            return $this->error(422, 'Ordem de servico informada nao existe.');
        }
        if (!in_array($condicaoPagamento, ['vista', 'parcelado'], true)) {
            return $this->error(422, 'Condicao de pagamento invalida.');
        }
        if (!in_array($responsavelCusto, ['empresa', 'cliente'], true)) {
            return $this->error(422, 'Responsavel pelo custo invalido.');
        }
        if ($reembolsoFuncionario && $reembolsoFuncionarioNome === '') {
            return $this->error(422, 'Informe o nome do funcionario para o aviso de reembolso.');
        }
        $comprador = $compradorId > 0 ? $this->usuarioRepository->findActiveById($compradorId) : null;
        if (!$comprador) {
            return $this->error(422, 'Comprador responsavel invalido.');
        }
        if (!$itens) {
            return $this->error(422, 'Informe ao menos um item de despesa.');
        }
        if (!$parcelas) {
            return $this->error(422, 'Informe ao menos uma parcela.');
        }

        $itensNormalizados = [];
        $subtotal = 0.0;
        foreach ($itens as $index => $item) {
            $normalizado = $this->normalizeItem(is_array($item) ? $item : [], $index);
            if (isset($normalizado['error'])) {
                return $normalizado['error'];
            }
            $subtotal += $normalizado['subtotal'];
            $itensNormalizados[] = $normalizado;
        }

        $subtotal = round($subtotal, 2);
        $frete = round($this->toDecimal($dados['frete'] ?? 0), 2);
        $desconto = round($this->toDecimal($dados['desconto'] ?? 0), 2);
        $acrescimo = round($this->toDecimal($dados['acrescimo'] ?? 0), 2);
        $outrasDespesas = round($this->toDecimal($dados['outras_despesas'] ?? 0), 2);
        $valorTotalInformado = round($this->toDecimal($dados['valor_total'] ?? 0), 2);
        $valorTotal = round($subtotal - $desconto + $frete + $acrescimo + $outrasDespesas, 2);

        if ($valorTotal <= 0) {
            return $this->error(422, 'O total da despesa precisa ser maior que zero.');
        }
        if (!$this->almostEquals($valorTotal, $valorTotalInformado, 0.05)) {
            return $this->error(422, 'O total da despesa nao confere com os itens e totais.');
        }

        $parcelasNormalizadas = [];
        $somaParcelas = 0.0;
        foreach ($parcelas as $index => $parcela) {
            $normalizada = $this->normalizeParcela(is_array($parcela) ? $parcela : [], $index, count($parcelas), $valorTotal);
            if (isset($normalizada['error'])) {
                return $normalizada['error'];
            }
            $somaParcelas += $normalizada['valor'];
            $parcelasNormalizadas[] = $normalizada;
        }
        if (!$this->almostEquals(round($somaParcelas, 2), $valorTotal, 0.05)) {
            return $this->error(422, 'A soma das parcelas difere do total da despesa.');
        }

        $usuarioId = (int) (auth_user_id() ?? 0) ?: null;
        $despesa = [
            'fornecedor_id' => $fornecedorId,
            'ordem_servico_id' => $ordemServicoId > 0 ? $ordemServicoId : null,
            'tipo_documento' => $tipoDocumento,
            'numero_documento' => $numeroDocumento,
            'data_emissao' => $dataEmissao !== '' ? $dataEmissao : null,
            'data_despesa' => $dataDespesa,
            'condicao_pagamento' => $condicaoPagamento,
            'subtotal' => $subtotal,
            'frete' => $frete,
            'desconto' => $desconto,
            'acrescimo' => $acrescimo,
            'outras_despesas' => $outrasDespesas,
            'valor_total' => $valorTotal,
            'observacoes' => trim((string) ($dados['observacoes'] ?? '')) ?: null,
            'responsavel_custo' => $responsavelCusto,
            'reembolso_funcionario' => $reembolsoFuncionario ? 1 : 0,
            'reembolso_funcionario_nome' => $reembolsoFuncionario ? $reembolsoFuncionarioNome : null,
            'status' => 'confirmada',
            'comprador_id' => (int) $comprador['id_usuario'],
            'comprador_nome' => (string) $comprador['nome_exibicao'],
            'criado_por' => $despesaId > 0 ? (int) ($dados['criado_por'] ?? $usuarioId) ?: $usuarioId : $usuarioId,
            'alterado_por' => $usuarioId,
        ];

        try {
            if ($despesaId > 0) {
                $updated = $this->repository->update($despesaId, $despesa, $itensNormalizados, $parcelasNormalizadas);
                if (!$updated) {
                    return $this->error(404, 'Despesa nao encontrada.');
                }
                return ['status_code' => 200, 'payload' => ['status' => true, 'mensagem' => 'Despesa atualizada com sucesso.', 'id_despesa' => $despesaId]];
            }

            $novoId = $this->repository->create($despesa, $itensNormalizados, $parcelasNormalizadas);
            return ['status_code' => 201, 'payload' => ['status' => true, 'mensagem' => 'Despesa salva com sucesso.', 'id_despesa' => $novoId]];
        } catch (Throwable $e) {
            error_log('Erro ao salvar despesa: ' . $e->getMessage());
            return $this->error(500, $e->getMessage() ?: 'Nao foi possivel salvar a despesa.');
        }
    }

    private function normalizeItem(array $item, int $index): array
    {
        $tipo = strtoupper(trim((string) ($item['tipo_item'] ?? '')));
        $produtoId = (int) ($item['produto_id'] ?? 0);
        $descricao = trim((string) ($item['descricao'] ?? ''));
        $quantidade = round($this->toDecimal($item['quantidade'] ?? 0), 3);
        $valorUnitario = round($this->toDecimal($item['valor_unitario'] ?? 0), 2);
        $desconto = round($this->toDecimal($item['desconto'] ?? 0), 2);
        $subtotalInformado = round($this->toDecimal($item['subtotal'] ?? 0), 2);

        if (!in_array($tipo, ['PRODUTO', 'DESCRITIVO'], true)) {
            return ['error' => $this->error(422, 'Tipo invalido no item ' . ($index + 1) . '.')];
        }
        if ($tipo === 'PRODUTO' && ($produtoId <= 0 || !$this->produtoRepository->exists($produtoId))) {
            return ['error' => $this->error(422, 'Produto invalido no item ' . ($index + 1) . '.')];
        }
        if ($tipo === 'DESCRITIVO' && $descricao === '') {
            return ['error' => $this->error(422, 'Descricao obrigatoria no item descritivo ' . ($index + 1) . '.')];
        }
        if ($quantidade <= 0 || $valorUnitario <= 0 || $desconto < 0) {
            return ['error' => $this->error(422, 'Quantidade, valor ou desconto invalido no item ' . ($index + 1) . '.')];
        }

        $subtotal = round(($quantidade * $valorUnitario) - $desconto, 2);
        if ($subtotal <= 0 || !$this->almostEquals($subtotal, $subtotalInformado, 0.05)) {
            return ['error' => $this->error(422, 'Subtotal inconsistente no item ' . ($index + 1) . '.')];
        }

        return [
            'tipo_item' => $tipo,
            'produto_id' => $tipo === 'PRODUTO' ? $produtoId : null,
            'descricao' => $descricao !== '' ? $descricao : null,
            'quantidade' => $quantidade,
            'valor_unitario' => $valorUnitario,
            'desconto' => $desconto,
            'subtotal' => $subtotal,
            'ordem' => $index + 1,
        ];
    }

    private function normalizeParcela(array $parcela, int $index, int $qtdParcelas, float $total): array
    {
        $numero = (int) ($parcela['numero_parcela'] ?? ($index + 1));
        $vencimento = trim((string) ($parcela['vencimento'] ?? ''));
        $valor = round($this->toDecimal($parcela['valor'] ?? 0), 2);
        $tipo = trim((string) ($parcela['tipo_pagamento'] ?? 'Boleto')) ?: 'Boleto';

        if ($numero <= 0 || !$this->isValidDate($vencimento) || $valor <= 0) {
            return ['error' => $this->error(422, 'Parcela invalida na linha ' . ($index + 1) . '.')];
        }

        return [
            'numero_parcela' => $numero,
            'vencimento' => $vencimento,
            'valor' => $valor,
            'tipo_pagamento' => $tipo,
            'conta_financeira' => trim((string) ($parcela['conta_financeira'] ?? '')) ?: null,
            'centro_custo' => trim((string) ($parcela['centro_custo'] ?? '')) ?: null,
            'categoria_financeira' => trim((string) ($parcela['categoria_financeira'] ?? '')) ?: null,
            'qtd_parcelas' => max($qtdParcelas, 1),
            'total_parcelas' => $total,
        ];
    }

    private function error(int $statusCode, string $mensagem): array
    {
        return ['status_code' => $statusCode, 'payload' => ['status' => false, 'mensagem' => $mensagem]];
    }

    private function toDecimal($value): float
    {
        $text = trim((string) $value);
        if ($text === '') {
            return 0.0;
        }
        if (strpos($text, ',') !== false) {
            $text = str_replace('.', '', $text);
            $text = str_replace(',', '.', $text);
        }
        return is_numeric($text) ? (float) $text : 0.0;
    }

    private function isValidDate(string $value): bool
    {
        $date = \DateTime::createFromFormat('Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value;
    }

    private function almostEquals(float $left, float $right, float $tolerance = 0.01): bool
    {
        return abs($left - $right) <= $tolerance;
    }
}
