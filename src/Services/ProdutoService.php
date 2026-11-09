<?php

namespace App\Services;

use App\Repositories\ProdutoRepository;
use App\Views\AlertRenderer;
use Throwable;

class ProdutoService
{
    private $repository;

    public function __construct(ProdutoRepository $repository)
    {
        $this->repository = $repository;
    }

    public function defaultData()
    {
        return [
            'tipo_produto' => 'simples',
            'versao_produto' => '',
            'componentes' => [],
            'nome' => '',
            'custo' => '',
            'preco1' => '',
            'preco2' => '',
            'qtdLoja' => '',
            'qtdEstoque' => '',
            'controle_estoque' => 1,
            'estoque_minimo' => '',
            'ponto_compra' => '',
            'grupo' => '',
            'subgrupo' => '',
            'marca' => '',
            'observacoes' => '',
            'produto_origem_id' => '',
            'confirmar_produto_similar' => '',
        ];
    }

    public function normalize(array $input)
    {
        $data = [
            'tipo_produto' => (string) ($input['tipo_produto'] ?? 'simples'),
            'versao_produto' => (string) ($input['versao_produto'] ?? ''),
            'componentes' => is_array($input['componentes'] ?? null) ? $input['componentes'] : [],
            'nome' => trim((string) ($input['nome'] ?? '')),
            'custo' => $this->toDecimal($input['custo'] ?? 0),
            'preco1' => $this->toDecimal($input['preco1'] ?? 0),
            'preco2' => $this->toDecimal($input['preco2'] ?? 0),
            'qtdLoja' => $this->toDecimal($input['qtdLoja'] ?? 0),
            'qtdEstoque' => $this->toDecimal($input['qtdEstoque'] ?? 0),
            'controle_estoque' => isset($input['controle_estoque']) ? 1 : 0,
            'estoque_minimo' => $this->nullableInt($input['estoque_minimo'] ?? ''),
            'ponto_compra' => $this->nullableInt($input['ponto_compra'] ?? ''),
            'grupo' => $this->requiredTrim($input['grupo'] ?? ''),
            'subgrupo' => $this->requiredTrim($input['subgrupo'] ?? ''),
            'marca' => $this->requiredTrim($input['marca'] ?? ''),
            'observacoes' => $this->requiredTrim($input['observacoes'] ?? ''),
            'produto_origem_id' => $this->nullableInt($input['produto_origem_id'] ?? ''),
            'confirmar_produto_similar' => !empty($input['confirmar_produto_similar']) ? 1 : 0,
        ];

        if ($data['tipo_produto'] === 'kit') {
            $data['controle_estoque'] = 0;
            $data['qtdLoja'] = 0;
            $data['qtdEstoque'] = 0;
        }

        if ($data['controle_estoque'] === 0) {
            $data['estoque_minimo'] = null;
            $data['ponto_compra'] = null;
        }

        return $data;
    }

    public function validate(array $produto)
    {
        if (!in_array($produto['tipo_produto'], ['simples', 'kit', 'composto'], true)) {
            return AlertRenderer::make('danger', 'Tipo de produto inválido.');
        }
        if ($produto['tipo_produto'] === 'composto' && !$produto['controle_estoque']) {
            return AlertRenderer::make('danger', 'Produto composto precisa de controle de estoque.');
        }
        foreach (['custo', 'preco1', 'preco2'] as $field) {
            if (!is_finite($produto[$field]) || $produto[$field] < 0) {
                return AlertRenderer::make('danger', 'Custos e preços devem ser valores não negativos válidos.');
            }
        }
        foreach (['qtdLoja', 'qtdEstoque'] as $field) {
            if (!is_finite($produto[$field]) || $produto[$field] < 0 || $produto[$field] > 999999999 || abs($produto[$field] - round($produto[$field], 3)) > 0.000001) {
                return AlertRenderer::make('danger', 'Informe saldos não negativos com até 3 casas decimais.');
            }
        }
        if ($produto['nome'] === '') {
            return AlertRenderer::make('danger', 'O nome do produto e obrigatorio.');
        }

        if ($produto['preco1'] <= 0) {
            return AlertRenderer::make('danger', 'O preco 1 deve ser maior que zero.');
        }

        if ($produto['controle_estoque'] === 1 && ($produto['estoque_minimo'] === null || $produto['estoque_minimo'] < 0)) {
            return AlertRenderer::make('danger', 'Com controle de estoque ativo, o estoque minimo e obrigatorio e deve ser maior ou igual a zero.');
        }

        return null;
    }

    public function create(array $input)
    {
        $produto = $this->normalize($input);
        $alert = $this->validate($produto);

        if ($alert) {
            return ['ok' => false, 'alert' => $alert, 'data' => $produto];
        }

        try {
            $alert = $this->validateDuplicateName($produto);
            if ($alert) {
                return ['ok' => false, 'alert' => $alert, 'data' => $produto];
            }

            unset($produto['produto_origem_id'], $produto['confirmar_produto_similar']);
            $this->repository->create($produto);
            return [
                'ok' => true,
                'alert' => $this->makeProductAlert('success', 'Produto cadastrado com sucesso!', 'products.create_success'),
                'data' => $this->defaultData(),
            ];
        } catch (DocumentStockException $e) {
            return ['ok' => false, 'alert' => AlertRenderer::make('danger', $e->getMessage()), 'data' => $produto];
        } catch (Throwable $e) {
            error_log('Erro tecnico ao cadastrar produto: ' . $e->getMessage());

            return [
                'ok' => false,
                'alert' => AlertRenderer::make('danger', 'Erro ao cadastrar produto. Tente novamente.'),
                'data' => $produto,
            ];
        }
    }

    public function update($id, array $input)
    {
        $produto = $this->normalize($input);
        $alert = $this->validate($produto);

        if ($alert) {
            return ['ok' => false, 'alert' => $alert, 'data' => $produto];
        }

        try {
            unset($produto['produto_origem_id'], $produto['confirmar_produto_similar']);
            $this->repository->update($id, $produto);
            return ['ok' => true, 'alert' => null, 'data' => $produto];
        } catch (DocumentStockException $e) {
            return ['ok' => false, 'alert' => AlertRenderer::make('danger', $e->getMessage()), 'data' => $produto];
        } catch (Throwable $e) {
            error_log('Erro ao atualizar produto: ' . $e->getMessage());

            return [
                'ok' => false,
                'alert' => AlertRenderer::make('danger', 'Erro ao atualizar produto. Tente novamente.'),
                'data' => $produto,
            ];
        }
    }

    private function toDecimal($value)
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

    private function toInt($value)
    {
        return (int) $value;
    }

    private function nullableInt($value)
    {
        $text = trim((string) $value);
        return $text === '' ? null : (int) $text;
    }

    private function requiredTrim($value)
    {
        return trim((string) $value);
    }

    private function validateDuplicateName(array $produto)
    {
        $nomeNovo = (string) ($produto['nome'] ?? '');
        $nomeNovoComparavel = $this->normalizeProductNameForComparison($nomeNovo);

        if ($nomeNovoComparavel === '') {
            return null;
        }

        $confirmado = !empty($produto['confirmar_produto_similar']);

        foreach ($this->repository->listNameCandidates() as $existente) {
            $nomeExistente = (string) ($existente['nome'] ?? '');
            $nomeExistenteComparavel = $this->normalizeProductNameForComparison($nomeExistente);

            if ($nomeExistenteComparavel === '') {
                continue;
            }

            if ($nomeNovoComparavel === $nomeExistenteComparavel) {
                return $this->makeProductAlert(
                    'danger',
                    'Altere o nome do produto. Diferencas apenas de espaco, acento ou pontuacao nao sao suficientes para duplicar um cadastro.',
                    'products.duplicate_blocked',
                    [
                        'duplicate_match_id' => (int) ($existente['id'] ?? 0),
                        'duplicate_match_name' => $nomeExistente,
                    ]
                );
            }

            if ($this->isSimilarProductName($nomeNovo, $nomeExistente)) {
                if (!$confirmado) {
                    return $this->makeProductAlert(
                        'warning',
                        'Este produto parece muito parecido com "' . $nomeExistente . '". Confirme se deseja cadastrar mesmo assim.',
                        'products.similar_confirmation_required',
                        [
                            'requires_confirmation' => true,
                            'duplicate_match_id' => (int) ($existente['id'] ?? 0),
                            'duplicate_match_name' => $nomeExistente,
                            'numeric_difference' => $this->hasNumericDifference($nomeNovo, $nomeExistente),
                        ]
                    );
                }
            }
        }

        return null;
    }

    private function normalizeProductNameForComparison(string $nome): string
    {
        $nome = trim($nome);

        if (function_exists('iconv')) {
            $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome);
            if ($transliterated !== false) {
                $nome = $transliterated;
            }
        }

        $nome = strtolower($nome);
        $nome = preg_replace('/[[:punct:]]+/', '', $nome);
        $nome = preg_replace('/\s+/', ' ', (string) $nome);

        return trim((string) $nome);
    }

    private function isSimilarProductName(string $novo, string $existente): bool
    {
        $novoComparavel = $this->normalizeProductNameForComparison($novo);
        $existenteComparavel = $this->normalizeProductNameForComparison($existente);

        if ($novoComparavel === '' || $existenteComparavel === '') {
            return false;
        }

        similar_text($novoComparavel, $existenteComparavel, $percentual);

        return $percentual >= 86;
    }

    private function hasNumericDifference(string $novo, string $existente): bool
    {
        preg_match_all('/\d+(?:[.,\/]\d+)?/', $novo, $numerosNovo);
        preg_match_all('/\d+(?:[.,\/]\d+)?/', $existente, $numerosExistente);

        return ($numerosNovo[0] ?? []) !== ($numerosExistente[0] ?? []);
    }

    private function makeProductAlert(string $type, string $message, string $voiceCode, array $extra = []): array
    {
        return array_merge(AlertRenderer::make($type, $message), [
            'voice' => [
                'screen' => 'products',
                'type' => $type,
                'text' => $message,
                'code' => $voiceCode,
            ],
        ], $extra);
    }
}
