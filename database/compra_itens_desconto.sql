-- Desconto em reais sobre o total da linha. Itens antigos permanecem sem desconto.
ALTER TABLE compra_entrada_itens
  ADD COLUMN IF NOT EXISTS desconto_valor DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER custo_unitario;
