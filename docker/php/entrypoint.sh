#!/bin/sh
set -e

# O diretório public/ é montado a partir de um volume Docker nomeado
# (ver docker-compose.yml), partilhado com o serviço nginx, para o
# nginx conseguir servir os assets compilados (public/build) sem
# precisar de reconstruir a imagem de frontend ele próprio.
#
# Volumes nomeados só são populados a partir do conteúdo da imagem na
# PRIMEIRA vez que ficam vazios — se a imagem for reconstruída depois
# (ex.: alteração ao frontend), o volume antigo continuaria com os
# ficheiros compilados antigos. Este passo corrige isso em cada
# arranque do container: sincroniza a cópia "de origem" (guardada em
# /opt/public-src, fora do caminho do volume) para dentro do volume,
# garantindo que o nginx nunca serve assets desatualizados face à
# imagem atualmente em execução.
if [ -d /opt/public-src ]; then
    # -r/-f (não -a): o BusyBox cp (Alpine) tenta preservar dono/permissões
    # com -a, o que falha ("Operation not permitted") a correr como
    # utilizador não-root (www); -f garante que sobrescreve sem erro os
    # ficheiros que o Docker já copiou para o volume na primeira vez que
    # este ficou montado (comportamento nativo do Docker para volumes
    # nomeados vazios), que de outra forma fariam o cp falhar com
    # "File exists" e abortar o arranque (set -e).
    cp -rf /opt/public-src/. /var/www/html/public/
fi

exec "$@"
