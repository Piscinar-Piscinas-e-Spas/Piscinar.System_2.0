(function (window) {
    'use strict';

    if (window.PiscinarMasks && window.PiscinarMasks.__brInputMasksLoaded) {
        return;
    }

    function onlyDigits(value, maxLength) {
        var digits = String(value || '').replace(/\D/g, '');

        if (typeof maxLength === 'number' && maxLength > 0) {
            return digits.slice(0, maxLength);
        }

        return digits;
    }

    function formatCpfCnpj(value) {
        var digits = onlyDigits(value, 14);

        if (digits.length <= 11) {
            return digits
                .replace(/(\d{3})(\d)/, '$1.$2')
                .replace(/(\d{3})(\d)/, '$1.$2')
                .replace(/(\d{3})(\d{1,2})$/, '$1-$2');
        }

        return digits
            .replace(/^(\d{2})(\d)/, '$1.$2')
            .replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
            .replace(/\.(\d{3})(\d)/, '.$1/$2')
            .replace(/(\d{4})(\d)/, '$1-$2');
    }

    function formatTelefoneBr(value) {
        var digits = onlyDigits(value, 11);

        if (digits.length <= 10) {
            return digits
                .replace(/^(\d{2})(\d)/, '($1) $2')
                .replace(/(\d{4})(\d{1,4})$/, '$1-$2');
        }

        return digits
            .replace(/^(\d{2})(\d)/, '($1) $2')
            .replace(/(\d{5})(\d{1,4})$/, '$1-$2');
    }

    function applyTelefoneMask(input) {
        if (!input) {
            return '';
        }

        input.value = formatTelefoneBr(input.value);
        return input.value;
    }

    function applyCpfCnpjMask(input) {
        if (!input) {
            return '';
        }

        input.value = formatCpfCnpj(input.value);
        return input.value;
    }

    function parseDecimal(value) {
        var text = String(value == null ? '' : value)
            .replace(/\s/g, '')
            .replace(/^R\$/i, '')
            .trim();

        if (!text) {
            return 0;
        }

        if (text.includes(',')) {
            text = text.replace(/\./g, '').replace(',', '.');
        }

        var parsed = Number(text.replace(/[^\d.-]/g, ''));
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function formatMoneyInput(value) {
        var digits = onlyDigits(value);
        if (!digits) {
            digits = '0';
        }

        var amount = Number(digits) / 100;
        return amount.toLocaleString('pt-BR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function applyMoneyMask(input) {
        if (!input) {
            return '';
        }

        input.value = formatMoneyInput(input.value);
        input.setSelectionRange(input.value.length, input.value.length);
        return input.value;
    }

    function selectOnFocus(input) {
        if (!input || input.readOnly || input.disabled) {
            return;
        }

        window.setTimeout(function () {
            input.select();
        }, 0);
    }

    function flashElement(element, variant) {
        if (!element) {
            return;
        }

        var className = variant === 'success' ? 'value-flash-success' : 'value-flash-info';
        element.classList.remove('value-flash-info', 'value-flash-success');
        void element.offsetWidth;
        element.classList.add(className);
        window.setTimeout(function () {
            element.classList.remove(className);
        }, 900);
    }

    function bindMoneyInputs(root, selector) {
        var scope = root || document;
        var fieldSelector = selector || '[data-money-input]';

        scope.querySelectorAll(fieldSelector).forEach(function (input) {
            if (input.dataset.moneyMaskBound === '1') {
                return;
            }

            input.dataset.moneyMaskBound = '1';
            input.addEventListener('focus', function () {
                selectOnFocus(input);
            });
            input.addEventListener('input', function () {
                applyMoneyMask(input);
            }, true);
            input.addEventListener('blur', function () {
                if (String(input.value || '').trim() === '') {
                    input.value = '0,00';
                    return;
                }

                applyMoneyMask(input);
            });
        });
    }

    function isPhoneInput(input) {
        if (!input || input.type === 'hidden' || input.type === 'email' || input.type === 'password') {
            return false;
        }

        if (input.matches('[data-phone-input], [data-telefone-input], input[type="tel"]')) {
            return true;
        }

        var haystack = [
            input.id,
            input.name,
            input.placeholder,
            input.getAttribute('aria-label')
        ].join(' ').toLowerCase();

        return /(telefone|phone|fone|celular)/.test(haystack);
    }

    function bindPhoneInputs(root, selector) {
        var scope = root || document;
        var inputs = selector
            ? scope.querySelectorAll(selector)
            : scope.querySelectorAll('input');

        inputs.forEach(function (input) {
            if (!isPhoneInput(input) || input.dataset.phoneMaskBound === '1') {
                return;
            }

            input.dataset.phoneMaskBound = '1';
            input.setAttribute('inputmode', 'numeric');
            if (!input.getAttribute('maxlength')) {
                input.setAttribute('maxlength', '15');
            }

            input.addEventListener('input', function () {
                applyTelefoneMask(input);
            });
            input.addEventListener('blur', function () {
                applyTelefoneMask(input);
            });
            applyTelefoneMask(input);
        });
    }

    function getPhoneEventTarget(event) {
        var target = event && event.target;

        if (!target || target.tagName !== 'INPUT') {
            return null;
        }

        return isPhoneInput(target) ? target : null;
    }

    function bindPhoneDelegation() {
        if (document.documentElement.dataset.phoneMaskDelegated === '1') {
            return;
        }

        document.documentElement.dataset.phoneMaskDelegated = '1';
        document.addEventListener('input', function (event) {
            var input = getPhoneEventTarget(event);
            if (input) {
                applyTelefoneMask(input);
            }
        }, true);
        document.addEventListener('blur', function (event) {
            var input = getPhoneEventTarget(event);
            if (input) {
                applyTelefoneMask(input);
            }
        }, true);
    }

    function bindAll(root) {
        bindPhoneDelegation();
        bindPhoneInputs(root || document);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            bindAll(document);
        });
    } else {
        bindAll(document);
    }

    window.PiscinarMasks = Object.assign({}, window.PiscinarMasks, {
        __brInputMasksLoaded: true,
        onlyDigits: onlyDigits,
        formatCpfCnpj: formatCpfCnpj,
        applyCpfCnpjMask: applyCpfCnpjMask,
        formatTelefoneBr: formatTelefoneBr,
        applyTelefoneMask: applyTelefoneMask,
        parseDecimal: parseDecimal,
        formatMoneyInput: formatMoneyInput,
        applyMoneyMask: applyMoneyMask,
        selectOnFocus: selectOnFocus,
        flashElement: flashElement,
        bindMoneyInputs: bindMoneyInputs,
        bindPhoneInputs: bindPhoneInputs,
        bindAll: bindAll
    });
})(window);
