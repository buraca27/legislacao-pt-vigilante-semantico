@echo off
setlocal enabledelayedexpansion

REM Sobe a stack Docker Compose do "Legislacao PT: Vigilante Semantico"
REM (app, nginx, postgres+pgvector, microservico de embeddings, ollama,
REM mailpit, workers de fila) e abre a aplicacao no browser assim que
REM estiver pronta. Corre este ficheiro a partir da pasta do projeto
REM (ou faz duplo-clique nele).

cd /d "%~dp0"

echo ================================================
echo  Legislacao PT: Vigilante Semantico
echo ================================================
echo.

echo A verificar se o Docker Desktop esta a correr...
docker info >nul 2>&1
if errorlevel 1 (
    echo Docker Desktop nao esta a correr — a tentar abrir...
    if exist "C:\Program Files\Docker\Docker\Docker Desktop.exe" (
        start "" "C:\Program Files\Docker\Docker\Docker Desktop.exe"
    ) else (
        echo Nao encontrei o Docker Desktop em "C:\Program Files\Docker\Docker\".
        echo Abre-o manualmente e volta a correr este ficheiro.
        pause
        exit /b 1
    )

    echo A aguardar que o Docker arranque — pode demorar um minuto...
    :esperar_docker
    timeout /t 3 >nul
    docker info >nul 2>&1
    if errorlevel 1 goto esperar_docker
    echo Docker pronto.
    echo.
)

echo A subir os containers (docker compose up -d)...
docker compose up -d
if errorlevel 1 (
    echo.
    echo Falhou a subir os containers — ve a mensagem de erro acima.
    pause
    exit /b 1
)

echo.
echo A aguardar que a aplicacao responda em http://localhost:8080 ...
set TENTATIVAS=0
:esperar_app
set /a TENTATIVAS+=1
if !TENTATIVAS! gtr 60 (
    echo.
    echo A aplicacao ainda nao respondeu apos varios minutos.
    echo Verifica os containers com: docker compose logs app
    pause
    exit /b 1
)
for /f %%s in ('curl -s -o nul -w "%%{http_code}" http://localhost:8080/ 2^>nul') do set STATUS=%%s
if not "!STATUS!"=="200" (
    timeout /t 3 >nul
    goto esperar_app
)

echo Aplicacao pronta. A abrir no browser...
start "" http://localhost:8080

echo.
echo ================================================
echo  Tudo a correr:
echo    Aplicacao : http://localhost:8080
echo    Mailpit   : http://localhost:8025
echo    Metricas  : http://localhost:8080/metricas
echo    Embeddings: http://localhost:8000/health
echo.
echo  Para parar tudo mais tarde: docker compose down
echo ================================================
echo.
pause
