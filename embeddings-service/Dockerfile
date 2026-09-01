FROM python:3.11-slim

WORKDIR /srv

# Dependências de sistema mínimas para compilar wheels que não têm
# binário pronto para esta plataforma.
RUN apt-get update && apt-get install -y --no-install-recommends \
        build-essential \
        curl \
    && rm -rf /var/lib/apt/lists/*

COPY requirements.txt .

# CPU-only: evita puxar as wheels CUDA do PyTorch (vários GB
# desnecessários, já que este projeto corre localmente sem GPU).
RUN pip install --no-cache-dir --extra-index-url https://download.pytorch.org/whl/cpu \
        -r requirements.txt

COPY app/ ./app/

# O modelo (~1.1GB) fica em cache num volume nomeado (ver docker-compose.yml),
# não dentro da imagem — evita reconstruir a imagem sempre que se atualiza o
# código, e evita perder o download em cada restart do container.
ENV HF_HOME=/srv/.cache/huggingface

EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=120s --retries=5 \
    CMD curl -f http://localhost:8000/health || exit 1

# --workers N: a inferência do modelo é CPU-bound (PyTorch, sem GPU) — um
# único processo uvicorn processa um pedido de cada vez. Cada worker carrega
# a sua própria cópia do modelo (~1.1GB) em memória; 4 workers ~ 4.4GB RAM,
# razoável para acelerar uma ingestão em massa (ver README).
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8000", "--workers", "4"]
