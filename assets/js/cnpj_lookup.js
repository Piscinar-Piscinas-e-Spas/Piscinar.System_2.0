(function (window, document) {
    'use strict';

    var API_BASE = 'https://brasilapi.com.br/api/cnpj/v1/';

    function onlyDigits(value) {
        return String(value || '').replace(/\D+/g, '').slice(0, 14);
    }

    function formatCnpj(value) {
        var digits = onlyDigits(value);
        return digits
            .replace(/^(\d{2})(\d)/, '$1.$2')
            .replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
            .replace(/\.(\d{3})(\d)/, '.$1/$2')
            .replace(/(\d{4})(\d)/, '$1-$2');
    }

    function formatAddressFromApi(data) {
        var tipo = String(data && data.descricao_tipo_de_logradouro ? data.descricao_tipo_de_logradouro : '').trim();
        var logradouro = String(data && data.logradouro ? data.logradouro : '').trim();
        var numero = String(data && data.numero ? data.numero : '').trim();
        var complemento = String(data && data.complemento ? data.complemento : '').trim();
        var bairro = String(data && data.bairro ? data.bairro : '').trim();
        var municipio = String(data && data.municipio ? data.municipio : '').trim();
        var uf = String(data && data.uf ? data.uf : '').trim();
        var rua = [tipo, logradouro].filter(Boolean).join(' ');
        var cidadeUf = municipio && uf ? municipio + '/' + uf : (municipio || uf);

        return [rua, numero, complemento, bairro, cidadeUf].filter(function (part) {
            return part !== '';
        }).join(', ');
    }

    function normalizeApi(data, cnpj) {
        var razao = String(data && data.razao_social ? data.razao_social : '').trim();
        var fantasia = String(data && data.nome_fantasia ? data.nome_fantasia : '').trim();

        return {
            documento: onlyDigits(data && data.cnpj ? data.cnpj : cnpj),
            razao_social: razao,
            nome_fantasia: fantasia || razao,
            nome_fornecedor: razao,
            telefone: String((data && (data.ddd_telefone_1 || data.ddd_telefone_2)) || '').trim(),
            email: String(data && data.email ? data.email : '').trim(),
            endereco: formatAddressFromApi(data),
            cep: String(data && data.cep ? data.cep : '').trim()
        };
    }

    function normalizeFornecedor(data) {
        return {
            id_fornecedor: Number(data && data.id_fornecedor || 0),
            documento: onlyDigits(data && data.documento),
            razao_social: String(data && data.razao_social || data && data.nome_fornecedor || '').trim(),
            nome_fantasia: String(data && data.nome_fantasia || data && data.nome_fornecedor || data && data.razao_social || '').trim(),
            nome_fornecedor: String(data && data.nome_fornecedor || data && data.razao_social || '').trim(),
            telefone: String(data && data.telefone || '').trim(),
            email: String(data && data.email || '').trim(),
            endereco: String(data && data.endereco || '').trim()
        };
    }

    function normalizeCliente(data) {
        return {
            documento: onlyDigits(data && data.cpf_cnpj),
            razao_social: String(data && data.nome_cliente || '').trim(),
            nome_fantasia: String(data && data.nome_cliente || '').trim(),
            nome_fornecedor: String(data && data.nome_cliente || '').trim(),
            telefone: String(data && data.telefone_contato || '').trim(),
            email: String(data && data.email_contato || '').trim(),
            endereco: String(data && data.endereco || '').trim()
        };
    }

    function setFeedback(container, type, message) {
        var feedback = container.querySelector('[data-cnpj-feedback]');
        if (!feedback) {
            return;
        }

        feedback.textContent = message || '';
        feedback.classList.remove('text-danger', 'text-success', 'text-warning');
        feedback.classList.add(type === 'success' ? 'text-success' : (type === 'warning' ? 'text-warning' : 'text-danger'));
        feedback.classList.toggle('d-none', !message);
    }

    function setLoading(button, loading) {
        if (!button) {
            return;
        }

        button.disabled = loading;
        button.innerHTML = loading
            ? '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>'
            : '<i class="fas fa-search" aria-hidden="true"></i>';
    }

    function queryTarget(container, attr) {
        var selector = container.getAttribute(attr);
        return selector ? document.querySelector(selector) : null;
    }

    function setValue(container, attr, value) {
        var target = queryTarget(container, attr);
        if (!target) {
            return;
        }

        target.value = value || '';
        target.dispatchEvent(new Event('input', { bubbles: true }));
        target.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function fillFields(container, data) {
        setValue(container, 'data-cnpj-target-documento', formatCnpj(data.documento || ''));
        setValue(container, 'data-cnpj-target-razao', data.razao_social || '');
        setValue(container, 'data-cnpj-target-fantasia', data.nome_fantasia || data.razao_social || '');
        setValue(container, 'data-cnpj-target-telefone', data.telefone || '');
        setValue(container, 'data-cnpj-target-email', data.email || '');
        setValue(container, 'data-cnpj-target-endereco', data.endereco || '');

        if (data.cep) {
            var cepTarget = queryTarget(container, 'data-cnpj-target-cep');
            if (cepTarget) {
                cepTarget.value = window.PiscinarCepLookup && typeof window.PiscinarCepLookup.formatCep === 'function'
                    ? window.PiscinarCepLookup.formatCep(data.cep)
                    : data.cep;
            }
        }
    }

    function hasExistingTargetData(container) {
        return [
            'data-cnpj-target-razao',
            'data-cnpj-target-fantasia',
            'data-cnpj-target-telefone',
            'data-cnpj-target-email',
            'data-cnpj-target-endereco'
        ].some(function (attr) {
            var target = queryTarget(container, attr);
            return target && String(target.value || '').trim() !== '';
        });
    }

    function dispatchFound(container, detail) {
        var event = new CustomEvent('piscinar:cnpj-found', {
            bubbles: true,
            detail: detail
        });
        container.dispatchEvent(event);
    }

    async function fetchApi(cnpj) {
        var response = await fetch(API_BASE + encodeURIComponent(cnpj), {
            headers: { 'Accept': 'application/json' }
        });

        if (response.status === 404) {
            throw new Error('CNPJ não encontrado na BrasilAPI.');
        }

        if (!response.ok) {
            throw new Error('Não foi possível consultar o CNPJ na BrasilAPI.');
        }

        return response.json();
    }

    async function fetchLocal(container, cnpj) {
        var endpoint = container.getAttribute('data-cnpj-local-endpoint');
        if (!endpoint) {
            return null;
        }

        var glue = endpoint.indexOf('?') === -1 ? '?' : '&';
        var response = await fetch(endpoint + glue + 'documento=' + encodeURIComponent(cnpj), {
            headers: { 'Accept': 'application/json' }
        });

        if (response.status === 404) {
            return null;
        }

        var body = await response.json();
        if (!response.ok) {
            throw new Error(body && body.mensagem ? body.mensagem : 'Não foi possível consultar a base local.');
        }

        return body;
    }

    async function lookup(container) {
        var input = container.querySelector('[data-cnpj-input]');
        var button = container.querySelector('[data-cnpj-button]');
        var mode = container.getAttribute('data-cnpj-mode') || 'direct';
        var cnpj = onlyDigits(input ? input.value : '');

        if (!input) {
            return;
        }

        input.value = formatCnpj(cnpj);
        if (cnpj.length !== 14) {
            setFeedback(container, 'danger', 'Informe um CNPJ com 14 digitos.');
            input.focus();
            return;
        }

        if (mode === 'confirm' && hasExistingTargetData(container)) {
            var confirmed = window.confirm('Deseja substituir os dados existentes pelos dados retornados da BrasilAPI?');
            if (!confirmed) {
                return;
            }
        }

        setFeedback(container, 'success', '');
        setLoading(button, true);

        try {
            if (mode === 'local-first') {
                var local = await fetchLocal(container, cnpj);
                if (local && local.tipo === 'fornecedor' && local.fornecedor) {
                    var fornecedor = normalizeFornecedor(local.fornecedor);
                    fillFields(container, fornecedor);
                    dispatchFound(container, { source: 'local', tipo: 'fornecedor', data: fornecedor });
                    setFeedback(container, 'success', 'Fornecedor encontrado na base.');
                    return;
                }

                if (local && local.tipo === 'cliente' && local.cliente) {
                    var cliente = normalizeCliente(local.cliente);
                    fillFields(container, cliente);
                    dispatchFound(container, { source: 'local', tipo: 'cliente', data: cliente });
                    setFeedback(container, 'warning', 'CNPJ encontrado como cliente. Salve como fornecedor antes de continuar.');
                    return;
                }
            }

            var apiData = normalizeApi(await fetchApi(cnpj), cnpj);
            fillFields(container, apiData);
            dispatchFound(container, { source: 'api', tipo: 'cnpj', data: apiData });
            setFeedback(container, mode === 'local-first' ? 'warning' : 'success', mode === 'local-first'
                ? 'Dados da BrasilAPI preenchidos. Salve o fornecedor antes de continuar.'
                : 'Dados do CNPJ preenchidos.');
        } catch (error) {
            dispatchFound(container, { source: 'error', tipo: 'error', error: error });
            setFeedback(container, 'danger', error.message || 'Erro ao consultar CNPJ.');
        } finally {
            setLoading(button, false);
        }
    }

    function bind(container) {
        var input = container.querySelector('[data-cnpj-input]');
        var button = container.querySelector('[data-cnpj-button]');

        if (!input || !button || container.dataset.cnpjBound === '1') {
            return;
        }

        container.dataset.cnpjBound = '1';
        input.addEventListener('input', function () {
            input.value = formatCnpj(input.value);
        });
        input.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter') {
                return;
            }

            event.preventDefault();
            lookup(container);
        });
        button.addEventListener('click', function () {
            lookup(container);
        });
    }

    function bindAll(root) {
        var scope = root || document;
        scope.querySelectorAll('[data-cnpj-lookup]').forEach(bind);
    }

    document.addEventListener('DOMContentLoaded', function () {
        bindAll(document);
    });

    window.PiscinarCnpjLookup = {
        bindAll: bindAll,
        formatCnpj: formatCnpj,
        onlyDigits: onlyDigits
    };
})(window, document);
