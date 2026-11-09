// Real PHP composition partial rendered using connection-local temporary fixtures.
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { spawnSync } = require('node:child_process');
const { pathToFileURL } = require('node:url');
const root = path.resolve(__dirname, '..');
const rendered = spawnSync('C:\\xampp\\php\\php.exe', ['tests/produto_composicao_test.php', '--render'], {cwd: root, encoding: 'utf8'});
const encoded = rendered.stdout.match(/FIXTURE_BASE64:([^\r\n]+)/);
if (rendered.status !== 0 || !encoded) throw new Error(rendered.stdout + rendered.stderr);
const markup = Buffer.from(encoded[1], 'base64').toString('utf8').replace(/<script[\s\S]*?<\/script>/g, '');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'composition-browser-'));
const browser = process.argv[2] || 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
function runTests() {
    const output = document.createElement('pre'); output.id = 'test-result'; document.body.append(output);
    try {
        const check = (ok, message) => { if (!ok) throw new Error(message); };
        const el = id => document.getElementById(id);
        const type = el('tipo-produto');
        const rows = () => [...el('composicao-linhas').rows];
        check(type.value === 'kit' && el('controle_estoque').disabled && !el('controle_estoque').checked, 'Kit has no own stock control');
        check(el('produto-form-qtd-loja').readOnly && el('produto-form-qtd-loja').value === '0', 'Kit stock is zero and readonly');
        check(rows().length === 1, 'Persisted composition rendered');
        el('componente-busca').value = 'Retorno'; el('componente-busca').dispatchEvent(new Event('input'));
        check(el('componente-selecao').options.length === 2, 'Product name search');
        el('componente-selecao').value = el('test-product-ids').dataset.return;
        el('componente-adicionar').click();
        check(rows().length === 2, 'Add component');
        el('componente-adicionar').click();
        check(rows().length === 2 && el('composicao-erro').textContent.includes('já está'), 'Prevent duplicate component');
        type.value = 'composto'; type.dispatchEvent(new Event('change'));
        check(el('controle_estoque').checked && !el('produto-form-qtd-loja').readOnly, 'Composed product owns stock');
        rows()[1].querySelector('input[type=number]').value = '2';
        check(new FormData(el('test-form')).get('componentes[1][quantidade]') === '2', 'Quantity submitted');
        rows()[1].querySelector('button').click();
        check(rows().length === 1, 'Remove component');
        type.value = 'simples'; type.dispatchEvent(new Event('change'));
        check(el('composicao-editor').hidden && ![...new FormData(el('test-form')).keys()].some(key => key.startsWith('componentes[')), 'Simple product submits no composition');
        type.value = 'kit'; type.dispatchEvent(new Event('change'));
        check(!el('composicao-editor').hidden && rows()[0].querySelector('input').disabled === false, 'Switch back restores editable composition');
        output.textContent = 'PASS: real product form, type separation, kit zero stock, search, add/remove, quantities and duplicate validation';
    } catch (error) { output.textContent = 'FAIL: ' + error.stack; }
}
const html = '<!doctype html><meta charset="utf-8">' + markup
    + '<script>' + fs.readFileSync(path.join(root, 'assets/js/produto_composicao.js'), 'utf8') + '</script>'
    + '<script>document.addEventListener("DOMContentLoaded", ' + runTests.toString() + ')</script>';
const fixture = path.join(temp, 'fixture.html'); fs.writeFileSync(fixture, html);
const execution = spawnSync(browser, ['--headless', '--disable-gpu', '--no-first-run', '--allow-file-access-from-files', '--user-data-dir=' + path.join(temp, 'profile'), '--virtual-time-budget=3000', '--dump-dom', pathToFileURL(fixture).href], {encoding: 'utf8', timeout: 30000, maxBuffer: 4 * 1024 * 1024});
const outcome = (execution.stdout || '').match(/<pre id="test-result">([\s\S]*?)<\/pre>/);
console.log(outcome ? outcome[1] : 'Browser test did not finish: ' + (execution.error || execution.stderr));
process.exitCode = outcome && outcome[1].startsWith('PASS:') ? 0 : 1;
