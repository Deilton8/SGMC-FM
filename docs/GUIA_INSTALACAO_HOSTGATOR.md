# Guia de instalação do SGMC na HostGator Brasil (cPanel)

Tempo estimado: 20–30 minutos. Não é preciso SSH, Composer nem conhecimentos de programação.

> **Aviso honesto:** os nomes exatos dos menus do cPanel podem variar um pouco conforme o plano e a data da
> última atualização da HostGator. Se não achar um item, use a **caixa de busca no topo do cPanel**.
> O sistema foi testado com PHP 8.3 + MariaDB 10.11; a instalação na HostGator em si segue o procedimento padrão do cPanel.

---

## 0. Antes de começar

| Você precisa de | Observação |
|---|---|
| Plano de hospedagem **com cPanel** | Qualquer plano compartilhado serve |
| Um **domínio** apontando para a hospedagem | Ex.: `seudominio.com.br` |
| O arquivo **`sgmc.zip`** (este projeto) | |
| PHP **8.1 ou superior** disponível | Todos os planos atuais oferecem |

Acesso ao cPanel: Portal do Cliente HostGator → **Hospedagem** → **Gerenciar** → **cPanel**.

---

## 1. Escolha onde instalar (3 opções)

| Opção | URL final | Quando usar |
|---|---|---|
| **A — Subdomínio (recomendada)** | `https://sgmc.seudominio.com.br` | Mais limpa e segura: só a pasta `public/` fica exposta |
| **B — Domínio principal** | `https://seudominio.com.br` | O sistema é o único uso do domínio |
| **C — Subpasta** | `https://seudominio.com.br/sgmc` | Você já tem um site no domínio principal |

Os passos 2 a 13 valem para as três; as diferenças estão marcadas em **[A]**, **[B]** e **[C]**.

---

## 2. Escolher a versão do PHP

1. cPanel → **Selecionar versão do PHP** (ou *MultiPHP Manager*).
2. Selecione **PHP 8.2** (ou 8.3) para o domínio/subdomínio do sistema.
3. Na aba **Extensões**, confirme marcadas: `pdo_mysql` (ou `mysqlnd`), `mbstring`, `fileinfo`, `openssl`.
4. (Opcional) Em *Opções*: `memory_limit` 128M e `upload_max_filesize` 2M já bastam.

---

## 3. Criar o subdomínio **[A]**

1. cPanel → **Domínios** (ou *Subdomínios*) → **Criar um novo domínio/subdomínio**.
2. Subdomínio: `sgmc` → fica `sgmc.seudominio.com.br`.
3. **Raiz do documento (Document Root):** `sgmc/public`
   *(desmarque "compartilhar a raiz do documento com o domínio principal" se aparecer).*
4. Salvar. Depois repita o passo 2 para este subdomínio, se o seletor de PHP listar cada domínio separadamente.

> Em **[B]** e **[C]** pule este passo.

---

## 4. Enviar os arquivos

1. cPanel → **Gerenciador de Arquivos** → entre na pasta pessoal (`/home/SEUUSUARIO`), **não** em `public_html`.
2. Clique em **Carregar** e envie `sgmc.zip`. Volte e **Extrair** o zip. Deve surgir a pasta **`sgmc`**
   contendo `app`, `config`, `database`, `public`, `storage`, `cron`, `docs`…
3. Onde colocar, por opção:

| Opção | O que fazer |
|---|---|
| **[A]** | Nada mais: a pasta `/home/SEUUSUARIO/sgmc` já está certa (o subdomínio aponta para `sgmc/public`) |
| **[B]** | Mantenha `/home/SEUUSUARIO/sgmc` **e copie o conteúdo de `sgmc/public/`** (inclui `.htaccess` — ative *Mostrar arquivos ocultos*) para dentro de `public_html/`. O `index.php` encontra a pasta `sgmc` sozinho |
| **[C]** | Mova a pasta `sgmc` inteira para `public_html/sgmc`. O `.htaccess` da raiz do projeto já bloqueia `app/`, `config/`, `storage/`… e encaminha para `public/` |

> Prefere FTP? Use FileZilla com os dados em cPanel → *Contas FTP*, e envie a pasta `sgmc` já descompactada.

---

## 5. Criar o banco de dados

1. cPanel → **Bancos de Dados MySQL** (ou *Assistente de Bancos de Dados MySQL*).
2. **Criar novo banco:** nome `sgmc` → o cPanel cria `SEUUSUARIO_sgmc`.
3. **Criar usuário:** nome `sgmc` → `SEUUSUARIO_sgmc`. Use **senha forte** (gerador do cPanel) e **anote**.
   Se o cPanel reclamar do tamanho, use um nome mais curto (ex.: `sg`).
4. **Adicionar usuário ao banco:** escolha o usuário e o banco → marque **TODOS OS PRIVILÉGIOS** → Salvar.
5. O servidor do banco é quase sempre **`localhost`**.

Anote: nome do banco, usuário, senha.

---

## 6. Ativar o SSL (HTTPS)

1. cPanel → **SSL/TLS Status** → selecione o domínio/subdomínio → **Executar AutoSSL** (certificado gratuito).
   Aguarde alguns minutos até o cadeado aparecer ao abrir o endereço com `https://`.
2. Com o SSL funcionando, abra `public/.htaccess` (Gerenciador de Arquivos → **Editar**) e **remova o `#`** das
   3 linhas de "forçar HTTPS". Salve.

> Dados financeiros só devem trafegar por HTTPS. Não pule este passo.

---

## 7. Conferir as permissões

No Gerenciador de Arquivos (clique direito → *Alterar permissões*):

| Item | Permissão |
|---|---|
| Pastas em geral | **755** |
| Arquivos em geral | **644** |
| `storage/logs`, `storage/sessions`, `storage/cache` e a pasta `uploads` dentro da pasta pública (`public/uploads`, ou `public_html/uploads` na opção B) | **755** (o PHP roda com o seu usuário, então 755 basta); se o instalador reclamar, use **775** |
| A pasta `sgmc` (precisa criar o `.env`) | **755** |

Nunca use 777.

---

## 8. Rodar o instalador

1. Abra **`https://sgmc.seudominio.com.br/install.php`** **[A]** · `https://seudominio.com.br/install.php` **[B]** ·
   `https://seudominio.com.br/sgmc/install.php` **[C]**.
2. A seção **1. Requisitos** deve estar toda com ✔. Se algo estiver ✖, corrija conforme a dica (passos 2 e 7) e recarregue.
3. Preencha:
   - **Banco de dados:** servidor `localhost`, nome/usuário/senha do passo 5.
   - **Empresa:** nome e o endereço (URL) — já vem detectado; confira que está com `https://` e **sem barra no fim**.
   - **Administrador:** seu nome, login e uma **senha forte** (mín. 8 caracteres). *Não existe senha padrão.*
   - *(Opcional)* marque **dados de exemplo** para treinar; **não** marque em produção.
4. **Instalar.** Ao terminar, o instalador tenta **apagar a si mesmo**.
5. **Confirme** que `public/install.php` (ou `public_html/install.php`) **não existe mais**; se existir, apague pelo Gerenciador de Arquivos.
6. Entre em `/login` com o administrador que você criou.

---

## 9. Importar os dados do sistema antigo (se houver)

Traz clientes, contratos, parcelas, pagamentos, caixa, configurações, logotipo e contas de usuário da exportação do
sistema antigo (Google Sheets / Apps Script). **Faça isto logo após instalar, antes de usar o sistema.**

**Pré-requisitos:** sistema recém-instalado e **vazio** (no instalador, *não* marque «dados de exemplo») e a extensão
PHP **zip** ativa (*Selecionar versão do PHP → Extensões*).

1. No Google Sheets do sistema antigo: **Arquivo → Fazer download → Microsoft Excel (.xlsx)**.
2. No novo sistema, como administrador: **Configurações → Importar dados**.
3. Escolha o `.xlsx` (até 10 MB) e clique em **Simular importação**. *Nada é gravado nesta etapa.*
4. Leia o relatório: totais, **avisos** e **conciliação** (saldo de caixa, pagamentos × caixa, desembolsos, saldos × parcelas).
5. Se estiver tudo certo, clique em **Importar agora**.
6. **Copie as senhas temporárias** das contas de usuário (aparecem uma única vez; as senhas do sistema antigo não são
   transferíveis). Cada pessoa troca a sua em *A minha conta*.

**O que o importador faz por você:** mantém os códigos (`CLI0001…`) e os números de contrato e de recibo; a numeração
continua depois do último; converte datas (número de série do Excel, texto ISO em UTC → hora de Maputo); descarta
parcelas "órfãs" de edições antigas (fica o plano que fecha com o valor total do contrato); atualiza atrasos pela data de hoje.
**O que ele nunca faz:** inventar movimentos de caixa, corrigir valores ou misturar com dados existentes.

**Depois de importar, confira:**
- **Caixa:** se o saldo ficou negativo, é porque o capital inicial nunca foi registrado — lance-o em *Caixa → Aporte de Capital*.
- **Contratos aprovados sem saída de caixa** (aparecem na conciliação): confirme se o dinheiro foi entregue e, se sim, lance a saída.
- **Clientes duplicados** (avisados pelo nome): reveja e bloqueie/exclua o que sobrar.
- **Contratos Pendentes:** nunca foram aprovados; só geram desembolso quando você os aprovar.

**Repetir na data da virada** (nova exportação): o importador só aceita sistema vazio. Para recomeçar:
phpMyAdmin → selecione o banco → *Selecionar tudo → Eliminar* (apaga as tabelas); apague `.env` e `storage/installed.lock`;
envie de novo `public/install.php`; reinstale (sem dados de exemplo) e importe a nova exportação.

*Sem navegador?* Com SSH: `php cron/importar.php arquivo.xlsx --simular` (e sem `--simular` para gravar).
Há um arquivo de exemplo, sem dados reais, em `tests/fixtures/sistema_antigo_exemplo.xlsx` para ensaiar.

---

## 10. Agendar a tarefa diária (cron)

Responsável por marcar parcelas/contratos em atraso, enviar notificações e limpar dados temporários.

1. cPanel → **Tarefas Cron**.
2. Em **Adicionar nova tarefa cron**, escolha "Uma vez por dia" ou preencha: minuto `0`, hora `9`, demais `*`.
   > O cron usa a **hora do servidor** (normalmente horário de Brasília). Moçambique está 5 h à frente do Brasil:
   > 9h em Brasília = 14h em Maputo. Escolha a hora que preferir.
3. **Comando** (troque `SEUUSUARIO`; use `ea-php82` se escolheu PHP 8.2, `ea-php83` para 8.3):

```
/usr/local/bin/php /home/SEUUSUARIO/sgmc/cron/diario.php >/dev/null 2>&1
```

   Se não funcionar, tente: `/opt/cpanel/ea-php82/root/usr/bin/php /home/SEUUSUARIO/sgmc/cron/diario.php`

4. **Alternativa por HTTP** (se o cron por linha de comando falhar): abra o arquivo `.env`, copie o valor de
   `CRON_TOKEN` e use:

```
wget -q -O /dev/null "https://sgmc.seudominio.com.br/cron/diario?token=COLE_O_TOKEN"
```

5. Teste na hora: em **Configurações → Notificações → Processar notificações agora**.

---

## 11. E-mail para lembretes (opcional, recomendado via SMTP)

1. cPanel → **Contas de e-mail** → crie `nao-responder@seudominio.com.br`.
2. Edite `sgmc/.env` e acrescente/ajuste (troque senha e domínio):

```
MAIL_DRIVER=smtp
MAIL_HOST="mail.seudominio.com.br"
MAIL_PORT=465
MAIL_ENCRYPTION=ssl
MAIL_USER="nao-responder@seudominio.com.br"
MAIL_PASS="senha-da-conta-de-email"
MAIL_FROM="nao-responder@seudominio.com.br"
MAIL_FROM_NAME="Nome da Empresa"
```

3. No sistema: **Configurações → Notificações** → ative, escolha os dias de antecedência e salve.
   Cada cliente precisa de **e-mail cadastrado**.
4. Para melhor entrega (não cair no spam), mantenha o SPF/DKIM do domínio ativos (cPanel → *Entregabilidade de e-mail*).

---

## 12. Primeiros passos no sistema

1. **Configurações → Empresa:** nome, telefone, endereço e **logotipo** (PNG/JPG/WebP até 300 KB).
2. **Configurações → Financeiro:** taxa padrão, tipo e valor da multa.
3. **Configurações → Numeração:** número inicial dos contratos/recibos (só avança, nunca recua).
4. **Caixa → Registrar entrada → Aporte de Capital:** lance o capital inicial.
5. **Usuários:** crie contas **Operador** para a equipe (use o Administrador só para gestão).
6. Cadastre um cliente de teste → crie um empréstimo → aprove → registre um pagamento → imprima o recibo.

---

## 13. Backup (não pule)

- **Banco:** cPanel → **phpMyAdmin** → selecione o banco → **Exportar** → *Rápido / SQL* → guarde o arquivo fora do servidor.
  Faça **semanal** (ou diário se houver muito movimento).
- **Arquivos:** cPanel → **Backup** → baixe o backup da pasta pessoal (inclui `.env` e `public/uploads`).
- Teste a restauração de vez em quando, em um banco de teste.

---

## 14. Checklist de segurança

- [ ] Site abre só em **HTTPS** e o redirecionamento do passo 6 está ativo
- [ ] `install.php` **apagado**
- [ ] Senha do administrador forte e **única**; contas individuais por pessoa
- [ ] Nenhum usuário "compartilhado"; desative contas de quem sai (Usuários → Estado: Inativo)
- [ ] `APP_DEBUG=false` no `.env`
- [ ] Backups agendados
- [ ] PHP atualizado (revise a versão a cada ano)
- [ ] Revise **Auditoria** periodicamente (estornos, renegociações, logins falhados)

---

## 15. Atualizar o sistema no futuro

1. Faça **backup** (passo 13).
2. Envie a nova versão **por cima**, preservando: `.env`, `storage/`, `public/uploads/`.
3. Se a versão trouxer alterações de banco, importe `database/schema.sql` pelo phpMyAdmin (é idempotente) e
   siga as notas da versão.

---

## 16. Problemas comuns

| Sintoma | Causa provável → solução |
|---|---|
| **Tela branca / erro 500** | Veja `storage/logs/app-AAAA-MM-DD.log` e `storage/logs/php-error.log`. Confirme PHP ≥ 8.1 (passo 2) |
| "Instalação incompleta: não foi encontrada a pasta app" | Estrutura errada (passo 4): `app/` deve estar uma pasta acima de `public/` (ou em `sgmc/` ao lado de `public_html`) |
| Página abre mas **sem estilo** / links quebrados | `APP_URL` no `.env` errado (http vs https, subpasta). Corrija, sem barra final |
| **404** em `/login`, `/clientes`… | `.htaccess` não foi copiado (arquivos ocultos!) ou a raiz do documento do subdomínio não é `sgmc/public` |
| Faz login mas **volta ao login** | `storage/sessions` sem permissão de escrita, ou `APP_URL` com `http://` num site em HTTPS |
| "Não foi possível conectar ao banco" | Use o nome **com prefixo** (`usuario_sgmc`), usuário adicionado ao banco com privilégios, servidor `localhost` |
| Logotipo não sobe | Extensão `fileinfo` desativada ou `public/uploads` sem permissão; imagem > 300 KB |
| E-mails não chegam | Cliente sem e-mail; use SMTP (passo 11); verifique spam e SPF/DKIM; veja o histórico no contrato |
| Cron não executa | Caminho do PHP (passo 10, comando alternativo) ou use a variante `wget` com token |
| Importação: «Falha ao receber o arquivo» | `upload_max_filesize`/`post_max_size` do PHP menores que o arquivo (cPanel → Selecionar versão do PHP → Opções) |
| Importação: «O sistema já tem dados» | A importação só aceita sistema vazio — reinstale sem «dados de exemplo» (veja o fim do passo 9) |
| Esqueci a senha do admin | phpMyAdmin → tabela `utilizadores` → ver nota abaixo |

**Redefinir a senha do administrador:** gere um hash em qualquer script PHP
(`<?php echo password_hash('NovaSenhaForte123', PASSWORD_DEFAULT);`) e cole-o na coluna `senha_hash` do usuário
na tabela `utilizadores` (phpMyAdmin). Depois apague o script.
