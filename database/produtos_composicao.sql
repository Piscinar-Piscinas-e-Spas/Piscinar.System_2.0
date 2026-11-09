-- Executar uma vez na atualização, antes de publicar o código de kits/composição.
ALTER TABLE produtos ADD COLUMN IF NOT EXISTS tipo_produto VARCHAR(20) NOT NULL DEFAULT 'simples';
-- Compatibiliza o cadastro com a precisão já utilizada nas movimentações.
ALTER TABLE produtos
  MODIFY COLUMN qtdLoja DECIMAL(12,3) NULL DEFAULT 0,
  MODIFY COLUMN qtdEstoque DECIMAL(12,3) NULL DEFAULT 0,
  MODIFY COLUMN custo DECIMAL(18,4) NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS produto_composicao_lock (
  id INT PRIMARY KEY
) ENGINE=InnoDB;
INSERT IGNORE INTO produto_composicao_lock (id) VALUES (1);

CREATE TABLE IF NOT EXISTS produto_componentes (
  produto_id INT NOT NULL,
  componente_id INT NOT NULL,
  quantidade DECIMAL(12,3) NOT NULL,
  PRIMARY KEY (produto_id, componente_id),
  INDEX idx_componente (componente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Histórico independente do documento e do cadastro atual, inclusive após estorno.
CREATE TABLE IF NOT EXISTS produto_estoque_eventos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tipo_origem VARCHAR(40) NOT NULL,
  origem_id INT NOT NULL,
  origem_item_id INT NULL,
  produto_id INT NOT NULL,
  nome_snapshot VARCHAR(255) NOT NULL,
  local_estoque VARCHAR(30) NOT NULL,
  quantidade DECIMAL(12,3) NOT NULL,
  valor DECIMAL(18,4) NOT NULL,
  altera_custo TINYINT NOT NULL DEFAULT 0,
  custo_anterior DECIMAL(18,4) NOT NULL,
  custo_posterior DECIMAL(18,4) NOT NULL,
  saldo_anterior DECIMAL(12,3) NOT NULL,
  saldo_posterior DECIMAL(12,3) NOT NULL,
  ativo TINYINT NOT NULL DEFAULT 1,
  usuario_id INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  estornado_em DATETIME NULL,
  estornado_por INT NULL,
  INDEX idx_evento_origem (tipo_origem, origem_id, ativo),
  INDEX idx_evento_produto (produto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS produto_montagens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  produto_id INT NOT NULL,
  produto_nome VARCHAR(255) NOT NULL,
  acao VARCHAR(20) NOT NULL,
  quantidade DECIMAL(12,3) NOT NULL,
  local_estoque VARCHAR(30) NOT NULL,
  token CHAR(64) NOT NULL UNIQUE,
  estado VARCHAR(20) NOT NULL DEFAULT 'confirmado',
  usuario_id INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  estornado_em DATETIME NULL,
  INDEX idx_montagem_produto (produto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
