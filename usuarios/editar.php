<?php
include '../includes/db.php';
require_login();
require_once __DIR__ . '/_helpers.php';

$idUsuario = (int) ($_GET['id'] ?? ($_POST['id_usuario'] ?? 0));
if ($idUsuario <= 0) {
    header('Location: ' . app_url('usuarios/listar.php'));
    exit;
}

$alert = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_valid_csrf();

    $usuario = trim((string) ($_POST['usuario'] ?? ''));
    $nomeExibicao = trim((string) ($_POST['nome_exibicao'] ?? ''));
    $perfil = usuario_normalizar_perfil($_POST['perfil'] ?? usuario_perfil_padrao());
    $ativo = isset($_POST['ativo']) ? 1 : 0;
    $novaSenha = (string) ($_POST['nova_senha'] ?? '');
    $confirmarSenha = (string) ($_POST['confirmar_senha'] ?? '');

    if ($usuario === '') {
        $alert = ['type' => 'danger', 'message' => 'Informe o usuario para continuar.'];
    } elseif (mb_strlen($usuario) > 80) {
        $alert = ['type' => 'danger', 'message' => 'O usuario deve ter no maximo 80 caracteres.'];
    } elseif ($nomeExibicao !== '' && mb_strlen($nomeExibicao) > 120) {
        $alert = ['type' => 'danger', 'message' => 'O nome de exibicao deve ter no maximo 120 caracteres.'];
    } elseif ($novaSenha !== '' && mb_strlen($novaSenha) < 6) {
        $alert = ['type' => 'danger', 'message' => 'A nova senha deve ter ao menos 6 caracteres.'];
    } elseif ($novaSenha !== '' && !hash_equals($novaSenha, $confirmarSenha)) {
        $alert = ['type' => 'danger', 'message' => 'A confirmacao da nova senha nao confere.'];
    } else {
        try {
            if ($novaSenha !== '') {
                $stmt = $pdo->prepare('
                    UPDATE usuarios
                    SET usuario = :usuario,
                        nome_exibicao = :nome_exibicao,
                        perfil = :perfil,
                        ativo = :ativo,
                        senha_hash = :senha_hash
                    WHERE id_usuario = :id_usuario
                    LIMIT 1
                ');
                $stmt->execute([
                    ':usuario' => $usuario,
                    ':nome_exibicao' => $nomeExibicao !== '' ? $nomeExibicao : null,
                    ':perfil' => $perfil,
                    ':ativo' => $ativo,
                    ':senha_hash' => password_hash($novaSenha, PASSWORD_DEFAULT),
                    ':id_usuario' => $idUsuario,
                ]);
            } else {
                $stmt = $pdo->prepare('
                    UPDATE usuarios
                    SET usuario = :usuario,
                        nome_exibicao = :nome_exibicao,
                        perfil = :perfil,
                        ativo = :ativo
                    WHERE id_usuario = :id_usuario
                    LIMIT 1
                ');
                $stmt->execute([
                    ':usuario' => $usuario,
                    ':nome_exibicao' => $nomeExibicao !== '' ? $nomeExibicao : null,
                    ':perfil' => $perfil,
                    ':ativo' => $ativo,
                    ':id_usuario' => $idUsuario,
                ]);
            }

            if ((string) auth_user_id() === (string) $idUsuario && isset($_SESSION['auth_user']) && is_array($_SESSION['auth_user'])) {
                $_SESSION['auth_user']['usuario'] = $usuario;
                $_SESSION['auth_user']['nome'] = $nomeExibicao !== '' ? $nomeExibicao : $usuario;
                $_SESSION['auth_user']['nome_exibicao'] = $nomeExibicao !== '' ? $nomeExibicao : null;
                $_SESSION['auth_user']['perfil'] = $perfil;
            }

            header('Location: ' . app_url('usuarios/listar.php?status=atualizado'));
            exit;
        } catch (PDOException $e) {
            $alert = [
                'type' => 'danger',
                'message' => ((int) $e->getCode() === 23000)
                    ? 'Ja existe outro usuario com este login.'
                    : 'Nao foi possivel atualizar o usuario.',
            ];
        }
    }
}

$stmt = $pdo->prepare('SELECT id_usuario, usuario, nome_exibicao, perfil, ativo FROM usuarios WHERE id_usuario = :id LIMIT 1');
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
        <h4 class="mb-0"><i class="fas fa-user-pen me-2"></i>Editar Usuario</h4>
        <a href="<?= htmlspecialchars(app_url('usuarios/listar.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i>Voltar
        </a>
    </div>
    <div class="card-body">
        <?php if (is_array($alert)): ?>
            <div class="alert alert-<?= htmlspecialchars((string) ($alert['type'] ?? 'info'), ENT_QUOTES, 'UTF-8') ?>" role="alert">
                <?= htmlspecialchars((string) ($alert['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="post" novalidate>
            <?= csrf_input() ?>
            <input type="hidden" name="id_usuario" value="<?= (int) $usuarioRow['id_usuario'] ?>">

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label" for="usuario">Usuario</label>
                    <input type="text" class="form-control" id="usuario" name="usuario" maxlength="80" value="<?= htmlspecialchars((string) $usuarioRow['usuario'], ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label" for="nome_exibicao">Nome de exibicao</label>
                    <input type="text" class="form-control" id="nome_exibicao" name="nome_exibicao" maxlength="120" value="<?= htmlspecialchars((string) ($usuarioRow['nome_exibicao'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label" for="perfil">Perfil</label>
                    <select class="form-select" id="perfil" name="perfil" required>
                        <?php $perfilAtual = usuario_normalizar_perfil($usuarioRow['perfil'] ?? usuario_perfil_padrao()); ?>
                        <?php foreach (usuario_perfis_disponiveis() as $perfilKey => $perfilLabel): ?>
                            <option value="<?= htmlspecialchars($perfilKey, ENT_QUOTES, 'UTF-8') ?>" <?= $perfilAtual === $perfilKey ? 'selected' : '' ?>>
                                <?= htmlspecialchars($perfilLabel, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 mb-3 d-flex align-items-end">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="ativo" name="ativo" value="1" <?= (int) $usuarioRow['ativo'] === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label" for="ativo">Usuario ativo</label>
                    </div>
                </div>
            </div>

            <hr>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label" for="nova_senha">Nova senha</label>
                    <input type="password" class="form-control" id="nova_senha" name="nova_senha" minlength="6" autocomplete="new-password">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label" for="confirmar_senha">Confirmar nova senha</label>
                    <input type="password" class="form-control" id="confirmar_senha" name="confirmar_senha" minlength="6" autocomplete="new-password">
                </div>
            </div>

            <div class="d-flex justify-content-between gap-2 flex-wrap">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-1"></i>Salvar alteracoes
                </button>
            </div>
        </form>

        <form method="post" action="<?= htmlspecialchars(app_url('usuarios/excluir.php'), ENT_QUOTES, 'UTF-8') ?>" class="mt-3" onsubmit="return confirm('Excluir este usuario? Esta acao nao pode ser desfeita.');">
            <?= csrf_input() ?>
            <input type="hidden" name="id_usuario" value="<?= (int) $usuarioRow['id_usuario'] ?>">
            <button type="submit" class="btn btn-outline-danger" <?= (string) auth_user_id() === (string) $usuarioRow['id_usuario'] ? 'disabled' : '' ?>>
                <i class="fas fa-trash me-1"></i>Excluir usuario
            </button>
        </form>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
