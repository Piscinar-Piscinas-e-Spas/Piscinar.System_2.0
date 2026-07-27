<?php
include '../includes/db.php';
require_login();
require_once __DIR__ . '/_helpers.php';

$termo = trim((string) ($_GET['termo'] ?? ''));
$perfilFiltro = usuario_normalizar_perfil($_GET['perfil'] ?? '');
$statusFiltro = (string) ($_GET['status_usuario'] ?? 'todos');
$feedback = (string) ($_GET['status'] ?? '');

$where = [];
$params = [];

if ($termo !== '') {
    $where[] = '(usuario LIKE :termo OR nome_exibicao LIKE :termo)';
    $params[':termo'] = '%' . $termo . '%';
}

if (array_key_exists((string) ($_GET['perfil'] ?? ''), usuario_perfis_disponiveis())) {
    $where[] = 'perfil = :perfil';
    $params[':perfil'] = $perfilFiltro;
} else {
    $perfilFiltro = '';
}

if ($statusFiltro === 'ativos') {
    $where[] = 'ativo = 1';
} elseif ($statusFiltro === 'inativos') {
    $where[] = 'ativo = 0';
} else {
    $statusFiltro = 'todos';
}

$sql = 'SELECT id_usuario, usuario, nome_exibicao, perfil, ativo, created_at, updated_at FROM usuarios';
if ($where !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY ativo DESC, COALESCE(NULLIF(TRIM(nome_exibicao), ""), usuario) ASC, usuario ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

$feedbackMessages = [
    'criado' => ['success', 'Usuario cadastrado com sucesso.'],
    'atualizado' => ['success', 'Usuario atualizado com sucesso.'],
    'excluido' => ['success', 'Usuario excluido com sucesso.'],
    'erro_exclusao' => ['danger', 'Nao foi possivel excluir o usuario.'],
    'self_delete' => ['warning', 'Voce nao pode excluir o proprio usuario logado.'],
];

include '../includes/header.php';
?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
        <div>
            <h4 class="mb-0"><i class="fas fa-users-cog me-2"></i>Usuarios</h4>
            <small class="text-muted">Gerencie acessos, status e perfil cadastral.</small>
        </div>
        <a href="<?= htmlspecialchars(app_url('usuarios/cadastrar.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary">
            <i class="fas fa-user-plus me-1"></i>Novo usuario
        </a>
    </div>
    <div class="card-body">
        <?php if (isset($feedbackMessages[$feedback])): ?>
            <div class="alert alert-<?= htmlspecialchars($feedbackMessages[$feedback][0], ENT_QUOTES, 'UTF-8') ?>" role="alert">
                <?= htmlspecialchars($feedbackMessages[$feedback][1], ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="get" class="row g-3 align-items-end mb-4">
            <div class="col-md-5">
                <label class="form-label" for="termo">Buscar</label>
                <input type="text" class="form-control" id="termo" name="termo" value="<?= htmlspecialchars($termo, ENT_QUOTES, 'UTF-8') ?>" placeholder="Usuario ou nome">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="perfil">Perfil</label>
                <select class="form-select" id="perfil" name="perfil">
                    <option value="">Todos</option>
                    <?php foreach (usuario_perfis_disponiveis() as $perfilKey => $perfilLabel): ?>
                        <option value="<?= htmlspecialchars($perfilKey, ENT_QUOTES, 'UTF-8') ?>" <?= $perfilFiltro === $perfilKey ? 'selected' : '' ?>>
                            <?= htmlspecialchars($perfilLabel, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="status_usuario">Status</label>
                <select class="form-select" id="status_usuario" name="status_usuario">
                    <option value="todos" <?= $statusFiltro === 'todos' ? 'selected' : '' ?>>Todos</option>
                    <option value="ativos" <?= $statusFiltro === 'ativos' ? 'selected' : '' ?>>Ativos</option>
                    <option value="inativos" <?= $statusFiltro === 'inativos' ? 'selected' : '' ?>>Inativos</option>
                </select>
            </div>
            <div class="col-md-2 d-grid">
                <button type="submit" class="btn btn-outline-primary">
                    <i class="fas fa-filter me-1"></i>Filtrar
                </button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Usuario</th>
                        <th>Nome</th>
                        <th>Perfil</th>
                        <th>Status</th>
                        <th>Atualizado em</th>
                        <th class="text-end">Acoes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($usuarios === []): ?>
                        <tr><td colspan="7" class="text-center text-muted">Nenhum usuario encontrado.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($usuarios as $usuarioRow): ?>
                        <tr>
                            <td><?= str_pad((string) (int) $usuarioRow['id_usuario'], 6, '0', STR_PAD_LEFT) ?></td>
                            <td class="fw-semibold"><?= htmlspecialchars((string) $usuarioRow['usuario'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($usuarioRow['nome_exibicao'] ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="badge bg-secondary"><?= htmlspecialchars(usuario_perfil_label($usuarioRow['perfil'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td>
                                <span class="badge <?= (int) $usuarioRow['ativo'] === 1 ? 'bg-success' : 'bg-danger' ?>">
                                    <?= (int) $usuarioRow['ativo'] === 1 ? 'Ativo' : 'Inativo' ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars((string) ($usuarioRow['updated_at'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm" role="group">
                                    <a class="btn btn-outline-primary" href="<?= htmlspecialchars(app_url('usuarios/detalhes.php?id=' . (int) $usuarioRow['id_usuario']), ENT_QUOTES, 'UTF-8') ?>">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a class="btn btn-outline-secondary" href="<?= htmlspecialchars(app_url('usuarios/editar.php?id=' . (int) $usuarioRow['id_usuario']), ENT_QUOTES, 'UTF-8') ?>">
                                        <i class="fas fa-pen"></i>
                                    </a>
                                    <form method="post" action="<?= htmlspecialchars(app_url('usuarios/excluir.php'), ENT_QUOTES, 'UTF-8') ?>" class="d-inline" onsubmit="return confirm('Excluir este usuario? Esta acao nao pode ser desfeita.');">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="id_usuario" value="<?= (int) $usuarioRow['id_usuario'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" <?= (string) auth_user_id() === (string) $usuarioRow['id_usuario'] ? 'disabled' : '' ?>>
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
