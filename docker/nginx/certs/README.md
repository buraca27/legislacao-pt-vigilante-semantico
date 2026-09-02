# Certificado HTTPS local

Os ficheiros `.pem` desta pasta **não estão no Git** (ver `.gitignore`) — são específicos desta máquina e desta rede, gerados com [mkcert](https://github.com/FiloSottile/mkcert).

## Porque é que isto existe

PWA e notificações push exigem um "contexto seguro" (HTTPS) mesmo em rede local — sem isto, o browser do telemóvel recusa-se a registar o service worker. Não há domínio público nem exposição à internet aqui; é só para a rede de casa.

## Como gerar (ou regenerar, se o IP da máquina mudar)

```powershell
winget install --id FiloSottile.mkcert -e
mkcert -install   # opcional — só afeta o browser desta máquina, não o telemóvel

cd docker\nginx\certs
mkcert -cert-file legislacao-local.pem -key-file legislacao-local-key.pem <IP-da-máquina-na-rede> localhost 127.0.0.1 legislacao.local
copy "$(mkcert -CAROOT)\rootCA.pem" rootCA.pem
```

## Como confiar no telemóvel

O telemóvel não confia automaticamente neste certificado (é uma autoridade certificadora local, não uma pública) — é preciso instalar `rootCA.pem` manualmente:

**Android**: enviar o ficheiro para o telemóvel (ex.: por email a ti próprio, ou `python -m http.server` a partir desta pasta) → Definições → Segurança → Encriptação e credenciais → Instalar um certificado → Autoridade de certificação → escolher o ficheiro.

**iPhone**: enviar o ficheiro (AirDrop, email) → abrir → Definições → Geral → Gestão de VPN e dispositivo → instalar o perfil → **depois** ainda é preciso ativar em Definições → Geral → Sobre → Definições de confiança de certificados.

Depois de instalado, `https://<IP-da-máquina>:8443` deixa de mostrar aviso de ligação insegura.
