(function (window, document) {
    'use strict';

    var API_BASE = 'https://brasilapi.com.br/api/cep/v1/';

    function onlyDigits(value) {
        return String(value || '').replace(/\D+/g, '').slice(0, 8);
    }

    function formatCep(value) {
        var digits = onlyDigits(value);
        if (digits.length > 5) {
            return digits.slice(0, 5) + '-' + digits.slice(5);
        }

        return digits;
    }

    function formatAddress(data) {
        var street = String(data && data.street ? data.street : '').trim();
        var neighborhood = String(data && data.neighborhood ? data.neighborhood : '').trim();
        var city = String(data && data.city ? data.city : '').trim();
        var state = String(data && data.state ? data.state : '').trim();
        var cep = formatCep(data && data.cep ? data.cep : '');
        var cityState = city && state ? city + '/' + state : (city || state);
        var formattedCep = cep ? 'CEP ' + cep : '';

        return [street, neighborhood, cityState, formattedCep].filter(function (part) {
            return part !== '';
        }).join(', ');
    }

    function setFeedback(container, type, message) {
        var feedback = container.querySelector('[data-cep-feedback]');
        if (!feedback) {
            return;
        }

        feedback.textContent = message || '';
        feedback.classList.remove('text-muted', 'text-danger', 'text-success');
        feedback.classList.add(type === 'success' ? 'text-success' : 'text-danger');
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

    async function lookup(container) {
        var input = container.querySelector('[data-cep-input]');
        var targetSelector = container.getAttribute('data-cep-target');
        var target = targetSelector ? document.querySelector(targetSelector) : null;
        var button = container.querySelector('[data-cep-button]');
        var digits = onlyDigits(input ? input.value : '');

        if (!input || !target) {
            return;
        }

        input.value = formatCep(digits);
        if (digits.length !== 8) {
            setFeedback(container, 'danger', 'Informe um CEP com 8 digitos.');
            input.focus();
            return;
        }

        setFeedback(container, 'success', '');
        setLoading(button, true);

        try {
            var response = await fetch(API_BASE + encodeURIComponent(digits), {
                headers: { 'Accept': 'application/json' }
            });

            if (response.status === 404) {
                throw new Error('CEP nao encontrado.');
            }

            if (!response.ok) {
                throw new Error('Nao foi possivel buscar o CEP.');
            }

            var data = await response.json();
            var address = formatAddress(data);
            if (!address) {
                throw new Error('CEP encontrado, mas sem endereco retornado.');
            }

            target.value = address;
            target.dispatchEvent(new Event('input', { bubbles: true }));
            target.dispatchEvent(new Event('change', { bubbles: true }));
            setFeedback(container, 'success', 'Endereco preenchido.');
        } catch (error) {
            setFeedback(container, 'danger', error.message || 'Erro ao buscar CEP.');
        } finally {
            setLoading(button, false);
        }
    }

    function bind(container) {
        var input = container.querySelector('[data-cep-input]');
        var button = container.querySelector('[data-cep-button]');

        if (!input || !button || container.dataset.cepBound === '1') {
            return;
        }

        container.dataset.cepBound = '1';
        input.addEventListener('input', function () {
            input.value = formatCep(input.value);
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
        scope.querySelectorAll('[data-cep-lookup]').forEach(bind);
    }

    document.addEventListener('DOMContentLoaded', function () {
        bindAll(document);
    });

    window.PiscinarCepLookup = {
        bindAll: bindAll,
        formatCep: formatCep,
        onlyDigits: onlyDigits
    };
})(window, document);
