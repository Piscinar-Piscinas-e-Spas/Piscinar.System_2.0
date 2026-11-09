// Run: node tests/parcelas_maquininha.browser.cjs [path-to-chromium-browser]
// Uses both real forms, shared composition code and currency masks in an isolated browser.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const { spawnSync } = require('node:child_process');
const root = path.resolve(__dirname, '..');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'maquininha-browser-'));
const browser = process.argv[2] || 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';

function runTests(config) {
    const result = document.createElement('pre');
    result.id = 'test-result';
    document.body.append(result);
    try {
        const check = (ok, message) => { if (!ok) throw new Error(message); };
        const el = id => document.getElementById(id);
        const rows = () => [...document.querySelectorAll('#parcelasTable tbody tr')];
        const alerts = [];
        window.alert = message => alerts.push(message);
        window.confirm = () => true;
        const composicao = ComposicaoComercial.init(config);
        const item = { nome: 'Teste', quantidade: 1, valorUnitario: 39749.56, desconto: 0, freteItem: 0 };
        const edit = (row, selector, value) => {
            const input = rows()[row].querySelector(selector);
            input.value = value;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        };
        const toggle = checked => {
            el('jurosMaquininha').checked = checked;
            el('jurosMaquininha').dispatchEvent(new Event('change', { bubbles: true }));
        };
        composicao.setItens([item], []);
        toggle(true);
        check(!el('jurosMaquininha').checked && alerts.length === 1, 'Requires credit installments');
        el('condicaoPagamento').value = 'parcelado';
        el('condicaoPagamento').dispatchEvent(new Event('change'));
        el('qtdParcelas').value = 11;
        el('qtdParcelas').dispatchEvent(new Event('input'));
        edit(0, '.parcela-valor', '15.900,00');
        edit(1, '.parcela-tipo', 'Crédito Stone');
        check(composicao.getState().parcelas[10].valor === 2384.92, 'Original last installment cents');
        check(!composicao.validarParcelas(), 'Original distribution closes');
        toggle(true);
        check(el('jurosMaquininha').checked, 'Interest enabled');
        check(rows()[0].querySelector('.parcela-valor').readOnly, 'Pix locked');
        check(el('qtdParcelas').disabled && el('condicaoPagamento').disabled, 'Structure locked');
        check(rows()[1].querySelector('.parcela-percentual').readOnly && rows()[1].querySelector('.parcela-tipo').disabled, 'Percentage and type locked');
        const baseBefore = composicao.getState().parcelas.map(p => p.valor);
        const datesBefore = composicao.getState().parcelas.map(p => p.vencimento);
        edit(1, '.parcela-valor', '2.500,00');
        rows()[1].querySelector('.parcela-repetir').click();
        let saved = composicao.getState().parcelas;
        check(saved.slice(1).every(p => p.valor_cliente === 2500), 'Repeat credit amount');
        check(JSON.stringify(saved.map(p => p.valor)) === JSON.stringify(baseBefore), 'Principal not redistributed');
        check(JSON.stringify(saved.map(p => p.vencimento)) === JSON.stringify(datesBefore), 'Repeat preserves dates');
        check(!composicao.validarParcelas(), 'Example saves');
        check(el('resumoPagamento').textContent.includes('1.150,44') && el('resumoPagamento').textContent.includes('40.900,00'), 'Summary separates interest');
        rows()[1].dispatchEvent(new MouseEvent('dblclick', { bubbles: true }));
        rows()[1].dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true }));
        check(rows().length === 11, 'Context gestures cannot change structure in interest mode');
        edit(2, '.parcela-valor', '2.000,00');
        check(composicao.validarParcelas().includes('menor'), 'Reject below base');
        rows()[2].querySelector('.parcela-repetir').click();
        check(composicao.getState().parcelas[3].valor_cliente === 2500, 'Invalid repeat is atomic');
        edit(2, '.parcela-valor', '2.500,00');
        edit(2, '.parcela-venc', '2027-01-10');
        check(composicao.getState().parcelas[2].vencimento === '2027-01-10', 'Due date remains editable');
        composicao.setItens([{ ...item, valorUnitario: 40000 }], []);
        check(composicao.validarParcelas().includes('total foi alterado'), 'Changed total blocks save');
        check(composicao.getState().parcelas[1].valor_cliente === 2500 && composicao.getState().parcelas[1].valor === 2384.96, 'Changing total does not overwrite amounts');
        composicao.setItens([item], []);
        window.confirm = () => false;
        toggle(false);
        check(el('jurosMaquininha').checked, 'Cancel discard keeps interest');
        window.confirm = () => true;
        toggle(false);
        check(!el('jurosMaquininha').checked && !el('qtdParcelas').disabled, 'Disable restores structure');
        check(composicao.getState().parcelas.every(p => p.valor_cliente == null), 'Disable clears customer amounts');
        // Reopen persisted installments, including another operator and an earlier installment.
        saved = saved.map(p => ({ ...p, manual: true }));
        saved[5].tipoPagamento = 'Crédito Infinite';
        saved[5].valor_cliente = 2600;
        composicao.setParcelas(saved);
        check(el('jurosMaquininha').checked && rows()[1].querySelector('.parcela-valor').value === '2.500,00', 'Editing restores mode and customer values');
        edit(3, '.parcela-valor', '2.550,00');
        rows()[3].querySelector('.parcela-repetir').click();
        const repeated = composicao.getState().parcelas;
        check(repeated[1].valor_cliente === 2500 && repeated[5].valor_cliente === 2600 && repeated[10].valor_cliente === 2550, 'Repeat skips earlier installments and other operators');
        check(repeated[0].valor === 15900 && repeated[0].valor_cliente == null, 'Repeat preserves Pix');
        check(!composicao.validarParcelas(), 'Reopened document still validates');
        composicao.reset();
        check(!el('jurosMaquininha').checked && !el('condicaoPagamento').disabled && el('resumoPagamento').hidden, 'Reset clears interest mode');
        composicao.setItens([{ ...item, valorUnitario: 100 }], []);
        check(composicao.getState().parcelas[0].valor === 100 && !composicao.validarParcelas(), 'Normal cash payment unchanged');
        composicao.setParcelas([{ vencimento: '2026-10-19', valor: 100.01, tipoPagamento: 'Crédito Stone', manual: true, valor_cliente: 110 }]);
        check(!composicao.validarParcelas(), 'Reopened rounding tolerance preserved');
        result.textContent = 'PASS: example, cents, repetition, locks, validation, total changes, discard, reload and normal payment';
    } catch (error) {
        result.textContent = 'FAIL: ' + error.stack;
    }
}

for (const screen of ['vendas', 'servicos']) {
    const source = fs.readFileSync(path.join(root, screen, 'nova.php'), 'utf8');
    const selectorBlock = source.match(/seletores:\s*\{([\s\S]*?)\}/)[1];
    const seletores = Object.fromEntries([...selectorBlock.matchAll(/(\w+):\s*'([^']+)'/g)].map(m => [m[1], m[2]]));
    const config = { hoje: '2026-10-19', seletores, tiposPagamento: ['PIX', 'Crédito Stone', 'Crédito Infinite', 'Débito Stone'] };
    const markup = source.replace(/<\?php[\s\S]*?\?>|<\?=[\s\S]*?\?>/g, '').replace(/<script[\s\S]*?<\/script>/g, '');
    const html = '<!doctype html><meta charset="utf-8">' + markup
        + ['assets/js/br_input_masks.js', 'assets/js/composicao_comercial.js'].map(file => '<script>' + fs.readFileSync(path.join(root, file), 'utf8') + '</script>').join('')
        + '<script>(' + runTests.toString() + ')(' + JSON.stringify(config) + ')</script>';
    const fixture = path.join(temp, screen + '.html');
    fs.writeFileSync(fixture, html);
    const execution = spawnSync(browser, ['--headless', '--disable-gpu', '--no-first-run', '--allow-file-access-from-files', '--user-data-dir=' + path.join(temp, screen + '-profile'), '--virtual-time-budget=3000', '--dump-dom', pathToFileURL(fixture).href], { encoding: 'utf8', timeout: 30000, maxBuffer: 4 * 1024 * 1024 });
    const outcome = (execution.stdout || '').match(/<pre id="test-result">([\s\S]*?)<\/pre>/);
    console.log(screen + ': ' + (outcome ? outcome[1] : 'Browser did not finish: ' + (execution.error || execution.stderr)));
    if (!outcome || !outcome[1].startsWith('PASS:')) process.exitCode = 1;
}
