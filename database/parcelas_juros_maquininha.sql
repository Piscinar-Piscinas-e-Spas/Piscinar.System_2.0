-- Aplicar antes do código que lê/grava valor_cliente. Não altera valores existentes.
ALTER TABLE venda_parcelas
  ADD COLUMN IF NOT EXISTS valor_cliente DECIMAL(12,2) NULL AFTER valor_parcela;

ALTER TABLE servicos_parcelas
  ADD COLUMN IF NOT EXISTS valor_cliente DECIMAL(12,2) NULL AFTER valor_parcela;
