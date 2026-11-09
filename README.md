# Piscinar.System_2.0

## Kits e produtos compostos

Na atualização de outra instalação, execute `database/produtos_composicao.sql`
antes de disponibilizar o código. A migração mantém os produtos existentes como
simples e preserva seus saldos; não cadastra composições automaticamente. Também
ajusta a precisão dos saldos para 3 casas e dos custos para 4 casas decimais.
As tabelas de estoque devem usar InnoDB.

Em **Produtos → Cadastrar/Editar → Tipo e composição do produto**, escolha:

- **Simples:** produto físico sem composição.
- **Kit:** agrupamento com preço próprio e saldo sempre zero. Compras, vendas
  e serviços movimentam os componentes, multiplicados pela quantidade do kit.
- **Composto:** unidade física com saldo próprio. Comprar ou vender a unidade
  não movimenta suas peças internas.

Adicione produtos já cadastrados e informe a quantidade de cada componente.
**Faz parte de** mostra os kits e compostos que utilizam aquela peça. Grupos e
subgrupos continuam sendo classificações independentes. É possível declarar a
composição de um produto simples já estocado sem alterar suas quantidades.
Depois disso, alterações na composição de um composto exigem saldo zero.
Converter um produto com saldo em kit é bloqueado.

Para um produto composto, abra **Montar / Desmontar e consultar histórico**,
escolha quantidade e local, gere a prévia e confirme. A desmontagem libera
somente os componentes imediatos: desmontar um retorno pode liberar um acabamento
inteiro; tampa e bolinha exigem a desmontagem posterior desse acabamento.
Subkits são expandidos, pois não possuem saldo próprio. A montagem faz o inverso.
O histórico permite estornar a operação se houver saldo suficiente.

O custo líquido da linha de compra do kit é rateado automaticamente por
`quantidade × custo de referência` dos componentes físicos. Esses custos devem
ser positivos; a tela informa qual cadastro precisa ser preenchido. A montagem
transfere o custo das peças para a unidade; a desmontagem distribui o custo da
unidade proporcionalmente às peças. O tratamento dos encargos gerais da nota
permanece o existente. O kit aparece uma única vez nos totais comerciais.

As movimentações armazenam produtos, nomes, locais, quantidades e valores usados
na operação. Estornos usam esse histórico, mesmo após uma alteração do kit.
Documentos antigos continuam usando sua reversão original. Kits ficam fora do
inventário físico e da transferência; transfira ou conte seus componentes.
Confirmações de montagem são protegidas contra repetição e prévias desatualizadas.
Cadastros abertos antes de uma alteração de estoque exigem reabertura para salvar.

Validação local (os testes de banco usam apenas tabelas temporárias da conexão):

```powershell
C:\xampp\php\php.exe tests/produto_composicao_test.php
C:\xampp\php\php.exe tests/kit_documentos_test.php
C:\xampp\php\php.exe tests/compra_entrada_repository_test.php
node tests/produto_composicao.browser.cjs
```

O teste de navegador usa um perfil temporário do Edge. É possível passar o
caminho de outro Chromium como argumento. O bloqueio transacional da composição
é compartilhado pelos escritores de estoque para impedir alterações conflitantes.

## Configuração de ambiente (`BASE_URL`)


## Sessão: cookie de autenticação e lifetime

A aplicação define o cookie de sessão com `lifetime = 0` por padrão. Isso significa que o cookie é de sessão e expira ao fechar o navegador.

> Observação: alguns navegadores podem restaurar abas/sessões após reinício, o que pode manter sessão ativa mesmo com `lifetime 0`, dependendo da configuração do cliente.

Também são aplicados os atributos de segurança do cookie de sessão:

- `HttpOnly: true`
- `Secure: true` quando a requisição estiver em HTTPS
- `SameSite: Lax`

### Override opcional para modo muito longo

Se for necessário um comportamento excepcionalmente longo, use a variável de ambiente `SESSION_COOKIE_LIFETIME_OVERRIDE` (em segundos).

- Padrão seguro: `0`
- Override opcional: valor inteiro positivo (ex.: `2592000` para ~30 dias)

Exemplo:

```bash
SESSION_COOKIE_LIFETIME_OVERRIDE=2592000 php -S localhost:8000
```


O sistema lê `BASE_URL` da variável de ambiente em `config.php`.

- O sistema detecta automaticamente a base da URL atual (raiz ou subpasta).
- Se `BASE_URL` estiver definido e **coincidir** com a rota detectada, ele é mantido.
- Se `BASE_URL` estiver definido mas **conflitar** com a rota real da requisição, o sistema prioriza a rota detectada para evitar links quebrados (404).

> Dica: para cenários em que o mesmo código precisa funcionar em host raiz **e** host com subpasta (ex.: DNS interno + localhost), você pode deixar `BASE_URL` não definido **ou** mesmo que esteja definido incorretamente, a autodetecção passa a prevalecer em caso de conflito.

### Desenvolvimento local

Subpasta:

```bash
BASE_URL=/piscinar.system_2.0 php -S localhost:8000
```

Raiz do domínio:

```bash
BASE_URL='' php -S localhost:8000
```

### Produção

Defina `BASE_URL` no ambiente do servidor web/PHP-FPM (ou no processo do PHP):

- Subpasta: `BASE_URL=/piscinar.system_2.0`
- Raiz do domínio: `BASE_URL=''`

## Helper global para links

O `config.php` expõe a função `app_url($path)` para montar URLs absolutas da aplicação sem barras duplicadas.

Exemplos:

- `app_url('index.php')` → `/index.php` (raiz) ou `/piscinar.system_2.0/index.php` (subpasta)
- `app_url('produtos/listar.php')`
- `app_url('assets/js/filtrar_produtos.js')`

Use `app_url(...)` em páginas dentro da raiz, pastas e subpastas para manter a navegação consistente em qualquer ambiente.

## Cadastro de clientes

Foi adicionada estrutura de CRUD para clientes em:

- `clientes/cadastrar.php`
- `clientes/listar.php`
- `clientes/editar.php`
- `clientes/excluir.php`

### Regras de obrigatoriedade

Para o fluxo atual do negócio, apenas estes campos são obrigatórios:

- `nome_cliente`
- `telefone_contato`

Campos opcionais:

- `cpf_cnpj`
- `email_contato`
- `endereco`

### Script SQL da tabela

Use o arquivo `database/clientes.sql` para criar a tabela inicial.

### Padrão de nomenclatura recomendado (evitar confusão futura)

- **Tabela no plural, em minúsculo:** `clientes`
- **PK explícita por entidade:** `id_cliente`
- **Campos descritivos e consistentes:**
  - `nome_cliente`
  - `telefone_contato`
  - `cpf_cnpj`
  - `endereco`
  - `email_contato`
- **Campos técnicos padrão:** `created_at` e `updated_at`

Esse padrão facilita consultas, manutenção e leitura do banco ao longo do crescimento do sistema.

## Produtos: controle de estoque, estoque mínimo e ponto de compra

Para habilitar os novos campos no CRUD de produtos, execute o script:

- `database/produtos_estoque.sql`

Ele adiciona na tabela `produtos`:

- `controle_estoque` (obrigatório, padrão `0`)
- `estoque_minimo` (obrigatório apenas quando `controle_estoque = 1`, validado no formulário)
- `ponto_compra` (opcional)

## ID com auto incremento e exibição com 6 dígitos (MySQL/phpMyAdmin)

No MySQL, o recomendado é manter `id_cliente` como **INT AUTO_INCREMENT** (valor numérico real) e apenas formatar a exibição com zeros à esquerda.

### 1) Garantir coluna auto incremento

No phpMyAdmin (aba **Estrutura**):
- Tipo: `INT UNSIGNED`
- Índice: `PRIMARY`
- A_I (Auto Increment): marcado

SQL equivalente:

```sql
ALTER TABLE clientes
MODIFY id_cliente INT UNSIGNED NOT NULL AUTO_INCREMENT;
```

### 2) Exibir sempre com 6 dígitos

Use `LPAD` em consultas ou `str_pad` no PHP.

Exemplo SQL:

```sql
SELECT LPAD(id_cliente, 6, '0') AS codigo_cliente, nome_cliente
FROM clientes;
```

No sistema, a listagem já exibe o ID nesse formato (`000001`, `000245`, etc.), sem perder a integridade do auto incremento.

## Autenticação por sessão (`REQUIRE_AUTH`)

A proteção adicionada no projeto é **por sessão PHP**, não por token externo automático.

### Quando o login é exigido

- `REQUIRE_AUTH` **ausente**: padrão seguro com autenticação obrigatória (`true`).
- `REQUIRE_AUTH=true`: páginas protegidas exigem usuário na sessão.
- `REQUIRE_AUTH=false`: desativa a proteção (uso apenas em ambiente controlado/desenvolvimento).

### O login é no próprio projeto ou em outra instância?

Pode ser dos dois jeitos:

1. **No próprio projeto**: sua tela de login deve gravar os dados na `$_SESSION`.
2. **Em outra instância**: funciona se ela compartilhar a mesma sessão PHP (mesmo domínio/cookie/sessão) e preencher as chaves esperadas.

### Chaves de sessão aceitas

Por padrão, o middleware reconhece:

- ID do usuário: `auth_user_id`, `usuario_id`, `user_id`
- Objeto de usuário: `auth_user`, `usuario`, `user`

Se sua outra instância usa nomes diferentes, configure:

- `AUTH_SESSION_ID_KEYS` (lista separada por vírgula)
- `AUTH_SESSION_USER_KEYS` (lista separada por vírgula)

Exemplo:

```bash
REQUIRE_AUTH=true
AUTH_SESSION_ID_KEYS=cliente_id,usuario_logado_id
AUTH_SESSION_USER_KEYS=cliente_auth,usuario_logado
```

## Login por sessão (usuário e senha)


### Recuperação / troca de senha com token de aprovação

- A tela de login possui o link **"Esqueci a senha"**.
- O fluxo exige gerar um token numérico de 6 dígitos, enviado para `piscinar2014@gmail.com`.
- O token tem validade de 15 minutos e uso único.
- Toda alteração de senha dispara e-mail de confirmação para o mesmo endereço.
- Se o servidor não tiver transporte SMTP/sendmail ativo, o conteúdo do e-mail é salvo em `storage/mail_fallback.log` para reenvio operacional.

### Arquivos adicionados

- `login.php`: autenticação com `password_verify`, sessão e resposta JSON para UX dinâmica.
- `logout.php`: encerra sessão e redireciona para login.
- `session-expired.php`: modal visual de sessão expirada com redirecionamento automático.
- `database/usuarios.sql`: criação da tabela `usuarios` + usuário inicial.
- `forgot-password.php`: fluxo de recuperação de senha com token numérico de aprovação enviado por e-mail.

### Requisitos de ambiente

- Para obrigar login em todos os módulos protegidos:

```bash
REQUIRE_AUTH=true
```

### Comportamento de sessão

- Cookie de sessão com `lifetime=0` (expira ao fechar navegador).
- Timeout de inatividade no servidor: **3h30** (12600 segundos).
- Ao expirar, o usuário é redirecionado para uma tela com modal informando o fim da sessão.
