# RECFLIX — Plataforma IPTV Premium

Plataforma completa de streaming e gerenciamento de listas IPTV autorizadas, com interface inspirada na Netflix, painel administrativo independente, importação real de M3U/M3U8 e player HLS.

> **Uso responsável:** utilize apenas listas e conteúdos para os quais você possui autorização de acesso e distribuição. A plataforma é um sistema de gerenciamento e reprodução de fontes autorizadas.

---

## 1. Requisitos

- PHP 8.1+ com extensões `pdo_mysql`, `curl`, `mbstring`, `openssl` (XAMPP 8.2 já inclui).
- MariaDB/MySQL 10.4+.
- Apache com `mod_headers` (XAMPP padrão).
- Navegador moderno com suporte a HLS (via hls.js) ou reprodução nativa.

## 2. Instalação (XAMPP / Windows)

O projeto já está em `C:\xampp\htdocs\recflix`.

```bash
# 1. Crie o banco, as tabelas e o superadministrador
C:\xampp\php\php.exe bin\install.php admin@recflix.local "Recflix@2026"

# 2. Abra a plataforma
http://localhost/recflix/          -> site do usuário
http://localhost/recflix/admin -> painel administrativo
```

Troque a senha inicial em **Minha conta → Segurança** após o primeiro acesso.

### Configuração

`config/config.php` concentra banco, fuso, limites e segurança. Também aceita variáveis de ambiente:

| Variável | Padrão |
|---|---|
| `RECFLIX_DB_HOST` | `127.0.0.1` |
| `RECFLIX_DB_PORT` | `3306` |
| `RECFLIX_DB_NAME` | `recflix` |
| `RECFLIX_DB_USER` | `root` |
| `RECFLIX_DB_PASS` | *(vazio)* |
| `RECFLIX_PHP_BINARY` | detecção automática (`PHP_BINDIR/php.exe`) |
| `RECFLIX_DEV` | `1` (mostra o link de recuperação de senha na tela) |

## 3. Primeiros passos

1. Entre no painel com a conta de superadministrador.
2. **Listas M3U → Adicionar lista**: informe nome, URL pública da lista e intervalo de atualização.
3. O processamento começa imediatamente em segundo plano. Acompanhe em **Sincronizações** e **Logs de erro**.
4. No site, escolha um perfil e navegue pelo catálogo importado.

Sem servidor de e-mail configurado, o link de redefinição de senha é gravado em `storage/logs/mail.log` e, em modo dev, exibido na tela.

## 4. Atualização automática

- Cada lista tem intervalo próprio (manual, 1h, 6h, 12h, 24h).
- O agendador roda durante o uso do site (verifica listas vencidas a cada 5 minutos).
- Para execução garantida em segundo plano, crie uma tarefa no Windows:

```bat
schtasks /Create /TN "RECFLIX Sync" /TR "\"C:\xampp\php\php.exe\" \"C:\xampp\htdocs\recflix\tools\cron.php\"" /SC HOURLY
```

Ou execute manualmente:

```bash
C:\xampp\php\php.exe tools\cron.php      # processa filas e listas vencidas
C:\xampp\php\php.exe tools\sync.php --all
```

## 5. Estrutura

```
api.php                  API JSON única (sessão + CSRF)
index.html               aplicação do usuário final
admin                    painel administrativo independente
config/config.php        configuração
app/
  bootstrap.php          inicialização comum (web e CLI)
  Db.php                 PDO + helpers
  Http.php               JSON, CSRF, validação de URL, download seguro (SSRF)
  Auth.php               sessão, papéis, throttle de login, logs
  Cache.php              cache de leitura em arquivo
  M3U.php                parser e classificação (filme/série/canal, gênero, temporada)
  Importer.php           importação, deduplicação, fontes e preservação de edições
  SyncService.php        fila, worker em segundo plano e agendador
  handlers/              auth.php, catalog.php, admin.php
assets/
  css/app.css, admin.css
  js/api.js, ui.js, player.js, app.js, admin.js
bin/
  install.php            instalador do banco
  dev_selftest.php       testes do motor M3U e SSRF
  dev_http_test.php      testes HTTP ponta a ponta
tools/
  sync.php               worker de sincronização
  cron.php               agendador para tarefa do Windows
storage/                 logs, cache e locks (bloqueado no Apache)
```

## 6. Funcionalidades

**Usuário:** login, cadastro, recuperação de senha, múltiplos perfis (com perfil infantil por classificação), home com destaque e carrosséis, filmes, séries com temporadas/episódios, canais ao vivo, busca global, minha lista, histórico, continue assistindo, detalhes e player.

**Player:** hls.js com fallback nativo, play/pause, volume, tela cheia, barra de progresso, qualidade, áudio, legendas, retomada, próximo episódio com contagem regressiva, troca rápida de canais ao vivo e atalhos de teclado.

**Admin:** dashboard com indicadores e status, CRUD de listas M3U, sincronização manual/automática, histórico de execuções, logs, filmes, séries, episódios, canais, categorias, duplicidades com escolha da fonte ativa, usuários (superadmin/admin/usuário), bloqueio, redefinição de senha e configurações.

## 7. Segurança

- Senhas com `password_hash` (bcrypt) e rehash automático.
- Sessões com cookie `HttpOnly`, `SameSite=Lax` e regeneração no login.
- Token CSRF em todas as escritas; throttle de tentativas de login.
- Consultas com prepared statements (PDO) e saída renderizada via `textContent` (sem XSS).
- URLs de listas validadas com bloqueio de IPs privados/reservados, redirecionamentos revalidados e limite de 50 MB.
- URLs de listas e credenciais nunca são enviadas às APIs públicas; apenas a URL do stream selecionado chega ao player.
- `config/`, `app/`, `bin/`, `tools/` e `storage/` bloqueados no Apache.

## 8. Testes

```bash
C:\xampp\php\php.exe bin\dev_selftest.php   # parser, classificação, dedupe, SSRF, importação
C:\xampp\php\php.exe bin\dev_http_test.php  # 50 verificações HTTP (requer Apache ativo)
```

Os testes criam dados temporários e os removem ao final.

## 9. Observações

- O catálogo inicia vazio: nenhum conteúdo fictício é inserido.
- A sincronização não sobrescreve campos editados manualmente (`manual_locked`) nem apaga favoritos/histórico.
- Ao excluir uma lista, os conteúdos já importados são mantidos.
- A classificação automática usa `group-title`, nome, `tvg-id` e URL; o administrador pode corrigir categoria, gênero, capa, sinopse e classificação.

## 10. Produção (VPS / Easypanel)

O deploy de produção usa Easypanel + Docker Swarm e variáveis `RECFLIX_DB_*`
injetadas no serviço (o `.env` não é embutido na imagem). Para evitar que uma
reconciliação do Easypanel derrube o site com erro de conexão, o diretório
[`deploy/`](deploy/README.md) contém um override de roteamento do Traefik e um
guarda de disponibilidade executado por cron no servidor. Nenhum segredo é
versionado: as credenciais ficam em `/etc/recflix/recflix.env` (root, 600).
