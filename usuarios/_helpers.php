<?php

function usuario_perfis_disponiveis(): array
{
    return [
        'administrador' => 'Administrador',
        'gerente' => 'Gerente',
        'vendas' => 'Vendas',
        'financeiro' => 'Financeiro',
        'estoque' => 'Estoque',
        'consulta' => 'Consulta',
    ];
}

function usuario_perfil_padrao(): string
{
    return 'vendas';
}

function usuario_normalizar_perfil($perfil): string
{
    $perfil = strtolower(trim((string) $perfil));
    return array_key_exists($perfil, usuario_perfis_disponiveis()) ? $perfil : usuario_perfil_padrao();
}

function usuario_perfil_label($perfil): string
{
    $perfil = usuario_normalizar_perfil($perfil);
    $perfis = usuario_perfis_disponiveis();
    return $perfis[$perfil] ?? $perfil;
}
