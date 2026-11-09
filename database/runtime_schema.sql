-- Estruturas que antes eram criadas/alteradas automaticamente durante requests PHP.
-- Execute este script manualmente ao preparar ou atualizar o banco.
-- Recomendacao: fazer backup antes de rodar em producao.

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

ALTER TABLE usuario_reset_senha_tokens
  ADD COLUMN IF NOT EXISTS attempt_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER used_at,
  ADD COLUMN IF NOT EXISTS last_attempt_at DATETIME DEFAULT NULL AFTER attempt_count,
  ADD COLUMN IF NOT EXISTS locked_until DATETIME DEFAULT NULL AFTER last_attempt_at,
  ADD INDEX IF NOT EXISTS idx_reset_usuario_created (id_usuario, created_at);

ALTER TABLE usuarios
  ADD COLUMN IF NOT EXISTS perfil VARCHAR(40) NOT NULL DEFAULT 'vendas' AFTER nome_exibicao;

CREATE TABLE IF NOT EXISTS fornecedores (
  id_fornecedor INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  razao_social VARCHAR(160) NULL,
  nome_fantasia VARCHAR(160) NULL,
  nome_fornecedor VARCHAR(160) NOT NULL,
  documento VARCHAR(20) NULL,
  telefone VARCHAR(30) NULL,
  email VARCHAR(160) NULL,
  endereco TEXT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_fornecedores_fantasia (nome_fantasia),
  INDEX idx_fornecedores_razao (razao_social),
  INDEX idx_fornecedores_nome (nome_fornecedor),
  INDEX idx_fornecedores_documento (documento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE fornecedores
  ADD COLUMN IF NOT EXISTS razao_social VARCHAR(160) NULL AFTER id_fornecedor,
  ADD COLUMN IF NOT EXISTS nome_fantasia VARCHAR(160) NULL AFTER razao_social,
  ADD COLUMN IF NOT EXISTS endereco TEXT NULL AFTER email;

UPDATE fornecedores
SET
  razao_social = COALESCE(NULLIF(TRIM(razao_social), ''), nome_fornecedor),
  nome_fantasia = COALESCE(NULLIF(TRIM(nome_fantasia), ''), COALESCE(NULLIF(TRIM(razao_social), ''), nome_fornecedor))
WHERE razao_social IS NULL
   OR TRIM(razao_social) = ''
   OR nome_fantasia IS NULL
   OR TRIM(nome_fantasia) = '';

CREATE TABLE IF NOT EXISTS estoque_movimentacoes (
  id_estoque_movimentacao INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_produto INT UNSIGNED NOT NULL,
  tipo_origem VARCHAR(40) NOT NULL,
  id_origem INT UNSIGNED NULL,
  id_origem_item INT UNSIGNED NULL,
  destino_estoque VARCHAR(40) NOT NULL,
  quantidade DECIMAL(12,3) NOT NULL DEFAULT 0,
  custo_unitario DECIMAL(12,4) NOT NULL DEFAULT 0,
  saldo_anterior DECIMAL(12,3) NOT NULL DEFAULT 0,
  saldo_posterior DECIMAL(12,3) NOT NULL DEFAULT 0,
  observacao VARCHAR(255) NULL,
  id_usuario INT UNSIGNED NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mov_produto (id_produto),
  INDEX idx_mov_origem (tipo_origem, id_origem),
  INDEX idx_mov_data (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE estoque_movimentacoes
  ADD COLUMN IF NOT EXISTS tipo_origem VARCHAR(40) NOT NULL AFTER id_produto,
  ADD COLUMN IF NOT EXISTS id_origem INT UNSIGNED NULL AFTER tipo_origem,
  ADD COLUMN IF NOT EXISTS id_origem_item INT UNSIGNED NULL AFTER id_origem,
  ADD COLUMN IF NOT EXISTS destino_estoque VARCHAR(40) NOT NULL DEFAULT 'loja' AFTER id_origem_item,
  ADD COLUMN IF NOT EXISTS custo_unitario DECIMAL(12,4) NOT NULL DEFAULT 0 AFTER quantidade,
  ADD COLUMN IF NOT EXISTS saldo_anterior DECIMAL(12,3) NOT NULL DEFAULT 0 AFTER custo_unitario,
  ADD COLUMN IF NOT EXISTS saldo_posterior DECIMAL(12,3) NOT NULL DEFAULT 0 AFTER saldo_anterior,
  ADD COLUMN IF NOT EXISTS observacao VARCHAR(255) NULL AFTER saldo_posterior,
  ADD COLUMN IF NOT EXISTS id_usuario INT UNSIGNED NULL AFTER observacao,
  ADD COLUMN IF NOT EXISTS created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP AFTER id_usuario;

CREATE TABLE IF NOT EXISTS compra_entradas (
  id_compra_entrada INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_fornecedor INT UNSIGNED NOT NULL,
  numero_nota VARCHAR(60) NOT NULL,
  data_emissao DATE NOT NULL,
  data_entrada DATE NOT NULL,
  condicao_pagamento VARCHAR(20) NOT NULL DEFAULT 'vista',
  subtotal_itens DECIMAL(12,2) NOT NULL DEFAULT 0,
  valor_frete DECIMAL(12,2) NOT NULL DEFAULT 0,
  valor_desconto DECIMAL(12,2) NOT NULL DEFAULT 0,
  valor_outras_despesas DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_nota DECIMAL(12,2) NOT NULL DEFAULT 0,
  observacoes TEXT NULL,
  id_usuario_lancamento INT UNSIGNED NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'confirmada',
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_compra_fornecedor (id_fornecedor),
  INDEX idx_compra_data_entrada (data_entrada),
  INDEX idx_compra_nota (numero_nota)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS compra_entrada_itens (
  id_compra_entrada_item INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_compra_entrada INT UNSIGNED NOT NULL,
  id_produto INT UNSIGNED NOT NULL,
  descricao_snapshot VARCHAR(255) NOT NULL,
  quantidade_total DECIMAL(12,3) NOT NULL DEFAULT 0,
  quantidade_loja DECIMAL(12,3) NOT NULL DEFAULT 0,
  quantidade_estoque_auxiliar DECIMAL(12,3) NOT NULL DEFAULT 0,
  custo_unitario DECIMAL(12,4) NOT NULL DEFAULT 0,
  desconto_valor DECIMAL(12,2) NOT NULL DEFAULT 0,
  subtotal_item DECIMAL(12,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_compra_item_compra (id_compra_entrada),
  INDEX idx_compra_item_produto (id_produto),
  CONSTRAINT fk_compra_item_compra
    FOREIGN KEY (id_compra_entrada) REFERENCES compra_entradas(id_compra_entrada)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE compra_entrada_itens
  ADD COLUMN IF NOT EXISTS desconto_valor DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER custo_unitario;

CREATE TABLE IF NOT EXISTS compra_parcelas (
  id_compra_parcela INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_compra_entrada INT UNSIGNED NOT NULL,
  numero_parcela INT UNSIGNED NOT NULL,
  vencimento DATE NOT NULL,
  valor_parcela DECIMAL(12,2) NOT NULL DEFAULT 0,
  tipo_pagamento_previsto VARCHAR(80) NOT NULL DEFAULT 'Boleto',
  qtd_parcelas INT UNSIGNED NOT NULL DEFAULT 1,
  total_parcelas DECIMAL(12,2) NOT NULL DEFAULT 0,
  data_pagamento DATE NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_compra_parcela_compra (id_compra_entrada),
  INDEX idx_compra_parcela_vencimento (vencimento),
  CONSTRAINT fk_compra_parcela_compra
    FOREIGN KEY (id_compra_entrada) REFERENCES compra_entradas(id_compra_entrada)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE compra_parcelas
  ADD COLUMN IF NOT EXISTS data_pagamento DATE NULL AFTER total_parcelas;

CREATE TABLE IF NOT EXISTS despesas (
  id_despesa INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  fornecedor_id INT UNSIGNED NOT NULL,
  ordem_servico_id INT UNSIGNED NULL,
  tipo_documento VARCHAR(40) NOT NULL DEFAULT 'Recibo',
  numero_documento VARCHAR(80) NOT NULL,
  data_emissao DATE NULL,
  data_despesa DATE NOT NULL,
  condicao_pagamento VARCHAR(20) NOT NULL DEFAULT 'vista',
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
  frete DECIMAL(12,2) NOT NULL DEFAULT 0,
  desconto DECIMAL(12,2) NOT NULL DEFAULT 0,
  acrescimo DECIMAL(12,2) NOT NULL DEFAULT 0,
  outras_despesas DECIMAL(12,2) NOT NULL DEFAULT 0,
  valor_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  observacoes TEXT NULL,
  responsavel_custo VARCHAR(20) NOT NULL DEFAULT 'empresa',
  reembolso_funcionario TINYINT(1) NOT NULL DEFAULT 0,
  reembolso_funcionario_nome VARCHAR(120) NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'confirmada',
  comprador_id INT UNSIGNED NULL,
  comprador_nome VARCHAR(120) NULL,
  criado_por INT UNSIGNED NULL,
  alterado_por INT UNSIGNED NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_despesas_fornecedor (fornecedor_id),
  INDEX idx_despesas_ordem (ordem_servico_id),
  INDEX idx_despesas_data (data_despesa),
  INDEX idx_despesas_documento (numero_documento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE despesas
  ADD COLUMN IF NOT EXISTS responsavel_custo VARCHAR(20) NOT NULL DEFAULT 'empresa' AFTER observacoes,
  ADD COLUMN IF NOT EXISTS reembolso_funcionario TINYINT(1) NOT NULL DEFAULT 0 AFTER responsavel_custo,
  ADD COLUMN IF NOT EXISTS reembolso_funcionario_nome VARCHAR(120) NULL AFTER reembolso_funcionario,
  ADD COLUMN IF NOT EXISTS comprador_id INT UNSIGNED NULL AFTER status,
  ADD COLUMN IF NOT EXISTS comprador_nome VARCHAR(120) NULL AFTER comprador_id;

CREATE TABLE IF NOT EXISTS despesa_itens (
  id_despesa_item INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  despesa_id INT UNSIGNED NOT NULL,
  tipo_item ENUM('PRODUTO', 'DESCRITIVO') NOT NULL,
  produto_id INT UNSIGNED NULL,
  descricao VARCHAR(255) NULL,
  quantidade DECIMAL(12,3) NOT NULL DEFAULT 1,
  valor_unitario DECIMAL(12,2) NOT NULL DEFAULT 0,
  desconto DECIMAL(12,2) NOT NULL DEFAULT 0,
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
  ordem INT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_despesa_item_despesa (despesa_id),
  INDEX idx_despesa_item_produto (produto_id),
  CONSTRAINT fk_despesa_item_despesa
    FOREIGN KEY (despesa_id) REFERENCES despesas(id_despesa)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS despesa_parcelas (
  id_despesa_parcela INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  despesa_id INT UNSIGNED NOT NULL,
  numero_parcela INT UNSIGNED NOT NULL,
  vencimento DATE NOT NULL,
  valor_parcela DECIMAL(12,2) NOT NULL DEFAULT 0,
  tipo_pagamento VARCHAR(80) NOT NULL DEFAULT 'Boleto',
  conta_financeira VARCHAR(120) NULL,
  centro_custo VARCHAR(120) NULL,
  categoria_financeira VARCHAR(120) NULL,
  qtd_parcelas INT UNSIGNED NOT NULL DEFAULT 1,
  total_parcelas DECIMAL(12,2) NOT NULL DEFAULT 0,
  data_pagamento DATE NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_despesa_parcela_despesa (despesa_id),
  INDEX idx_despesa_parcela_vencimento (vencimento),
  CONSTRAINT fk_despesa_parcela_despesa
    FOREIGN KEY (despesa_id) REFERENCES despesas(id_despesa)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS servicos_pedidos (
  id_servico INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT UNSIGNED NULL,
  vendedor_id INT UNSIGNED NULL,
  vendedor_nome VARCHAR(120) NULL,
  estoque_processado TINYINT(1) NOT NULL DEFAULT 0,
  data_servico DATE NOT NULL,
  condicao_pagamento VARCHAR(20) NOT NULL DEFAULT 'vista',
  subtotal_produtos DECIMAL(12,2) NOT NULL DEFAULT 0,
  subtotal_microservicos DECIMAL(12,2) NOT NULL DEFAULT 0,
  desconto_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  frete_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_geral DECIMAL(12,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_servico_data (data_servico),
  INDEX idx_servico_cliente (cliente_id),
  INDEX idx_servico_vendedor (vendedor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE servicos_pedidos
  ADD COLUMN IF NOT EXISTS vendedor_id INT UNSIGNED NULL AFTER cliente_id,
  ADD COLUMN IF NOT EXISTS vendedor_nome VARCHAR(120) NULL AFTER vendedor_id,
  ADD COLUMN IF NOT EXISTS estoque_processado TINYINT(1) NOT NULL DEFAULT 0 AFTER vendedor_nome,
  ADD INDEX IF NOT EXISTS idx_servico_vendedor (vendedor_id);

CREATE TABLE IF NOT EXISTS servicos_itens (
  id_item INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  servico_id INT UNSIGNED NOT NULL,
  tipo_item ENUM('produto', 'microservico') NOT NULL,
  produto_id INT UNSIGNED NULL,
  descricao VARCHAR(255) NOT NULL,
  quantidade DECIMAL(10,2) NOT NULL DEFAULT 1,
  valor_unitario DECIMAL(12,2) NOT NULL DEFAULT 0,
  desconto_valor DECIMAL(12,2) NOT NULL DEFAULT 0,
  frete_valor DECIMAL(12,2) NOT NULL DEFAULT 0,
  origem_estoque VARCHAR(40) NULL,
  total_item DECIMAL(12,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_servicos_itens_pedido
    FOREIGN KEY (servico_id) REFERENCES servicos_pedidos(id_servico)
    ON DELETE CASCADE,
  INDEX idx_servicos_itens_tipo (tipo_item)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE servicos_itens
  ADD COLUMN IF NOT EXISTS origem_estoque VARCHAR(40) NULL AFTER frete_valor;

CREATE TABLE IF NOT EXISTS servicos_parcelas (
  id_parcela INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  servico_id INT UNSIGNED NOT NULL,
  numero_parcela INT UNSIGNED NOT NULL,
  vencimento DATE NOT NULL,
  tipo_pagamento VARCHAR(80) NOT NULL DEFAULT 'PIX',
  valor_parcela DECIMAL(12,2) NOT NULL DEFAULT 0,
  qtd_parcelas INT UNSIGNED NOT NULL DEFAULT 1,
  total_parcelas DECIMAL(12,2) NOT NULL DEFAULT 0,
  data_pagamento DATE NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_servicos_parcelas_pedido
    FOREIGN KEY (servico_id) REFERENCES servicos_pedidos(id_servico)
    ON DELETE CASCADE,
  INDEX idx_servicos_parcelas_venc (vencimento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE servicos_parcelas
  ADD COLUMN IF NOT EXISTS data_pagamento DATE NULL AFTER total_parcelas;

CREATE TABLE IF NOT EXISTS inventario_logs (
  id_inventario_log INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  local_inventario VARCHAR(40) NOT NULL,
  usuario_id INT UNSIGNED NULL,
  usuario_nome VARCHAR(160) NULL,
  quantidade_itens INT UNSIGNED NOT NULL DEFAULT 0,
  quantidade_itens_alterados INT UNSIGNED NOT NULL DEFAULT 0,
  caminho_arquivo VARCHAR(500) NOT NULL,
  nome_arquivo VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_inventario_log_data (created_at),
  INDEX idx_inventario_log_local (local_inventario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS estoque_transferencias (
  id_transferencia INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  origem_estoque VARCHAR(40) NOT NULL,
  destino_estoque VARCHAR(40) NOT NULL,
  usuario_id INT UNSIGNED NULL,
  usuario_nome VARCHAR(160) NULL,
  total_itens INT UNSIGNED NOT NULL DEFAULT 0,
  total_quantidade DECIMAL(12,3) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_transferencia_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS estoque_transferencia_itens (
  id_transferencia_item INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_transferencia INT UNSIGNED NOT NULL,
  id_produto INT UNSIGNED NOT NULL,
  produto_nome VARCHAR(255) NOT NULL,
  quantidade DECIMAL(12,3) NOT NULL DEFAULT 0,
  saldo_origem_validado DECIMAL(12,3) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_transferencia_item_transferencia (id_transferencia),
  CONSTRAINT fk_estoque_transferencia_item_transferencia
    FOREIGN KEY (id_transferencia) REFERENCES estoque_transferencias(id_transferencia)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE vendas
  ADD COLUMN IF NOT EXISTS vendedor_id INT UNSIGNED NULL AFTER id_cliente,
  ADD COLUMN IF NOT EXISTS vendedor_nome VARCHAR(120) NULL AFTER vendedor_id,
  ADD COLUMN IF NOT EXISTS estoque_processado TINYINT(1) NOT NULL DEFAULT 0 AFTER vendedor_nome,
  ADD INDEX IF NOT EXISTS idx_vendas_vendedor_id (vendedor_id);

ALTER TABLE venda_itens
  ADD COLUMN IF NOT EXISTS origem_estoque VARCHAR(40) NULL AFTER frete_valor;

ALTER TABLE venda_parcelas
  ADD COLUMN IF NOT EXISTS data_pagamento DATE NULL AFTER total_parcelas;

-- Juros da operadora: valor_cliente e informativo; valor_parcela permanece receita.
ALTER TABLE venda_parcelas
  ADD COLUMN IF NOT EXISTS valor_cliente DECIMAL(12,2) NULL AFTER valor_parcela;
ALTER TABLE servicos_parcelas
  ADD COLUMN IF NOT EXISTS valor_cliente DECIMAL(12,2) NULL AFTER valor_parcela;
