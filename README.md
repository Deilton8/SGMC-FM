# SGMC — Sistema de Gestão de Microcrédito (PHP MVC modular)

Reimplementação em **PHP 8.1+ / MySQL-MariaDB** do SGMC original (que usava Google Sheets + Apps Script),
pensada para **hospedagem compartilhada (HostGator/cPanel)**: sem Composer, sem Node, sem SSH.

## Funcionalidades

| Área | O que faz |
|---|---|
| **Clientes** | Cadastro completo (BI, NUIT, contactos, fiador), estados Ativo/Bloqueado, perfil com histórico financeiro |
| **Empréstimos** | Simulação em tempo real, ciclo Pendente → Ativo → Liquidado, atrasos automáticos, **renegociação** (admin), cancelar/excluir |
| **Pagamentos** | Parciais/totais/adiantados, multa sugerida, **recibo imprimível**, **estorno** (admin) com reposição exata |
| **Caixa** | Livro de movimentos; saldo sempre calculado; entradas/saídas manuais; desembolsos e recebimentos automáticos |
| **Relatórios** | Clientes, Empréstimos, Caixa, Pagamentos, Inadimplentes, Financeiro — tela, impressão/PDF e exportação CSV (Excel) |
| **Notificações** | Lembretes e avisos de atraso por e-mail (cron), histórico por contrato, link de WhatsApp com mensagem pronta |
| **Importação** | Traz os dados do sistema antigo (.xlsx do Google Sheets) com **simulação prévia**, conciliação e avisos; só em sistema vazio |
| **Administração** | Usuários (Administrador/Operador), configurações da empresa, financeiras, numeração, **auditoria** de ações |

## Requisitos

PHP **8.1+** (recomendado 8.2/8.3) com `pdo_mysql`, `mbstring`, `fileinfo` · MySQL 5.7+/MariaDB 10.3+ · Apache/LiteSpeed com `.htaccess`.

## Instalação

Veja **`docs/GUIA_INSTALACAO_HOSTGATOR.md`** (passo a passo completo). Em resumo: enviar os arquivos →
criar o banco no cPanel → abrir `https://seu-dominio/install.php` → configurar o cron diário.

## Estrutura

```
public/            ← única pasta exposta na web (index.php, install.php, assets/, uploads/)
app/
  Core/            ← framework mínimo: Router, Container (DI), Request/Response, View, Database (PDO),
                     Session, Csrf, Auth, Validator, Mailer, Logger...
  Modules/<Nome>/  ← Controllers/ Services/ Repositories/ Views/ routes.php
      Auth · Dashboard · Clientes · Emprestimos · Pagamentos · Caixa · Relatorios
      Configuracoes · Utilizadores · Notificacoes · Auditoria · Pesquisa · Importacao
  Views/           ← layouts e partials compartilhados
  Support/         ← helpers, Money (aritmética em centavos), Sequencias (numeração atômica)
config/            ← app.php (lê o .env) e modules.php (módulos ativos)
database/          ← schema.sql (idempotente)
cron/diario.php    ← tarefa diária (atrasos, notificações, limpeza)
storage/           ← logs, sessões, cache (fora da web)
tests/             ← run.php (testes unitários) e router.php (servidor de desenvolvimento)
```

Fluxo: `Router → Middleware (CSRF, auth, admin) → Controller (fino) → Service (regras) → Repository (SQL) → View`.
Detalhes em `docs/ARQUITETURA.md`.

## Perfis

| Ação | Operador | Administrador |
|---|:-:|:-:|
| Clientes, empréstimos, pagamentos, caixa, relatórios | ✔ | ✔ |
| Editar condições de contrato **já ativo** (sem pagamentos) | — | ✔ |
| Renegociar contratos | — | ✔ |
| Estornar pagamentos | — | ✔ |
| Configurações, usuários, auditoria | — | ✔ |

## Segurança (resumo)

CSRF em todo POST · `password_hash` (bcrypt) · PDO com prepared statements · bloqueio após 5 logins falhados/15 min ·
sessão com cookie HttpOnly/SameSite/Secure, expiração por inatividade (2 h) e absoluta (12 h), ID regenerado no login ·
CSP estrita (sem scripts/estilos inline) + `X-Frame-Options`, `nosniff`, HSTS · saída sempre escapada ·
upload de logotipo validado pelo conteúdo real e sem execução de PHP em `uploads/` · CSV protegido contra injeção de fórmulas ·
estornos/renegociações validados no servidor · trilha de auditoria · `.env` e código fora da raiz web.

## Testes

```bash
php tests/run.php          # unitários (cálculo, dinheiro, validação, rotas, leitor de XLSX, datas da importação) — não precisa de banco
```

Os fluxos completos (login → cliente → empréstimo → pagamento → estorno → renegociação → relatórios) foram verificados
contra MariaDB com `ONLY_FULL_GROUP_BY` ativo, incluindo pagamentos simultâneos no mesmo contrato.

## Importar do sistema antigo

Configurações → **Importar dados** (ou `php cron/importar.php arquivo.xlsx --simular`). Passo a passo no guia (passo 9).
Exemplo sem dados reais para ensaiar: `tests/fixtures/sistema_antigo_exemplo.xlsx`.

## O que é diferente do sistema original (e por quê)

- **Sem credenciais padrão**: o administrador é criado por você na instalação.
- **Dinheiro em centavos inteiros** e a última parcela absorve o arredondamento (soma das parcelas = total, sempre).
- **Datas**: 31/jan + 1 mês = 28/fev (o original "transbordava" para março).
- **Pagamento acima do saldo é recusado** (o original descartava o excedente em silêncio).
- **Multa**: o tipo/valor das Configurações agora gera uma **sugestão** no formulário (o operador decide).
- **Contratos renegociados/cancelados com histórico não podem ser excluídos** (só Pendente/Cancelado).
- **PDF**: recibos e relatórios usam *Imprimir → Salvar como PDF* do navegador (zero dependências); Excel via CSV.
- **SMS/WhatsApp automáticos** exigem um gateway pago: há a interface `CanalInterface` para ligar um; enquanto isso,
  o botão de WhatsApp abre a conversa com a mensagem pronta.
- **BI e telefone do cliente são opcionais** (nos dados reais, a maioria dos clientes não tem BI); só o nome é obrigatório.
- Novos: auditoria, bloqueio de login, rotas protegidas por perfil, atalho de WhatsApp.
