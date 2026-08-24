<?php
include '../includes/db.php';
require_login();
require_once __DIR__ . '/_helpers.php';

$idUsuario = (int) ($_GET['id'] ?? 0);
if ($idUsuario <= 0) {
    header('Location: ' . app_url('usuarios/listar.php'));
    exit;
}

$stmt = $pdo->prepare('SELECT id_usuario, usuario, nome_exibicao, perfil, ativo, created_at, updated_at FROM usuarios WHERE id_usuario = :id LIMIT 1');
$stmt->execute([':id' => $idUsuario]);
$usuarioRow = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$usuarioRow) {
    header('Location: ' . app_url('usuarios/listar.php'));
    exit;
}

include '../includes/header.php';
?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
        <h4 class="mb-0"><i class="fas fa-user me-2"></i>Detalhes do Usuario</h4>
        <div class="d-flex gap-2">
            <a href="<?= htmlspecialchars(app_url('usuarios/listar.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i>Voltar
            </a>
            <a href="<?= htmlspecialchars(app_url('usuarios/editar.php?id=' . (int) $usuarioRow['id_usuario']), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary btn-sm">
                <i class="fas fa-pen me-1"></i>Editar
            </a>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3"><div class="text-muted small">ID</div><div class="fw-semibold"><?= str_pad((string) (int) $usuarioRow['id_usuario'], 6, '0', STR_PAD_LEFT) ?></div></div>
            <div class="col-md-3"><div class="text-muted small">Usuario</div><div class="fw-semibold"><?= htmlspecialchars((string) $usuarioRow['usuario'], ENT_QUOTES, 'UTF-8') ?></div></div>
            <div class="col-md-3"><div class="text-muted small">Nome de exibição</div><div class="fw-semibold"><?= htmlspecialchars((string) ($usuarioRow['nome_exibicao'] ?: '-'), ENT_QUOTES, 'UTF-8') ?></div></div>
            <div class="col-md-3"><div class="text-muted small">Perfil</div><div><span class="badge bg-secondary"><?= htmlspecialchars(usuario_perfil_label($usuarioRow['perfil'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></div></div>
            <div class="col-md-3"><div class="text-muted small">Status</div><div><span class="badge <?= (int) $usuarioRow['ativo'] === 1 ? 'bg-success' : 'bg-danger' ?>"><?= (int) $usuarioRow['ativo'] === 1 ? 'Ativo' : 'Inativo' ?></span></div></div>
            <div class="col-md-3"><div class="text-muted small">Criado em</div><div><?= htmlspecialchars((string) ($usuarioRow['created_at'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></div></div>
            <div class="col-md-3"><div class="text-muted small">Atualizado em</div><div><?= htmlspecialchars((string) ($usuarioRow['updated_at'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></div></div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
