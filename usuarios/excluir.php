<?php
include '../includes/db.php';
require_login();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ' . app_url('usuarios/listar.php'));
    exit;
}

require_valid_csrf();

$idUsuario = (int) ($_POST['id_usuario'] ?? 0);

if ($idUsuario <= 0) {
    header('Location: ' . app_url('usuarios/listar.php?status=erro_exclusao'));
    exit;
}

if ((string) auth_user_id() === (string) $idUsuario) {
    header('Location: ' . app_url('usuarios/listar.php?status=self_delete'));
    exit;
}

try {
    $stmt = $pdo->prepare('DELETE FROM usuarios WHERE id_usuario = :id_usuario LIMIT 1');
    $stmt->execute([':id_usuario' => $idUsuario]);
    header('Location: ' . app_url('usuarios/listar.php?status=excluido'));
    exit;
} catch (Throwable $e) {
    header('Location: ' . app_url('usuarios/listar.php?status=erro_exclusao'));
    exit;
}
