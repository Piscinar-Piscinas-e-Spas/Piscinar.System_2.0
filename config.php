<?php
// Este arquivo concentra configuracoes globais usadas pelo sistema inteiro.
// O foco aqui e resolver base path, auth defaults e helpers compartilhados
// sem obrigar cada pagina a reinventar essas decisoes.
// URL base opcional do projeto (ex.: /piscinar.system_2.0).
// Defina via variável de ambiente BASE_URL.
// Detectamos automaticamente o caminho-base da aplicação
// e só usamos BASE_URL fixo quando ele não conflita com a rota real.
function normalize_base_path(string $path): string
{
    $path = str_replace('\\', '/', trim($path));

    if ($path === '' || $path === '/' || $path === '.') {
        return '';
    }

    $path = '/' . trim($path, '/');

    return rtrim($path, '/');
}

function detected_base_path(): string
{
    // Faz uma leitura do path real da aplicacao comparando rota HTTP e
    // caminho fisico do projeto. Isso ajuda bastante quando o sistema
    // roda em ambientes diferentes, como raiz de dominio ou subpasta.
    $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $scriptFilename = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');
    $projectRoot = realpath(__DIR__);
    $scriptRealpath = $scriptFilename !== '' ? realpath($scriptFilename) : false;

    if ($scriptName === '' || $projectRoot === false || $scriptRealpath === false) {
        return '';
    }

    $projectRoot = str_replace('\\', '/', $projectRoot);
    $scriptDirFs = str_replace('\\', '/', dirname($scriptRealpath));

    if (strpos($scriptDirFs, $projectRoot) !== 0) {
        return '';
    }

    $relativeDir = trim(substr($scriptDirFs, strlen($projectRoot)), '/');
    $scriptDirUrl = normalize_base_path(dirname($scriptName));

    if ($relativeDir === '') {
        return $scriptDirUrl;
    }

    $suffix = '/' . trim($relativeDir, '/');

    if ($scriptDirUrl === $suffix) {
        return '';
    }

    if (str_ends_with($scriptDirUrl, $suffix)) {
        $base = substr($scriptDirUrl, 0, -strlen($suffix));
        return normalize_base_path((string) $base);
    }

    return $scriptDirUrl;
}

function script_path_matches_base(string $basePath): bool
{
    if ($basePath === '') {
        return true;
    }

    $scriptName = normalize_base_path((string) ($_SERVER['SCRIPT_NAME'] ?? ''));

    if ($scriptName === '') {
        return true;
    }

    if ($scriptName === $basePath) {
        return true;
    }

    return strpos($scriptName, $basePath . '/') === 0;
}

function configured_base_path(): string
{
    // Normaliza a configuracao vinda do ambiente antes de usar em links.
    $configured = getenv('BASE_URL');

    if ($configured === false || $configured === null) {
        return '';
    }

    return normalize_base_path((string) $configured);
}

function resolved_base_path(): string
{
    // Regra pratica: quando a configuracao fixa conflita com a rota real,
    // a rota detectada vence para evitar link quebrado.
    $detected = detected_base_path();
    $configured = configured_base_path();

    if ($configured === '') {
        return $detected;
    }

    if ($detected !== '' && $configured !== $detected) {
        return $detected;
    }

    if ($detected === '' && !script_path_matches_base($configured)) {
        return '';
    }

    return $configured;
}

define('BASE_URL', resolved_base_path());


// Habilita obrigatoriedade de login por padrão seguro.
// O sistema assume auth obrigatoria por padrao e so abre excecao
// quando o ambiente pedir isso de forma explicita.
$requireAuthRaw = getenv('REQUIRE_AUTH');
define(
    'REQUIRE_AUTH',
    ($requireAuthRaw === false || $requireAuthRaw === null || trim((string) $requireAuthRaw) === '')
        ? true
        : (bool) filter_var($requireAuthRaw, FILTER_VALIDATE_BOOLEAN)
);

// Timeout de inatividade da sessão autenticada (em segundos).
define('SESSION_TIMEOUT_SECONDS', (int) (getenv('SESSION_TIMEOUT_SECONDS') ?: 12600));

// Tempo anterior ao timeout para aviso no frontend (em segundos).
define('SESSION_EXPIRY_WARNING_SECONDS', (int) (getenv('SESSION_EXPIRY_WARNING_SECONDS') ?: 60));

// Lifetime do cookie de sessão (0 = expira ao fechar o navegador).
// Para modo excepcionalmente longo, defina SESSION_COOKIE_LIFETIME_OVERRIDE.
// O cookie de sessao continua curto por padrao.
// O override existe para caso operacional especifico.
define('SESSION_COOKIE_LIFETIME', (int) (getenv('SESSION_COOKIE_LIFETIME_OVERRIDE') ?: 0));

/**
 * Monta URLs absolutas da aplicação com BASE_URL, evitando barras duplicadas.
 */
function app_url(string $path = ''): string
{
    $base = rtrim(BASE_URL, '/');
    $path = ltrim($path, '/');

    if ($path == '') {
        return $base === '' ? '/' : $base . '/';
    }

    return ($base === '' ? '' : $base) . '/' . $path;
}

/**
 * Monta URL de asset local com versao baseada no mtime do arquivo.
 * Isso evita que navegadores mantenham JS/CSS antigo apos deploy.
 */
function app_asset_url(string $path): string
{
    $path = ltrim($path, '/');
    $url = app_url($path);
    $file = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    $version = is_file($file) ? (string) filemtime($file) : (string) time();

    return $url . (str_contains($url, '?') ? '&' : '?') . 'v=' . rawurlencode($version);
}
