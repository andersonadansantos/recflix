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
