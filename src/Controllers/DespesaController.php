<?php

namespace App\Controllers;

use App\Repositories\DespesaRepository;
use App\Repositories\FornecedorRepository;
use App\Repositories\ProdutoRepository;
use App\Repositories\UsuarioRepository;
use App\Services\DespesaService;
use PDO;

class DespesaController
{
    private DespesaRepository $repository;
    private DespesaService $service;

    public function __construct(PDO $pdo)
    {
        $this->repository = new DespesaRepository($pdo);
        $this->service = new DespesaService(
            $this->repository,
            new FornecedorRepository($pdo),
            new ProdutoRepository($pdo),
            new UsuarioRepository($pdo)
        );
    }

    public function formData(): array
    {
        return $this->service->buildFormData();
    }

    public function saveFromPayload(array $payload, int $despesaId = 0): array
    {
        return $this->service->saveFromPayload($payload, $despesaId);
    }

    public function list(array $filters, int $page = 1, int $perPage = 15): array
    {
        return $this->repository->list($filters, $page, $perPage);
    }

    public function findCompleteById(int $despesaId): ?array
    {
        return $this->repository->findCompleteById($despesaId);
    }

    public function listOrdensServico(string $term = ''): array
    {
        return $this->repository->listOrdensServico($term);
    }

    public function delete(int $despesaId): bool
    {
        return $this->repository->delete($despesaId);
    }
}
