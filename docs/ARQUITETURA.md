# Arquitetura

## Ciclo de um pedido

```
public/index.php → Application::run()
   → Session (cookie endurecido) → Router::match()
   → Middleware: CSRF (todo POST) → auth / admin / guest (por rota)
   → Controller (valida entrada com Validator, chama o Service, devolve Response)
   → Service (regras de negócio, transações, auditoria)
   → Repository (SQL com PDO preparado)
   → View (PHP puro, tudo escapado com e())
   → Response + cabeçalhos de segurança (CSP, X-Frame-Options, HSTS...)
```

Exceções tratadas centralmente em `Application::handle()`:
`ValidationException` → volta ao formulário com erros por campo e valores antigos;
`BusinessException` → mensagem de erro na página; `HttpException` → 403/404/419; qualquer outra → log + página 500 genérica.

## Princípios

- **Controladores finos, regras nos Services**: `EmprestimoService`, `PagamentoService`, `CaixaService`… não conhecem HTTP.
- **Dinheiro em centavos inteiros** (`Support\Money`) — nunca `float` em somas.
- **Transações + bloqueio de linha** (`SELECT … FOR UPDATE`) em pagamento, estorno, aprovação, renegociação.
- **Numeração atômica** (`Support\Sequencias`): contratos e recibos nunca se repetem, mesmo com acessos simultâneos.
- **Saldo de caixa calculado**, nunca armazenado.
- **Atrasos por UPDATE em massa** (`AtrasosService`), executados no máximo a cada 5 min e no cron diário.
- **Sem estado oculto**: DI por construtor, `Container` com autowiring por reflexão.

## Importação (módulo `Importacao`)

`XlsxReader` (ZipArchive + SimpleXML, anti zip-bomb/XXE) → `ImportacaoService` (conversões, escolha do plano de parcelas,
conciliação). Tudo corre numa **transação**; na simulação lança `SimulacaoConcluida` e a transação é revertida, por isso o
relatório da simulação é exatamente o da importação real. Só aceita sistema vazio; nunca cria movimentos de caixa.

## Adicionar um módulo

1. Crie `app/Modules/Fornecedores/{Controllers,Services,Repositories,Views}` e um `routes.php`:

```php
return static function (Router $r): void {
    $r->get('/fornecedores', [FornecedorController::class, 'index'], ['auth']);
    $r->post('/fornecedores', [FornecedorController::class, 'guardar'], ['auth', 'admin']);
};
```

2. Registre `'Fornecedores'` em `config/modules.php`.
3. Views: `$this->render('fornecedores::index', [...])` → `app/Modules/Fornecedores/Views/index.php`.
4. Adicione as tabelas em `database/schema.sql` (com `IF NOT EXISTS`).

## Adicionar um canal de notificação (SMS/WhatsApp API)

Implemente `Notificacoes\Services\Canais\CanalInterface` (`nome`, `rotulo`, `destinatario`, `enviar`) e acrescente a
classe a `NotificacaoService::CANAIS`. Ele aparece automaticamente em Configurações → Notificações.

## Desempenho

- Consultas paginadas no SQL (nunca carrega tabelas inteiras); índices em estado/vencimento/cliente/data.
- Dashboard e relatórios por agregação (`SUM`/`COUNT`).
- Configurações lidas uma vez por pedido; um único CSS e JS pequenos, com *cache busting* (`?v=mtime`) e cache de 1 ano.
- Compressão e cache de estáticos via `.htaccess`; sem fontes externas, sem frameworks JS.
- Compatível com OPcache (sem `eval`, autoload PSR-4 simples).

## Acessibilidade (WCAG 2.1 AA como meta)

HTML semântico e *skip link* · um `<h1>` por página · rótulos associados a todos os campos, ajuda/erro ligados por
`aria-describedby`, `aria-invalid` · tabelas com `scope`, regiões rolantes focáveis · selos de estado com texto (nunca só cor) ·
foco visível e alvos ≥ 44 px · confirmações em `<dialog>` nativo · pesquisa com padrão *combobox* por teclado ·
`prefers-reduced-motion`, modo de alto contraste e impressão · contraste ≥ 4,5:1.
