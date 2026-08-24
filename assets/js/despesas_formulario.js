(function () {
  const boot = window.despesaBootstrap || {};
  const fornecedores = Array.isArray(boot.fornecedores) ? boot.fornecedores : [];
  const produtos = Array.isArray(boot.produtos) ? boot.produtos : [];
  let fornecedorSelecionadoId = Number(boot.fornecedorId || 0);
  let itens = [];
  let parcelas = [];

  const $ = (id) => document.getElementById(id);
  const number = (value) => {
    const text = String(value ?? '').trim();
    if (!text) return 0;
    const normalized = text.includes(',') ? text.replace(/\./g, '').replace(',', '.') : text;
    const parsed = Number(normalized);
    return Number.isFinite(parsed) ? parsed : 0;
  };
  const money = (value) => Number(value || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  const decimal = (value, digits = 2) => Number(value || 0).toFixed(digits);
  const onlyId = (value) => {
    const digits = String(value || '').replace(/\D/g, '');
    return digits ? Number(digits) : 0;
  };
  const fornecedorNome = (f) => f.nome_fantasia || f.razao_social || f.nome_fornecedor || '';
  const escapeAttribute = (value) => String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/"/g, '&quot;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
  const setFeedback = (type, message) => {
    const box = $('despesaFeedback');
    box.className = `alert alert-${type}`;
    box.textContent = message;
  };
  const renderFornecedores = () => {
    const datalist = $('fornecedoresSugestoes');
    if (!datalist) return;
    datalist.innerHTML = fornecedores
      .map((fornecedor) => `<option value="${escapeAttribute(fornecedorNome(fornecedor))}"></option>`)
      .join('');
  };

  const toggleReembolsoFuncionario = () => {
    const enabled = $('reembolsoFuncionario').checked;
    $('reembolsoFuncionarioWrap').classList.toggle('d-none', !enabled);
    $('reembolsoFuncionarioNome').disabled = !enabled;
    $('reembolsoFuncionarioNome').required = enabled;
    if (!enabled) {
      $('reembolsoFuncionarioNome').value = '';
    }
  };

  const hydrateFornecedor = () => {
    const current = (fornecedorSelecionadoId > 0
      ? fornecedores.find((f) => Number(f.id_fornecedor) === Number(fornecedorSelecionadoId))
      : null)
      || fornecedores.find((f) => fornecedorNome(f) === $('fornecedorBusca').value);
    if (!current) return null;
    fornecedorSelecionadoId = Number(current.id_fornecedor);
    $('fornecedorBusca').value = fornecedorNome(current);
    $('fornecedorRazao').value = current.razao_social || current.nome_fornecedor || '';
    $('fornecedorDocumento').value = current.documento || '';
    $('fornecedorTelefone').value = current.telefone || '';
    if (window.PiscinarMasks && typeof window.PiscinarMasks.applyTelefoneMask === 'function') {
      window.PiscinarMasks.applyTelefoneMask($('fornecedorTelefone'));
    }
    $('fornecedorEmail').value = current.email || '';
    $('fornecedorEndereco').value = current.endereco || '';
    return current;
  };

  const montarFornecedorRapido = () => {
    const nome = $('fornecedorBusca').value.trim();
    const razao = $('fornecedorRazao').value.trim();
    const documento = $('fornecedorDocumento').value.replace(/\D/g, '');

    if (!nome && !razao) {
      setFeedback('warning', 'Informe o fornecedor ou a razao social para salvar um novo fornecedor.');
      return null;
    }

    if (documento && ![11, 14].includes(documento.length)) {
      setFeedback('warning', 'CPF ou CNPJ do fornecedor deve ter 11 ou 14 digitos.');
      return null;
    }

    return {
      csrf_token: boot.csrfToken,
      razao_social: razao || nome,
      nome_fantasia: nome || razao,
      documento,
      telefone: $('fornecedorTelefone').value.trim(),
      email: $('fornecedorEmail').value.trim(),
      endereco: $('fornecedorEndereco').value.trim(),
    };
  };

  const salvarFornecedorRapido = async () => {
    const payload = montarFornecedorRapido();
    if (!payload) return;

    const button = $('btnSalvarFornecedorDespesa');
    button.disabled = true;
    button.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Salvando...';

    try {
      const response = await fetch(boot.endpoints.salvarFornecedor, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(payload),
      });
      const body = await response.json();
      if (!response.ok || !body.status || !body.fornecedor) {
        throw new Error(body.mensagem || 'Não foi possível salvar o fornecedor.');
      }

      fornecedores.push(body.fornecedor);
      fornecedorSelecionadoId = Number(body.id_fornecedor);
      renderFornecedores();
      hydrateFornecedor();
      setFeedback('success', `Fornecedor #${body.id_fornecedor} salvo com sucesso.`);
    } catch (error) {
      setFeedback('danger', error.message || 'Erro ao salvar fornecedor.');
    } finally {
      button.disabled = false;
      button.innerHTML = '<i class="fas fa-building me-1"></i>Salvar fornecedor';
    }
  };

  const aplicarFornecedorPorDocumento = (event) => {
    const detail = event.detail || {};
    const data = detail.data || {};

    if (detail.tipo === 'fornecedor' && data.id_fornecedor) {
      const existing = fornecedores.find((fornecedor) => Number(fornecedor.id_fornecedor) === Number(data.id_fornecedor));
      if (!existing) {
        fornecedores.push(data);
        renderFornecedores();
      }

      fornecedorSelecionadoId = Number(data.id_fornecedor);
      hydrateFornecedor();
      setFeedback('success', 'Fornecedor encontrado e selecionado.');
      return;
    }

    if (detail.tipo === 'cliente') {
      fornecedorSelecionadoId = 0;
      setFeedback('warning', 'CNPJ encontrado apenas como cliente. Salve este cadastro como fornecedor antes de salvar a despesa.');
      return;
    }

    if (detail.source === 'api') {
      fornecedorSelecionadoId = 0;
      setFeedback('warning', 'Dados preenchidos pela BrasilAPI. Salve o fornecedor antes de salvar a despesa.');
    }
  };

  const findProduto = (nameOrId) => {
    const id = Number(nameOrId);
    return produtos.find((p) => Number(p.id) === id) || produtos.find((p) => String(p.nome || '') === String(nameOrId || ''));
  };

  const totalItens = () => itens.reduce((sum, item) => sum + Number(item.subtotal || 0), 0);
  const totalGeral = () => Math.round((totalItens() - number($('desconto').value) + number($('frete').value) + number($('acrescimo').value) + number($('outrasDespesas').value)) * 100) / 100;

  const renderItens = () => {
    const body = $('itensDespesaTable').querySelector('tbody');
    body.innerHTML = itens.map((item, index) => `
      <tr>
        <td>${index + 1}</td>
        <td>${item.tipo_item}</td>
        <td>${item.tipo_item === 'PRODUTO' ? item.produto_nome : item.descricao}</td>
        <td>${Number(item.quantidade).toLocaleString('pt-BR', { minimumFractionDigits: 3 })}</td>
        <td>${money(item.valor_unitario)}</td>
        <td>${money(item.desconto)}</td>
        <td>${money(item.subtotal)}</td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-item="${index}"><i class="fas fa-trash"></i></button></td>
      </tr>`).join('');
    $('subtotalLabel').textContent = money(totalItens());
    $('totalLabel').textContent = money(totalGeral());
  };

  const renderParcelas = () => {
    const body = $('parcelasTable').querySelector('tbody');
    body.innerHTML = parcelas.map((parcela, index) => `
      <tr>
        <td>${index + 1}</td>
        <td><input type="date" class="form-control form-control-sm" value="${parcela.vencimento}" data-parcela-field="vencimento" data-index="${index}"></td>
        <td><input type="text" class="form-control form-control-sm" value="${Number(parcela.valor).toFixed(2).replace('.', ',')}" data-parcela-field="valor" data-index="${index}"></td>
        <td><input type="text" class="form-control form-control-sm" value="${parcela.tipo_pagamento || 'Boleto'}" data-parcela-field="tipo_pagamento" data-index="${index}"></td>
        <td><input type="text" class="form-control form-control-sm" value="${parcela.conta_financeira || ''}" data-parcela-field="conta_financeira" data-index="${index}"></td>
        <td><input type="text" class="form-control form-control-sm mb-1" placeholder="Centro" value="${parcela.centro_custo || ''}" data-parcela-field="centro_custo" data-index="${index}"><input type="text" class="form-control form-control-sm" placeholder="Categoria" value="${parcela.categoria_financeira || ''}" data-parcela-field="categoria_financeira" data-index="${index}"></td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-parcela="${index}"><i class="fas fa-trash"></i></button></td>
      </tr>`).join('');
  };

  const gerarParcelas = () => {
    const qtd = Math.max(1, Math.min(24, Number($('qtdParcelas').value || 1)));
    const total = totalGeral();
    const base = Math.floor((total / qtd) * 100) / 100;
    let restante = Math.round(total * 100);
    parcelas = Array.from({ length: qtd }, (_, index) => {
      const valorCentavos = index === qtd - 1 ? restante : Math.round(base * 100);
      restante -= valorCentavos;
      const due = new Date(`${$('dataDespesa').value || boot.hoje}T12:00:00`);
      due.setMonth(due.getMonth() + index);
      return {
        numero_parcela: index + 1,
        vencimento: due.toISOString().slice(0, 10),
        valor: valorCentavos / 100,
        tipo_pagamento: 'Boleto',
        conta_financeira: '',
        centro_custo: '',
        categoria_financeira: '',
      };
    });
    renderParcelas();
  };

  $('fornecedorBusca').addEventListener('input', () => {
    fornecedorSelecionadoId = 0;
  });
  $('fornecedorBusca').addEventListener('change', hydrateFornecedor);
  if ($('btnSalvarFornecedorDespesa')) {
    $('btnSalvarFornecedorDespesa').addEventListener('click', salvarFornecedorRapido);
  }
  document.addEventListener('piscinar:cnpj-found', aplicarFornecedorPorDocumento);
  $('dataRetroativa').addEventListener('change', () => {
    $('dataDespesa').readOnly = !$('dataRetroativa').checked;
  });
  document.querySelectorAll('.js-total').forEach((input) => input.addEventListener('input', renderItens));

  $('btnAdicionarItem').addEventListener('click', () => {
    const tipo = $('tipoItem').value;
    const produto = tipo === 'PRODUTO' ? findProduto($('itemBusca').value) : null;
    const quantidade = number($('itemQtd').value);
    const valorUnitario = number($('itemValor').value);
    const desconto = number($('itemDesconto').value);
    const subtotal = Math.round(((quantidade * valorUnitario) - desconto) * 100) / 100;
    if (tipo === 'PRODUTO' && !produto) return setFeedback('warning', 'Selecione um produto cadastrado.');
    if (tipo === 'DESCRITIVO' && !$('itemBusca').value.trim()) return setFeedback('warning', 'Informe a descrição do item.');
    if (quantidade <= 0 || valorUnitario <= 0 || subtotal <= 0) return setFeedback('warning', 'Quantidade, valor e subtotal devem ser maiores que zero.');
    itens.push({
      tipo_item: tipo,
      produto_id: produto ? Number(produto.id) : null,
      produto_nome: produto ? produto.nome : '',
      descricao: tipo === 'DESCRITIVO' ? $('itemBusca').value.trim() : null,
      quantidade,
      valor_unitario: valorUnitario,
      desconto,
      subtotal,
    });
    $('itemBusca').value = '';
    $('itemQtd').value = '1';
    $('itemValor').value = '0,00';
    $('itemDesconto').value = '0,00';
    renderItens();
  });

  document.addEventListener('click', (event) => {
    const itemIndex = event.target.closest('[data-remove-item]')?.getAttribute('data-remove-item');
    if (itemIndex !== undefined && itemIndex !== null) {
      itens.splice(Number(itemIndex), 1);
      renderItens();
    }
    const parcelaIndex = event.target.closest('[data-remove-parcela]')?.getAttribute('data-remove-parcela');
    if (parcelaIndex !== undefined && parcelaIndex !== null) {
      parcelas.splice(Number(parcelaIndex), 1);
      renderParcelas();
    }
  });

  document.addEventListener('input', (event) => {
    const input = event.target.closest('[data-parcela-field]');
    if (!input) return;
    const index = Number(input.getAttribute('data-index'));
    const field = input.getAttribute('data-parcela-field');
    parcelas[index][field] = field === 'valor' ? number(input.value) : input.value;
  });

  $('btnGerarParcelas').addEventListener('click', gerarParcelas);
  $('condicaoPagamento').addEventListener('change', () => {
    if ($('condicaoPagamento').value === 'vista') $('qtdParcelas').value = '1';
  });
  $('reembolsoFuncionario').addEventListener('change', toggleReembolsoFuncionario);

  $('formDespesa').addEventListener('submit', (event) => {
    event.preventDefault();
    const fornecedor = hydrateFornecedor();
    if (!fornecedor) return setFeedback('warning', 'Selecione um fornecedor cadastrado.');
    if (!itens.length) return setFeedback('warning', 'Adicione ao menos um item.');
    if (!parcelas.length) gerarParcelas();
    const totalParcelas = parcelas.reduce((sum, parcela) => sum + Number(parcela.valor || 0), 0);
    if (Math.abs(totalParcelas - totalGeral()) > 0.05) return setFeedback('warning', 'A soma das parcelas precisa fechar com o total da despesa.');

    const payload = {
      csrf_token: boot.csrfToken,
      id_despesa: Number($('idDespesa').value || 0),
      criado_por: Number($('criadoPor').value || 0),
      fornecedor_id: Number(fornecedor.id_fornecedor),
      comprador_id: Number($('compradorSelect').value || 0),
      ordem_servico_id: onlyId($('ordemServico').value),
      tipo_documento: $('tipoDocumento').value,
      numero_documento: $('numeroDocumento').value,
      data_emissao: $('dataEmissao').value,
      data_despesa: $('dataDespesa').value,
      data_retroativa_ativa: $('dataRetroativa').checked,
      observacoes: $('observacoes').value,
      responsavel_custo: $('responsavelCusto').value,
      reembolso_funcionario: $('reembolsoFuncionario').checked,
      reembolso_funcionario_nome: $('reembolsoFuncionarioNome').value,
      condicao_pagamento: $('condicaoPagamento').value,
      frete: decimal(number($('frete').value)),
      desconto: decimal(number($('desconto').value)),
      acrescimo: decimal(number($('acrescimo').value)),
      outras_despesas: decimal(number($('outrasDespesas').value)),
      valor_total: decimal(totalGeral()),
      itens: itens.map((item) => ({ ...item, subtotal: decimal(item.subtotal), valor_unitario: decimal(item.valor_unitario), desconto: decimal(item.desconto), quantidade: decimal(item.quantidade, 3) })),
      parcelas: parcelas.map((parcela, index) => ({ ...parcela, numero_parcela: index + 1, valor: decimal(parcela.valor) })),
    };

    $('btnSalvarDespesa').disabled = true;
    fetch(boot.endpoints.salvar, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify(payload),
    })
      .then((response) => response.json().then((body) => ({ ok: response.ok, body })))
      .then(({ ok, body }) => {
        if (!ok || !body || body.status !== true) throw new Error(body?.mensagem || 'Não foi possível salvar a despesa.');
        window.location.href = `detalhes.php?id=${body.id_despesa}`;
      })
      .catch((error) => setFeedback('danger', error.message || 'Falha ao salvar despesa.'))
      .finally(() => { $('btnSalvarDespesa').disabled = false; });
  });

  $('condicaoPagamento').value = boot.condicao || 'vista';
  $('dataDespesa').readOnly = !$('dataRetroativa').checked;
  toggleReembolsoFuncionario();
  hydrateFornecedor();
  itens = (Array.isArray(boot.itens) ? boot.itens : []).map((item) => ({
    tipo_item: item.tipo_item,
    produto_id: item.produto_id ? Number(item.produto_id) : null,
    produto_nome: item.produto_nome || '',
    descricao: item.descricao || '',
    quantidade: Number(item.quantidade || 0),
    valor_unitario: Number(item.valor_unitario || 0),
    desconto: Number(item.desconto || 0),
    subtotal: Number(item.subtotal || 0),
  }));
  parcelas = (Array.isArray(boot.parcelas) ? boot.parcelas : []).map((parcela, index) => ({
    numero_parcela: Number(parcela.numero_parcela || index + 1),
    vencimento: parcela.vencimento || boot.hoje,
    valor: Number(parcela.valor_parcela || parcela.valor || 0),
    tipo_pagamento: parcela.tipo_pagamento || 'Boleto',
    conta_financeira: parcela.conta_financeira || '',
    centro_custo: parcela.centro_custo || '',
    categoria_financeira: parcela.categoria_financeira || '',
  }));
  renderItens();
  renderParcelas();
})();
