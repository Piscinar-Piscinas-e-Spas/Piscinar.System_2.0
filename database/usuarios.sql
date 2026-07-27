CREATE TABLE IF NOT EXISTS usuarios (
  id_usuario INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario VARCHAR(80) NOT NULL,
  nome_exibicao VARCHAR(120) DEFAULT NULL,
  perfil VARCHAR(40) NOT NULL DEFAULT 'vendas',
  senha_hash VARCHAR(255) NOT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id_usuario),
  UNIQUE KEY uk_usuarios_usuario (usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE usuarios
  ADD COLUMN IF NOT EXISTS perfil VARCHAR(40) NOT NULL DEFAULT 'vendas' AFTER nome_exibicao;

CREATE TABLE IF NOT EXISTS usuario_reset_senha_tokens (
  id_token BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_usuario INT UNSIGNED NOT NULL,
  token_hash VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME DEFAULT NULL,
  attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
  last_attempt_at DATETIME DEFAULT NULL,
  locked_until DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_token),
  KEY idx_reset_usuario_status (id_usuario, used_at, expires_at),
  KEY idx_reset_usuario_created (id_usuario, created_at),
  CONSTRAINT fk_reset_usuario
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Este script cria apenas a estrutura.
-- Nao mantemos usuario/senha padrao em script de producao.
-- Crie o primeiro usuario pela tela administrativa ou insira manualmente
-- um senha_hash gerado com password_hash() para uma senha nova e exclusiva.
