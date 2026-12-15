# Recflix availability guard

Proteção de disponibilidade usada no servidor de produção (Easypanel + Docker
Swarm). Nenhuma credencial é versionada aqui.

## Problema que ele resolve

O Easypanel regenera `/etc/easypanel/traefik/config/main.yaml` periodicamente.
Quando considera um serviço como não iniciado, os roteadores de `recflix.com.br`
passam a apontar para o painel com o middleware `not-started-error-page`, e o
site responde `503`. Além disso, um redeploy pode recriar o serviço Swarm sem as
variáveis `RECFLIX_DB_*`, quebrando a conexão com o banco.

## Solução

1. `recflix-override.yaml` é copiado para `/etc/easypanel/traefik/config/` com
   prioridade alta e aponta direto para o serviço da aplicação. O Easypanel só
   reescreve `main.yaml`, então o override sobrevive às reconciliações.
2. `recflix-guard.sh` roda a cada minuto pelo cron e:
   - restaura o override do Traefik se ele sumir ou for alterado;
   - aplica `chattr +i` no override para o Easypanel não conseguir removê-lo;
   - reaplica as variáveis `RECFLIX_DB_*` no serviço Swarm se um redeploy removê-las;
   - garante que o serviço continue com 1 réplica em execução.

Para editar o override depois, rode `chattr -i /etc/easypanel/traefik/config/recflix-override.yaml`
antes da alteração (o guarda reaplica a proteção no minuto seguinte).

## Instalação no servidor (root)

```bash
mkdir -p /etc/recflix && chmod 700 /etc/recflix

# credenciais ficam apenas no servidor, nunca no repositório
docker service inspect sites_recflix_com_br \
  --format '{{range .Spec.TaskTemplate.ContainerSpec.Env}}{{println .}}{{end}}' \
  | grep -E '^RECFLIX_' | sort > /etc/recflix/recflix.env
chmod 600 /etc/recflix/recflix.env

install -m 600 deploy/recflix-override.yaml /etc/recflix/traefik-override.yaml
install -m 700 deploy/recflix-guard.sh /etc/recflix/guard.sh

cat > /etc/cron.d/recflix-guard <<'CRON'
* * * * * root /etc/recflix/guard.sh >/dev/null 2>&1
CRON
chmod 644 /etc/cron.d/recflix-guard

/etc/recflix/guard.sh
tail -n 5 /var/log/recflix-guard.log
```

O log fica em `/var/log/recflix-guard.log` e o lock em `/run/recflix-guard.lock`.

## API de avatares DiceBear (CC0)

Os avatares do perfil usam estilos CC0 do DiceBear gerados por uma API
self-hosted. O PHP conversa apenas com essa API local e guarda cache em
`storage/cache/avatars`; o site nao chama a API publica do DiceBear.

No servidor, o container `recflix-dicebear` fica na mesma rede overlay do site
(`easypanel-sites`) e e acessado como `http://recflix-dicebear:3000`:

```bash
docker run -d --name recflix-dicebear --restart unless-stopped \
  --network easypanel-sites --memory 256m dicebear/api:4
```

No computador local (XAMPP), a mesma API roda com Node em
`http://127.0.0.1:3100` usando `tools/dicebear-local.cmd`. Se necesario,
defina `RECFLIX_DICEBEAR_URL` no `.env` com outra URL.

## Transmitir para TV (Cast)

O icone de TV da home abre o modal "Transmitir para TV". O Google Cast e a
primeira opcao e usa o Cast SDK no proprio navegador (Chrome com HTTPS).

O DLNA e a alternativa e precisa de um agente local, porque o navegador nao
consegue descobrir aparelhos da rede sozinho. O agente roda no computador
ligado a mesma rede da TV, sem dependencias:

```bash
node tools/dlna-agent.js
```

No Windows, use `tools/dlna-local.cmd`. O agente escuta apenas em
`http://127.0.0.1:3210`, descobre TVs DLNA por SSDP e envia o video por
AVTransport. Nada e instalado na VPS para o DLNA.
