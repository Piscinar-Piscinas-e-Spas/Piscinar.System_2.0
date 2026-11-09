// Run: node tests/compra_entrada.browser.cjs [path-to-chromium-browser]
// Exercises the real markup, masks and purchase script using an isolated browser profile.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const { spawnSync } = require('node:child_process');
const root = path.resolve(__dirname, '..');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'purchase-browser-'));
const browser = process.argv[2] || 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const markup = fs.readFileSync(path.join(root, 'compras/entrada.php'), 'utf8').replace(/<\?php[\s\S]*?\?>|<\?=[\s\S]*?\?>/g, '').replace(/<script[\s\S]*?<\/script>/g, '');
const bootstrap = {
    hoje: '2026-09-24', fornecedores: [{ id_fornecedor: 1, nome_fantasia: 'Fornecedor teste' }],
    produtos: [{ id: 1, nome: 'Zebra', custo: 9 }, { id: 2, nome: 'Água', custo: 100 }, { id: 3, nome: 'Bomba', custo: 20 }],
    endpoints: { salvarEntrada: '/test-only' }
};
async function runTests() {
    const result = document.createElement('pre');
    result.id = 'test-result';
    document.body.append(result);
    try {
        const check = (condition, message) => { if (!condition) throw new Error(message); };
        const el = (id) => document.getElementById(id);
        const rows = () => [...document.querySelectorAll('#itensNotaTable tbody tr[data-row-index]')];
        const names = () => rows().map((row) => row.cells[1].firstChild.textContent);
        const clickSort = (field) => document.querySelector(`[data-sort="${field}"] button`).click();
        const edit = (index, field, value) => {
            const input = rows()[index].querySelector(`[data-item-field="${field}"]`);
            input.value = value;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            return input;
        };
        const add = (name, quantity, cost) => {
            el('produtoBusca').value = name;
            el('itemQuantidadeTotal').value = quantity;
            el('itemQuantidadeLoja').value = quantity;
            el('itemQuantidadeEstoque').value = 0;
            el('itemCustoUnitario').value = cost;
            el('btnAdicionarItem').click();
        };
        add('Zebra', 2, '9,00'); add('Água', 10, '100,00'); add('Bomba', 1, '20,00');
        check(rows().length === 3, 'Add items');
        clickSort('descricao'); check(names().join(',') === 'Água,Bomba,Zebra', 'Portuguese alphabetical ascending');
        clickSort('descricao'); check(names().join(',') === 'Zebra,Bomba,Água', 'Alphabetical descending');
        clickSort('quantidade_total'); check(names().join(',') === 'Bomba,Zebra,Água', 'Numeric quantities ascending');
        clickSort('quantidade_total'); check(names().join(',') === 'Água,Zebra,Bomba', 'Numeric quantities descending');
        clickSort('custo_unitario'); check(names().join(',') === 'Zebra,Bomba,Água', 'Unit cost ascending');
        clickSort('custo_unitario'); check(names()[0] === 'Água', 'Unit cost descending');
        clickSort('subtotal_item'); check(names().join(',') === 'Zebra,Bomba,Água', 'Subtotal ascending');
        clickSort('subtotal_item'); check(names()[0] === 'Água', 'Subtotal descending');
        check(document.querySelector('[data-sort="subtotal_item"]').getAttribute('aria-sort') === 'descending', 'Accessible sort state');
        const input = edit(0, 'quantidade_total', '3');
        check(input.isConnected, 'Editing should preserve the input DOM');
        check(rows()[0].querySelector('[data-item-error]').textContent !== '', 'Invalid stock distribution reported');
        el('btnGerarParcelas').click();
        check(!document.querySelector('[data-parcela-field="valor"]'), 'Invalid distribution blocks installments');
        edit(0, 'quantidade_loja', '2'); edit(0, 'quantidade_estoque_auxiliar', '1');
        edit(0, 'custo_unitario', '26,3250'); edit(0, 'desconto_valor', '5,00');
        check(rows()[0].querySelector('[data-item-error]').textContent === '', 'Valid distribution');
        check(rows()[0].querySelector('[data-item-subtotal]').textContent.includes('73,98'), 'Discounted subtotal with four decimal cost');
        check(document.querySelector('[data-sort="subtotal_item"]').getAttribute('aria-sort') === 'none', 'Edit resets stale sorting indicator');
        edit(0, 'desconto_valor', '99,00');
        check(rows()[0].querySelector('[data-item-error]').textContent.includes('desconto'), 'Excessive discount rejected');
        edit(0, 'desconto_valor', '5,00');
        // Moving by keyboard and native drag/drop must update the same underlying order.
        rows()[0].querySelector('[data-drag-item]').dispatchEvent(new KeyboardEvent('keydown', { bubbles: true, altKey: true, key: 'ArrowDown' }));
        check(names().join(',') === 'Bomba,Água,Zebra', 'Keyboard move');
        const transfer = new DataTransfer();
        rows()[2].querySelector('[data-drag-item]').dispatchEvent(new DragEvent('dragstart', { bubbles: true, dataTransfer: transfer }));
        rows()[0].dispatchEvent(new DragEvent('dragover', { bubbles: true, cancelable: true, dataTransfer: transfer }));
        rows()[0].dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: transfer }));
        check(names().join(',') === 'Zebra,Bomba,Água', 'Drag/drop move');
        check(rows()[2].querySelector('[data-item-field="custo_unitario"]').value === '26,325', 'Cost precision survives reorder');
        // Removing a reordered row must remove that product only.
        rows()[1].querySelector('[data-item-index]').click();
        check(names().join(',') === 'Zebra,Água', 'Remove after sorting and dragging');
        el('valorFrete').value = '2,00'; el('valorDesconto').value = '1,00';
        el('valorDesconto').dispatchEvent(new Event('input', { bubbles: true }));
        el('btnGerarParcelas').click();
        check(document.querySelector('[data-parcela-field="valor"]').value === '92,98', 'Installment uses edited net total');
        let payload;
        window.fetch = async (url, options) => {
            payload = JSON.parse(options.body);
            return { ok: true, json: async () => ({ status: true }) };
        };
        el('fornecedorNomeFantasia').value = 'Fornecedor teste'; el('numeroNota').value = 'TESTE';
        el('formCompraEntrada').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await new Promise((resolve) => setTimeout(resolve, 0));
        check(payload.itens.map((item) => item.id_produto).join(',') === '1,2', 'Payload preserves chosen order');
        check(payload.itens[1].desconto_valor === 5 && payload.itens[1].subtotal_item === 73.98, 'Payload preserves discount and subtotal');
        check(payload.total_nota === 92.98 && payload.itens[1].quantidade_total === 3, 'Payload contains edited quantity and total');
        check(rows().length === 0, 'Successful save resets the form');
        result.textContent = 'PASS: inline edits, stock validation, discounts, sorting, drag/drop, keyboard, installments and saved payload';
    } catch (error) {
        result.textContent = 'FAIL: ' + error.stack;
    }
}
const html = '<!doctype html><meta charset="utf-8">' + markup + '<script>window.compraEntradaBootstrap=' + JSON.stringify(bootstrap) + '</script>'
    + ['assets/js/br_input_masks.js', 'assets/js/compra_entrada.js'].map((file) => '<script>' + fs.readFileSync(path.join(root, file), 'utf8') + '</script>').join('')
    + '<script>(' + runTests.toString() + ')()</script>';
const fixture = path.join(temp, 'fixture.html');
fs.writeFileSync(fixture, html);
const execution = spawnSync(browser, ['--headless', '--disable-gpu', '--no-first-run', '--allow-file-access-from-files', '--user-data-dir=' + path.join(temp, 'profile'), '--virtual-time-budget=3000', '--dump-dom', pathToFileURL(fixture).href], { encoding: 'utf8', timeout: 30000, maxBuffer: 4 * 1024 * 1024 });
const outcome = (execution.stdout || '').match(/<pre id="test-result">([\s\S]*?)<\/pre>/);
console.log(outcome ? outcome[1] : 'Browser test did not finish: ' + (execution.error || execution.stderr));
process.exitCode = outcome && outcome[1].startsWith('PASS:') ? 0 : 1;
