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
