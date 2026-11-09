(function (global) {
    'use strict';

    function valorNum(v) {
        if (global.PiscinarMasks && typeof global.PiscinarMasks.parseDecimal === 'function') {
            return global.PiscinarMasks.parseDecimal(v);
        }

        if (typeof v === 'number') return Number.isFinite(v) ? v : 0;
        const texto = String(v ?? '').trim();
        const normalizado = texto.includes(',')
            ? texto.replace(/\./g, '').replace(',', '.')
            : texto;
        const n = parseFloat(normalizado);
        return Number.isFinite(n) ? n : 0;
    }

    function moeda(valor) {
        return Number(valor || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    }

    function decimalInput(valor) {
        return Number(valor || 0).toLocaleString('pt-BR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function bindCamposMonetarios(scope) {
        if (global.PiscinarMasks && typeof global.PiscinarMasks.bindMoneyInputs === 'function') {
            global.PiscinarMasks.bindMoneyInputs(scope);
        }
    }

    function destacar(elemento, tipo) {
        if (global.PiscinarMasks && typeof global.PiscinarMasks.flashElement === 'function') {
            global.PiscinarMasks.flashElement(elemento, tipo);
        }
    }

    function renderizarOpcoesOrigemEstoque(valorAtual) {
        const valor = String(valorAtual || '');
        return [
            `<option value="" ${valor === '' ? 'selected' : ''}>Escolher...</option>`,
            `<option value="loja" ${valor === 'loja' ? 'selected' : ''}>Loja</option>`,
            `<option value="estoque_auxiliar" ${valor === 'estoque_auxiliar' ? 'selected' : ''}>Estoque Auxiliar</option>`
        ].join('');
    }

    function criarComposicaoComercial(config) {
        const state = {
            itens_produto: [],
            itens_microservico: [],
            parcelas: [],
            jurosMaquininha: false,
            totalBaseJuros: 0,
            baseDate: config.hoje,
            totais: {
                subtotal_produtos: 0,
                subtotal_microservicos: 0,
                desconto_total: 0,
                frete_itens: 0,
                frete_total: 0,
                total_geral: 0
            },
            flags: {
                descontoPercentControlando: false,
                descontoTotalEditando: false,
                freteTotalEditando: false
            }
        };

        const estrategias = {
            produto(item) {
                const quantidade = Math.max(1, parseFloat(item.quantidade) || 1);
                const valorUnitario = Math.max(0, valorNum(item.valorUnitario));
                const subtotal = quantidade * valorUnitario;
                const desconto = Math.max(0, Math.min(valorNum(item.desconto), subtotal));
                const frete = Math.max(0, valorNum(item.freteItem));
                const totalComDesconto = Math.max(0, subtotal - desconto);
                const unitComDesconto = quantidade > 0 ? totalComDesconto / quantidade : 0;
                const total = totalComDesconto + frete;
                return {
                    ...item,
                    tipo: 'produto',
                    quantidade,
                    valorUnitario,
                    desconto,
                    freteItem: frete,
                    subtotal,
                    totalComDesconto,
                    unitComDesconto,
                    total
                };
            },
            microservico(item) {
                const quantidade = Math.max(1, parseInt(item.quantidade, 10) || 1);
                const valorUnitario = Math.max(0, valorNum(item.valorUnitario));
                const subtotal = quantidade * valorUnitario;
                const desconto = Math.max(0, Math.min(valorNum(item.desconto), subtotal));
                const totalComDesconto = Math.max(0, subtotal - desconto);
                const unitComDesconto = quantidade > 0 ? totalComDesconto / quantidade : 0;
                return {
                    ...item,
                    tipo: 'microservico',
                    quantidade,
                    valorUnitario,
                    desconto,
                    freteItem: 0,
                    subtotal,
                    totalComDesconto,
                    unitComDesconto,
                    total: totalComDesconto
                };
            }
        };

        const dom = {
            itensBody: document.querySelector(config.seletores.itensBody),
            parcelasBody: document.querySelector(config.seletores.parcelasBody),
            freteManualCheck: document.querySelector(config.seletores.freteManualCheck),
            freteTotalInput: document.querySelector(config.seletores.freteTotalInput),
            descontoTotalInput: document.querySelector(config.seletores.descontoTotalInput),
            descontoPercentInput: document.querySelector(config.seletores.descontoPercentInput),
            condicaoPagamento: document.querySelector(config.seletores.condicaoPagamento),
            qtdParcelas: document.querySelector(config.seletores.qtdParcelas),
            subtotalProdutos: document.querySelector(config.seletores.subtotalProdutos),
            totalDescontos: document.querySelector(config.seletores.totalDescontos),
            totalFrete: document.querySelector(config.seletores.totalFrete),
            totalGeral: document.querySelector(config.seletores.totalGeral),
            jurosMaquininha: document.querySelector('#jurosMaquininha'),
            resumoPagamento: document.querySelector('#resumoPagamento'),
            erroPagamento: document.querySelector('#erroPagamento')
        };

        const hoje = config.hoje;
        const tiposPagamento = Array.isArray(config.tiposPagamento) ? config.tiposPagamento : ['PIX'];
        const tiposCredito = ['Crédito PagSeguro', 'Crédito Stone', 'Crédito Infinite'];
        const ehCredito = (parcela) => tiposCredito.includes(parcela.tipoPagamento);
        const centavos = (valor) => Math.round(Number(valor) * 100);

        function valorClienteInput(valor) {
            const texto = String(valor ?? '').trim();
            const valido = texto.includes(',')
                ? /^(?:\d+|\d{1,3}(?:\.\d{3})+),\d{1,2}$/.test(texto)
                : /^\d+(?:\.\d{1,2})?$/.test(texto);
            const numero = valido ? valorNum(texto) : NaN;
            return numero >= 0 && numero <= 9999999999.99 ? numero : NaN;
        }

        function validarParcelas() {
            const total = centavos(totalVenda());
            const soma = state.parcelas.reduce((acc, p) => acc + centavos(p.valor), 0);
            if (!state.parcelas.length || state.parcelas.some(p => !Number.isFinite(p.valor) || p.valor < 0)) {
                return 'Informe valores válidos para as parcelas.';
            }
            if (state.jurosMaquininha && total !== state.totalBaseJuros) {
                return 'O total foi alterado. Desmarque Juros da maquininha e refaça a divisão dos pagamentos antes de informar os juros novamente.';
            }
            if (Math.abs(soma - total) > 5) return 'A soma original das parcelas deve ser igual ao total da venda/serviço.';
            for (const [index, parcela] of state.parcelas.entries()) {
                if (parcela.valor_cliente == null) continue;
                if (!ehCredito(parcela) || !Number.isFinite(parcela.valor_cliente) || parcela.valor_cliente > 9999999999.99) {
                    return `Informe um valor com juros válido para a parcela ${index + 1}.`;
                }
                if (centavos(parcela.valor_cliente) < centavos(parcela.valor)) {
                    return `O valor cobrado do cliente não pode ser menor que a base da parcela ${index + 1}.`;
                }
            }
            return '';
        }

        function renderResumoPagamento() {
            const base = state.parcelas.reduce((acc, p) => acc + centavos(p.valor), 0);
            const cliente = state.parcelas.reduce((acc, p) => acc + centavos(p.valor_cliente ?? p.valor), 0);
            if (dom.resumoPagamento) {
                dom.resumoPagamento.hidden = !state.jurosMaquininha;
                dom.resumoPagamento.innerHTML = `<div>Valor da venda/serviço: <strong>${moeda(totalVenda())}</strong></div>
                    <div>Juros da maquininha: <strong>${Number.isFinite(cliente) ? moeda((cliente - base) / 100) : '—'}</strong></div>
                    <div>Total pago pelo cliente: <strong>${Number.isFinite(cliente) ? moeda(cliente / 100) : '—'}</strong></div>`;
            }
            if (dom.erroPagamento) {
                const erro = state.jurosMaquininha ? validarParcelas() : '';
                dom.erroPagamento.textContent = erro;
                dom.erroPagamento.hidden = !erro;
            }
        }

        function alterarModoJuros(ativar) {
            if (ativar) {
                const erro = validarParcelas();
                if (erro || !state.parcelas.some(ehCredito)) {
                    global.alert(erro || 'Selecione o cartão de crédito nas parcelas antes de informar os juros.');
                    dom.jurosMaquininha.checked = false;
                    return;
                }
                state.totalBaseJuros = centavos(totalVenda());
                state.parcelas.forEach(p => { p.valor_cliente = ehCredito(p) ? p.valor : null; });
            } else {
                const temValores = state.parcelas.some(p => p.valor_cliente != null && p.valor_cliente !== p.valor);
                if (temValores && !global.confirm('Descartar os valores com juros e voltar à divisão original dos pagamentos?')) {
                    dom.jurosMaquininha.checked = true;
                    return;
                }
                state.parcelas.forEach(p => { p.valor_cliente = null; });
            }
            state.jurosMaquininha = ativar;
            recalcularParcelas();
        }

        function obterItens(tipo) {
            return tipo === 'microservico' ? state.itens_microservico : state.itens_produto;
        }

        function normalizarItem(item, tipo) {
            const estrategia = estrategias[tipo] || estrategias.produto;
            return estrategia(item);
        }

        function obterResumo() {
            const produtos = state.itens_produto.map((item) => normalizarItem(item, 'produto'));
            const microservicos = state.itens_microservico.map((item) => normalizarItem(item, 'microservico'));

            const subtotalProdutos = produtos.reduce((acc, item) => acc + item.subtotal, 0);
            const subtotalMicro = microservicos.reduce((acc, item) => acc + item.subtotal, 0);
            const descontoProdutos = produtos.reduce((acc, item) => acc + item.desconto, 0);
            const descontoMicro = microservicos.reduce((acc, item) => acc + item.desconto, 0);
            const freteItens = produtos.reduce((acc, item) => acc + item.freteItem, 0);

            const freteRateadoPorItens = dom.freteManualCheck.checked;
            const freteTotal = Math.max(0, freteRateadoPorItens ? freteItens : valorNum(dom.freteTotalInput.value));

            const subtotalTotal = subtotalProdutos + subtotalMicro;
            const descontoTotal = descontoProdutos + descontoMicro;
            const totalGeral = Math.max(0, subtotalTotal - descontoTotal + freteTotal);

            state.totais = {
                subtotal_produtos: subtotalProdutos,
                subtotal_microservicos: subtotalMicro,
                desconto_total: descontoTotal,
                frete_itens: freteItens,
                frete_total: freteTotal,
                total_geral: totalGeral
            };

            return state.totais;
        }

        function totalVenda() {
            return obterResumo().total_geral;
        }

        function renderItens() {
            state.itens_produto = state.itens_produto.map((item) => normalizarItem(item, 'produto'));
            if (dom.freteManualCheck.checked) {
                aplicarRateioFreteProdutos(Math.max(0, valorNum(dom.freteTotalInput.value)));
            }

            if (!dom.itensBody) {
                atualizarResumo();
                return;
            }

            dom.itensBody.innerHTML = '';

            state.itens_produto.forEach((item, index) => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>${index + 1}</td>
                    <td>${item.nome}</td>
                    <td>
                        <select class="form-select form-select-sm item-stock-origin" data-tipo="produto" data-index="${index}" aria-label="Origem de estoque do item ${index + 1}">
                            ${renderizarOpcoesOrigemEstoque(item.origemEstoque)}
                        </select>
                    </td>
                    <td><input type="number" min="1" step="1" class="form-control form-control-sm item-qtd quantidade-adaptativa" data-tipo="produto" data-index="${index}" value="${item.quantidade}" aria-label="Quantidade do item ${index + 1}"></td>
                    <td><input type="text" inputmode="decimal" class="form-control form-control-sm item-unit" data-money-input data-tipo="produto" data-index="${index}" value="${decimalInput(item.valorUnitario)}" aria-label="Valor unitario do item ${index + 1}"></td>
                    <td>${moeda(item.subtotal)}</td>
                    <td><input type="text" inputmode="decimal" class="form-control form-control-sm item-desc" data-money-input data-tipo="produto" data-index="${index}" value="${decimalInput(item.desconto)}" aria-label="Desconto do item ${index + 1}"></td>
                    <td>${moeda(item.unitComDesconto)}</td>
                    <td>${moeda(item.totalComDesconto)}</td>
                    <td><input type="text" inputmode="decimal" class="form-control form-control-sm item-frete" data-money-input data-tipo="produto" data-index="${index}" value="${decimalInput(item.freteItem)}" aria-label="Frete do item ${index + 1}"></td>
                    <td>${moeda(item.total)}</td>
                    <td><button type="button" class="btn btn-sm btn-outline-danger item-remove" data-tipo="produto" data-index="${index}" aria-label="Remover item ${index + 1}"><i class="fas fa-trash"></i></button></td>
                `;
                dom.itensBody.appendChild(tr);  
            });

            bindCamposMonetarios(dom.itensBody);
            atualizarResumo();
        }

        function getBaseDate() {
            return state.baseDate || hoje;
        }

        function criarDataParcelamento(baseDate, offsetMeses) {
            const d = new Date(`${baseDate}T12:00:00`);
            d.setMonth(d.getMonth() + offsetMeses);
            return d.toISOString().slice(0, 10);
        }

        function percentualParcela(parcela, total) {
            if (parcela && parcela.manualPercentual) {
                return Math.max(0, Math.min(100, valorNum(parcela.percentual)));
            }

            if (total <= 0) {
                return 0;
            }

            return Math.max(0, (valorNum(parcela?.valor) / total) * 100);
        }

        function formatarPercentual(percentual) {
            return `${Math.max(0, Math.min(100, valorNum(percentual))).toFixed(2).replace('.', ',')}%`;
        }

        function percentualMaximoDisponivel(idx) {
            const total = totalVenda();
            if (total <= 0) {
                return 0;
            }

            const percentualComprometido = state.parcelas.reduce((acc, parcela, index) => {
                if (index === idx) {
                    return acc;
                }

                if (parcela.manualPercentual) {
                    return acc + Math.max(0, Math.min(100, valorNum(parcela.percentual)));
                }

                if (parcela.manual) {
                    return acc + ((Math.max(0, valorNum(parcela.valor)) / total) * 100);
                }

                return acc;
            }, 0);

            return Math.max(0, 100 - percentualComprometido);
        }

        function criarParcela(vencimento = hoje, valor = 0, tipoPagamento = 'PIX', manual = false, manualVencimento = false, percentual = 0, manualPercentual = false) {
            return { vencimento, valor, tipoPagamento, manual, manualVencimento, percentual, manualPercentual };
        }

        function renderParcelas() {
            if (!dom.parcelasBody) return;
            dom.parcelasBody.innerHTML = '';
            const condicao = dom.condicaoPagamento.value;
            const qtdTotal = state.parcelas.length;
            const total = state.jurosMaquininha ? state.totalBaseJuros / 100 : totalVenda();

            state.parcelas.forEach((parcela, index) => {
                const tr = document.createElement('tr');
                tr.dataset.index = index;
                const tipoOptions = tiposPagamento
                    .map(tipo => `<option value="${tipo}" ${parcela.tipoPagamento === tipo ? 'selected' : ''}>${tipo}</option>`)
                    .join('');
                const percentual = percentualParcela(parcela, total);
                const valorExibido = state.jurosMaquininha ? (parcela.valor_cliente ?? parcela.valor) : parcela.valor;
                const bloqueado = state.jurosMaquininha && !ehCredito(parcela);

                tr.innerHTML = `
                    <td>${index + 1}</td>
                    <td><input type="date" class="form-control form-control-sm parcela-venc" data-index="${index}" value="${parcela.vencimento}" ${condicao === 'vista' && !state.jurosMaquininha ? 'readonly' : ''} aria-label="Vencimento da parcela ${index + 1}"></td>
                    <td><input type="text" inputmode="decimal" class="form-control form-control-sm parcela-valor" data-money-input data-index="${index}" value="${Number.isFinite(valorExibido) ? decimalInput(valorExibido) : ''}" ${bloqueado ? 'readonly' : ''} aria-label="${state.jurosMaquininha ? 'Valor cobrado do cliente na' : 'Valor da'} parcela ${index + 1}">
                        ${state.jurosMaquininha && ehCredito(parcela) ? `<small class="d-block text-muted">Base: ${moeda(parcela.valor)}</small><button type="button" class="btn btn-link btn-sm p-0 parcela-repetir" data-index="${index}" style="font-size: .75rem">Aplicar às próximas deste cartão</button>` : ''}</td>
                    <td><input type="text" inputmode="decimal" class="form-control form-control-sm parcela-percentual" data-index="${index}" value="${formatarPercentual(percentual)}" ${condicao === 'vista' || state.jurosMaquininha ? 'readonly' : ''} style="width: 4.4em; min-width: 4.4em; font-size: 0.78rem;" aria-label="Percentual da parcela ${index + 1}"></td>
                    <td><select class="form-select form-select-sm parcela-tipo" data-index="${index}" ${state.jurosMaquininha ? 'disabled' : ''} aria-label="Tipo de pagamento da parcela ${index + 1}">${tipoOptions}</select></td>
                    <td>${index + 1}</td>
                    <td>${qtdTotal}</td>
                `;

                dom.parcelasBody.appendChild(tr);
            });

            if (dom.qtdParcelas) {
                dom.qtdParcelas.value = qtdTotal;
                dom.qtdParcelas.disabled = state.jurosMaquininha;
            }
            dom.condicaoPagamento.disabled = state.jurosMaquininha;
            if (dom.jurosMaquininha) dom.jurosMaquininha.checked = state.jurosMaquininha;
            const tituloValor = dom.parcelasBody.closest('table')?.querySelector('thead th:nth-child(3)');
            if (tituloValor) tituloValor.textContent = state.jurosMaquininha ? 'Valor cliente' : 'Valor';
            renderResumoPagamento();
            bindCamposMonetarios(dom.parcelasBody);
        }

        function montarParcelas(qtd) {
            const quantidade = Math.max(1, qtd);
            state.parcelas = Array.from({ length: quantidade }, (_, i) => {
                const dataISO = criarDataParcelamento(getBaseDate(), i);
                return criarParcela(dataISO, 0, 'PIX', false, false);
            });
            recalcularParcelas();
        }

        function atualizarVencimentosPorDataBase() {
            if (!state.parcelas.length) {
                return;
            }

            state.parcelas = state.parcelas.map((parcela, index) => {
                if (parcela.manualVencimento) {
                    return parcela;
                }

                return {
                    ...parcela,
                    vencimento: criarDataParcelamento(getBaseDate(), index),
                };
            });

            if (dom.condicaoPagamento.value === 'vista' && !state.jurosMaquininha && state.parcelas[0]) {
                state.parcelas[0].vencimento = getBaseDate();
            }

            renderParcelas();
        }

        function recalcularParcelas() {
            if (state.jurosMaquininha) {
                renderParcelas();
                return;
            }
            if (!state.parcelas.length) montarParcelas(1);

            const total = totalVenda();
            const percentualizadas = state.parcelas.filter(p => p.manualPercentual);
            percentualizadas.forEach((parcela) => {
                const percentual = Math.max(0, Math.min(100, valorNum(parcela.percentual)));
                parcela.percentual = percentual;
                parcela.valor = Number((total * (percentual / 100)).toFixed(2));
            });

            const manuais = state.parcelas.filter(p => p.manual && !p.manualPercentual);
            const somaManuais = manuais.reduce((acc, p) => acc + valorNum(p.valor), 0);
            const somaPercentuais = percentualizadas.reduce((acc, p) => acc + valorNum(p.valor), 0);
            const editaveis = state.parcelas.filter(p => !p.manual && !p.manualPercentual);
            const restante = Math.max(0, total - somaManuais - somaPercentuais);
            const valorPadrao = editaveis.length ? restante / editaveis.length : 0;

            editaveis.forEach((p, i) => {
                if (i === editaveis.length - 1) {
                    const somaPrev = editaveis.slice(0, -1).reduce((acc, cur) => acc + valorNum(cur.valor), 0);
                    p.valor = Number((restante - somaPrev).toFixed(2));
                } else {
                    p.valor = Number(valorPadrao.toFixed(2));
                }
            });

            renderParcelas();
        }

        function ratearDescontoProdutos(totalDesconto) {
            const itens = state.itens_produto;
            const subtotais = itens.map(i => i.quantidade * i.valorUnitario);
            const totalBase = subtotais.reduce((a, b) => a + b, 0);
            if (!totalBase || !itens.length) return;

            const itensComDesconto = itens
                .map((item, idx) => ({ idx, desconto: item.desconto }))
                .filter(x => x.desconto > 0);

            let baseIndices;
            let baseValores;

            if (itensComDesconto.length > 0) {
                baseIndices = itensComDesconto.map(x => x.idx);
                baseValores = itensComDesconto.map(x => x.desconto);
            } else {
                baseIndices = itens.map((_, idx) => idx);
                baseValores = subtotais;
            }

            const somaBase = baseValores.reduce((a, b) => a + b, 0) || 1;

            itens.forEach((item, idx) => {
                if (!baseIndices.includes(idx)) {
                    item.desconto = 0;
                }
            });

            let distribuido = 0;
            baseIndices.forEach((idx, pos) => {
                if (pos === baseIndices.length - 1) {
                    itens[idx].desconto = Math.max(0, totalDesconto - distribuido);
                    return;
                }
                const parcial = (totalDesconto * baseValores[pos]) / somaBase;
                const arredondado = Number(parcial.toFixed(2));
                distribuido += arredondado;
                itens[idx].desconto = arredondado;
            });

            itens.forEach((item, idx) => {
                const subtotal = subtotais[idx];
                item.desconto = Math.max(0, Math.min(item.desconto, subtotal));
            });

            renderItens();
        }

        function aplicarRateioFreteProdutos(totalFrete) {
            const itens = state.itens_produto;
            if (!itens.length) return;

            const totalFreteNormalizado = Math.max(0, totalFrete);
            const subtotais = itens.map(i => Math.max(0, i.quantidade * i.valorUnitario));
            const somaSubtotais = subtotais.reduce((a, b) => a + b, 0);
            const divisorFallback = itens.length || 1;

            let distribuido = 0;
            itens.forEach((item, idx) => {
                if (idx === itens.length - 1) {
                    item.freteItem = Number((totalFreteNormalizado - distribuido).toFixed(2));
                    return;
                }

                const base = somaSubtotais > 0 ? subtotais[idx] : 1;
                const divisor = somaSubtotais > 0 ? somaSubtotais : divisorFallback;
                const parcial = (totalFreteNormalizado * base) / divisor;
                const arredondado = Number(parcial.toFixed(2));
                distribuido += arredondado;
                item.freteItem = arredondado;
            });
        }

        function ratearFreteProdutos(totalFrete) {
            aplicarRateioFreteProdutos(totalFrete);
            renderItens();
        }

        function atualizarResumo() {
            const totais = obterResumo();

            dom.subtotalProdutos.textContent = moeda(totais.subtotal_produtos);
            dom.totalDescontos.textContent = moeda(totais.desconto_total);
            dom.totalFrete.textContent = moeda(totais.frete_total);
            dom.totalGeral.textContent = moeda(totais.total_geral);
            [dom.subtotalProdutos, dom.totalDescontos, dom.totalFrete, dom.totalGeral].forEach((elemento) => destacar(elemento, 'info'));

            if (!state.flags.descontoTotalEditando) {
                dom.descontoTotalInput.value = decimalInput(totais.desconto_total);
            }

            if (!state.flags.descontoPercentControlando) {
                const perc = totais.subtotal_produtos > 0 ? (totais.desconto_total / totais.subtotal_produtos) * 100 : 0;
                dom.descontoPercentInput.value = decimalInput(perc);
            }

            recalcularParcelas();
            if (typeof config.onChange === 'function') {
                config.onChange(getState());
            }
        }

        function atualizarItemPorCampo(target) {
            const tipo = target.dataset.tipo || 'produto';
            const idx = Number(target.dataset.index);
            const itens = obterItens(tipo);
            if (!Number.isInteger(idx) || !itens[idx]) return false;

            if (target.classList.contains('item-qtd')) {
                itens[idx].quantidade = Math.max(1, parseFloat(target.value) || 1);
                return true;
            }
            if (target.classList.contains('item-unit')) {
                itens[idx].valorUnitario = Math.max(0, valorNum(target.value));
                destacar(target, 'success');
                return true;
            }
            if (target.classList.contains('item-desc')) {
                itens[idx].desconto = Math.max(0, valorNum(target.value));
                destacar(target, 'success');
                return true;
            }
            if (target.classList.contains('item-frete')) {
                itens[idx].freteItem = Math.max(0, valorNum(target.value));
                destacar(target, 'info');
                return true;
            }
            if (target.classList.contains('item-stock-origin')) {
                itens[idx].origemEstoque = String(target.value || '');
                return true;
            }
            return false;
        }

        function getState() {
            return {
                itens_produto: state.itens_produto.map((item) => ({ ...item })),
                itens_microservico: state.itens_microservico.map((item) => ({ ...item })),
                parcelas: state.parcelas.map((item) => ({ ...item })),
                totais: { ...state.totais }
            };
        }

        function bindEvents() {
            if (dom.jurosMaquininha) {
                dom.jurosMaquininha.addEventListener('change', event => alterarModoJuros(event.target.checked));
            }
            dom.parcelasBody.addEventListener('click', (event) => {
                const botao = event.target.closest('.parcela-repetir');
                if (!botao || !state.jurosMaquininha) return;
                const idx = Number(botao.dataset.index);
                const origem = state.parcelas[idx];
                const destinos = state.parcelas.filter((p, i) => i > idx && p.tipoPagamento === origem.tipoPagamento);
                if (!Number.isFinite(origem.valor_cliente) || [origem, ...destinos].some(p => centavos(origem.valor_cliente) < centavos(p.valor))) {
                    global.alert('Informe um valor válido, igual ou superior à base de todas as parcelas deste cartão.');
                    return;
                }
                destinos.forEach(p => { p.valor_cliente = origem.valor_cliente; });
                renderParcelas();
            });
            if (dom.itensBody) {
                dom.itensBody.addEventListener('input', (event) => {
                    if (!atualizarItemPorCampo(event.target)) return;
                    atualizarResumo();
                });

                dom.itensBody.addEventListener('change', (event) => {
                    if (!atualizarItemPorCampo(event.target)) return;
                    renderItens();
                });

                dom.itensBody.addEventListener('click', (event) => {
                    const btn = event.target.closest('.item-remove');
                    if (!btn) return;
                    const tipo = btn.dataset.tipo || 'produto';
                    const idx = Number(btn.dataset.index);
                    const itens = obterItens(tipo);
                    itens.splice(idx, 1);
                    renderItens();
                });
            }

            dom.freteManualCheck.addEventListener('change', () => {
                if (dom.freteManualCheck.checked && state.itens_produto.length && dom.itensBody) {
                    ratearFreteProdutos(Math.max(0, valorNum(dom.freteTotalInput.value)));
                    return;
                }
                atualizarResumo();
            });

            dom.freteTotalInput.addEventListener('focus', () => { state.flags.freteTotalEditando = true; });
            dom.freteTotalInput.addEventListener('blur', () => { state.flags.freteTotalEditando = false; atualizarResumo(); });
            dom.freteTotalInput.addEventListener('input', (event) => {
                destacar(dom.freteTotalInput, 'info');
                if (dom.freteManualCheck.checked && state.itens_produto.length && dom.itensBody) {
                    ratearFreteProdutos(Math.max(0, valorNum(event.target.value)));
                    return;
                }
                atualizarResumo();
            });

            dom.descontoTotalInput.addEventListener('focus', () => { state.flags.descontoTotalEditando = true; });
            dom.descontoTotalInput.addEventListener('blur', () => { state.flags.descontoTotalEditando = false; atualizarResumo(); });
            dom.descontoTotalInput.addEventListener('input', (event) => {
                const valor = Math.max(0, valorNum(event.target.value));
                if (!state.itens_produto.length) return;
                destacar(dom.descontoTotalInput, 'success');
                ratearDescontoProdutos(valor);
            });

            dom.descontoPercentInput.addEventListener('input', (event) => {
                state.flags.descontoPercentControlando = true;
                const perc = Math.max(0, Math.min(100, valorNum(event.target.value)));
                const subtotal = state.itens_produto.reduce((acc, item) => acc + (item.quantidade * item.valorUnitario), 0);
                const descontoTotal = subtotal * (perc / 100);
                if (state.itens_produto.length) {
                    destacar(dom.descontoPercentInput, 'success');
                    ratearDescontoProdutos(descontoTotal);
                }
                state.flags.descontoPercentControlando = false;
            });

            dom.condicaoPagamento.addEventListener('change', (event) => {
                if (state.jurosMaquininha) return;
                const isVista = event.target.value === 'vista';
                if (isVista) {
                    dom.qtdParcelas.value = 1;
                    dom.qtdParcelas.setAttribute('readonly', 'readonly');
                    state.parcelas = [criarParcela(getBaseDate(), totalVenda(), 'PIX', false, false)];
                    renderParcelas();
                    return;
                }

                dom.qtdParcelas.removeAttribute('readonly');
                montarParcelas(Math.max(1, parseInt(dom.qtdParcelas.value, 10) || 1));
            });

            dom.qtdParcelas.addEventListener('input', (event) => {
                if (state.jurosMaquininha) return;
                if (dom.condicaoPagamento.value === 'vista') return;
                montarParcelas(Math.max(1, Math.min(24, parseInt(event.target.value, 10) || 1)));
            });

            dom.parcelasBody.addEventListener('input', (event) => {
                const idx = Number(event.target.dataset.index);
                if (!Number.isInteger(idx) || !state.parcelas[idx]) return;
                if (state.jurosMaquininha && !event.target.classList.contains('parcela-venc')) {
                    if (event.target.classList.contains('parcela-valor') && ehCredito(state.parcelas[idx])) {
                        state.parcelas[idx].valor_cliente = valorClienteInput(event.target.value);
                        renderResumoPagamento();
                    }
                    return;
                }
                if (event.target.classList.contains('parcela-venc')) {
                    state.parcelas[idx].vencimento = event.target.value || getBaseDate();
                }
                if (event.target.classList.contains('parcela-valor')) {
                    state.parcelas[idx].valor = Math.max(0, valorNum(event.target.value));
                    state.parcelas[idx].manual = true;
                    state.parcelas[idx].manualPercentual = false;
                    state.parcelas[idx].percentual = 0;
                }
                if (event.target.classList.contains('parcela-percentual')) {
                    state.parcelas[idx].percentual = Math.min(
                        percentualMaximoDisponivel(idx),
                        Math.max(0, Math.min(100, valorNum(event.target.value)))
                    );
                    state.parcelas[idx].manualPercentual = true;
                    state.parcelas[idx].manual = false;
                }
                if (event.target.classList.contains('parcela-tipo')) state.parcelas[idx].tipoPagamento = event.target.value;
            });

            dom.parcelasBody.addEventListener('change', (event) => {
                const idx = Number(event.target.dataset.index);
                if (!Number.isInteger(idx) || !state.parcelas[idx]) return;
                if (state.jurosMaquininha && !event.target.classList.contains('parcela-venc')) {
                    if (event.target.classList.contains('parcela-valor') && ehCredito(state.parcelas[idx])) {
                        state.parcelas[idx].valor_cliente = valorClienteInput(event.target.value);
                        renderResumoPagamento();
                    }
                    return;
                }

                if (event.target.classList.contains('parcela-venc')) {
                    state.parcelas[idx].vencimento = event.target.value || getBaseDate();
                    state.parcelas[idx].manualVencimento = true;
                    return;
                }

                if (event.target.classList.contains('parcela-valor')) {
                    state.parcelas[idx].valor = Math.max(0, valorNum(event.target.value));
                    state.parcelas[idx].manual = true;
                    state.parcelas[idx].manualPercentual = false;
                    state.parcelas[idx].percentual = 0;
                    recalcularParcelas();
                    return;
                }

                if (event.target.classList.contains('parcela-percentual')) {
                    state.parcelas[idx].percentual = Math.min(
                        percentualMaximoDisponivel(idx),
                        Math.max(0, Math.min(100, valorNum(event.target.value)))
                    );
                    state.parcelas[idx].manualPercentual = true;
                    state.parcelas[idx].manual = false;
                    recalcularParcelas();
                    return;
                }

                if (event.target.classList.contains('parcela-tipo')) {
                    state.parcelas[idx].tipoPagamento = event.target.value;
                    const tipoNormalizado = (event.target.value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
                    if (tipoNormalizado.includes('credito') || tipoNormalizado.includes('cheque') || tipoNormalizado.includes('boleto')) {
                        for (let i = idx + 1; i < state.parcelas.length; i += 1) {
                            state.parcelas[i].tipoPagamento = event.target.value;
                        }
                        renderParcelas();
                    }
                }
            });

            dom.parcelasBody.addEventListener('contextmenu', (event) => {
                if (state.jurosMaquininha) return;
                if (dom.condicaoPagamento.value !== 'parcelado') return;
                event.preventDefault();
                state.parcelas.push(criarParcela(criarDataParcelamento(getBaseDate(), state.parcelas.length), 0, 'PIX', false, false));
                recalcularParcelas();
            });

            dom.parcelasBody.addEventListener('dblclick', (event) => {
                if (state.jurosMaquininha) return;
                if (dom.condicaoPagamento.value !== 'parcelado') return;
                const row = event.target.closest('tr');
                if (!row || state.parcelas.length <= 1) return;
                state.parcelas.splice(Number(row.dataset.index), 1);
                recalcularParcelas();
            });

            dom.parcelasBody.addEventListener('focusin', (event) => {
                if (event.target.readOnly) return;
                if (event.target.classList.contains('parcela-percentual')) {
                    event.target.value = decimalInput(event.target.value);
                    event.target.select();
                    return;
                }

                if (event.target.classList.contains('parcela-valor') && global.PiscinarMasks) {
                    global.PiscinarMasks.selectOnFocus(event.target);
                }
            });

            dom.parcelasBody.addEventListener('focusout', (event) => {
                if (!event.target.classList.contains('parcela-percentual')) return;
                event.target.value = formatarPercentual(event.target.value);
            });

            dom.parcelasBody.addEventListener('keydown', (event) => {
                if (!event.target.classList.contains('parcela-percentual')) return;
                if (event.key !== 'Enter') return;
                event.preventDefault();
                event.target.blur();
            });
        }

        function addItem(tipo, item) {
            const itens = obterItens(tipo);
            itens.push(normalizarItem(item, tipo));
            renderItens();
        }

        function setItens(itensProduto, itensMicroservico) {
            state.itens_produto = Array.isArray(itensProduto)
                ? itensProduto.map((item) => normalizarItem(item, 'produto'))
                : [];
            state.itens_microservico = Array.isArray(itensMicroservico)
                ? itensMicroservico.map((item) => normalizarItem(item, 'microservico'))
                : [];

            if (dom.itensBody) {
                renderItens();
                return;
            }

            atualizarResumo();
        }

        function setParcelas(parcelas) {
            state.parcelas = Array.isArray(parcelas)
                ? parcelas.map((p) => ({ manualVencimento: true, ...p }))
                : [];
            state.jurosMaquininha = state.parcelas.some(p => p.valor_cliente != null);
            state.totalBaseJuros = centavos(totalVenda());
            recalcularParcelas();
        }

        function setBaseDate(date) {
            state.baseDate = date || hoje;
            atualizarVencimentosPorDataBase();
        }

        function zerarDescontosProdutos() {
            state.itens_produto.forEach((item) => { item.desconto = 0; });
            dom.descontoPercentInput.value = '0,00';
            renderItens();
        }

        function reset() {
            state.jurosMaquininha = false;
            state.totalBaseJuros = 0;
            state.itens_produto = [];
            state.itens_microservico = [];
            state.baseDate = hoje;
            state.parcelas = [criarParcela(hoje, 0, 'PIX', false, false)];
            state.flags.descontoPercentControlando = false;
            state.flags.descontoTotalEditando = false;
            state.flags.freteTotalEditando = false;

            dom.freteManualCheck.checked = false;
            dom.freteTotalInput.value = '0,00';
            dom.descontoTotalInput.value = '0,00';
            dom.descontoPercentInput.value = '0,00';
            dom.condicaoPagamento.value = 'vista';
            dom.qtdParcelas.value = '1';
            dom.qtdParcelas.setAttribute('readonly', 'readonly');

            renderItens();
            renderParcelas();
        }

        bindEvents();
        bindCamposMonetarios(document);
        montarParcelas(1);
        dom.condicaoPagamento.dispatchEvent(new Event('change'));
        renderItens();

        return {
            addItem,
            setItens,
            getState,
            validarParcelas,
            getResumo: obterResumo,
            totalVenda,
            setParcelas,
            setBaseDate,
            getBaseDate,
            zerarDescontosProdutos,
            reset,
            valorNum,
            moeda
        };
    }

    global.ComposicaoComercial = {
        init: criarComposicaoComercial,
        valorNum,
        moeda
    };
})(window);
