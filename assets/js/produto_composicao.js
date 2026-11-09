document.addEventListener('DOMContentLoaded', () => {
    const type = document.getElementById('tipo-produto');
    if (!type) return;
    const body = document.getElementById('composicao-linhas');
    const select = document.getElementById('componente-selecao');
    const error = document.getElementById('composicao-erro');
    const options = [...select.options].map(option => ({value: option.value, text: option.textContent}));
    let index = Math.max(-1, ...[...body.querySelectorAll('input[name]')].map(input => Number(input.name.match(/componentes\[(\d+)\]/)?.[1] ?? -1))) + 1;
    document.getElementById('componente-busca').addEventListener('input', event => {
        const search = event.target.value.toLocaleLowerCase('pt-BR');
        select.replaceChildren();
        options.filter(option => !option.value || option.text.toLocaleLowerCase('pt-BR').includes(search)).forEach(option => {
            select.add(new Option(option.text, option.value));
        });
    });
    document.getElementById('componente-adicionar').addEventListener('click', () => {
        const id = select.value;
        if (!id) { error.textContent = 'Selecione um componente.'; return; }
        if ([...body.rows].some(row => row.dataset.componenteId === id)) {
            error.textContent = 'Este componente já está na lista. Ajuste sua quantidade.'; return;
        }
        error.textContent = '';
        const row = body.insertRow();
        row.dataset.componenteId = id;
        const label = row.insertCell();
        label.textContent = select.selectedOptions[0].textContent;
        const hidden = document.createElement('input');
        hidden.type = 'hidden'; hidden.name = `componentes[${index}][componente_id]`; hidden.value = id;
        label.append(hidden);
        const qty = document.createElement('input');
        qty.type = 'number'; qty.min = '0.001'; qty.max = '999999999'; qty.step = '0.001'; qty.required = true;
        qty.className = 'form-control'; qty.name = `componentes[${index++}][quantidade]`; qty.value = '1';
        qty.setAttribute('aria-label', `Quantidade de ${label.textContent}`);
        row.insertCell().append(qty);
        const remove = document.createElement('button');
        remove.type = 'button'; remove.className = 'btn btn-outline-danger btn-sm'; remove.textContent = 'Remover';
        remove.dataset.removerComponente = '';
        row.insertCell().append(remove);
    });
    body.addEventListener('click', event => {
        if (event.target.closest('[data-remover-componente]')) event.target.closest('tr').remove();
    });
    function sync() {
        const kit = type.value === 'kit';
        const simple = type.value === 'simples';
        document.getElementById('composicao-editor').hidden = simple;
        body.querySelectorAll('input').forEach(input => { input.disabled = simple; });
        document.getElementById('composicao-explicacao').textContent = kit
            ? 'Kit: comprar, vender ou usar em serviço movimenta os componentes. O kit sempre tem saldo zero e preço de venda próprio.'
            : simple ? 'Produto simples: possui seu próprio saldo, sem composição.'
            : 'Produto composto: comprar ou vender movimenta somente a unidade completa. As peças são liberadas na desmontagem manual, um nível por vez.';
        const control = document.getElementById('controle_estoque');
        control.disabled = kit;
        if (kit) control.checked = false;
        if (type.value === 'composto') control.checked = true;
        control.dispatchEvent(new Event('change'));
        ['produto-form-qtd-loja', 'produto-form-qtd-estoque'].forEach(id => {
            const input = document.getElementById(id);
            input.readOnly = kit;
            if (kit) input.value = '0';
        });
    }
    type.addEventListener('change', sync);
    sync();
});
