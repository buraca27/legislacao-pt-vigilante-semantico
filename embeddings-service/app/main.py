"""Microserviço de embeddings para o Vigilante Semântico de Legislação PT.

Expõe um único endpoint (/embed) que converte texto em vetores de 768
dimensões usando o modelo multilingue `intfloat/multilingual-e5-base`
(local, via sentence-transformers, sem chamadas pagas).

O modelo e5 exige um prefixo em cada texto de entrada ("query: " ou
"passage: "), conforme documentado na model card oficial
(https://huggingface.co/intfloat/multilingual-e5-base). Isto não é uma
opção estilística: sem o prefixo correto a qualidade dos embeddings
degrada-se de forma mensurável, segundo os próprios autores do modelo.

- "query"   -> usado para o texto curto de um perfil de interesse
               (é o lado "pergunta" da comparação).
- "passage" -> usado para o texto de uma publicação do Diário da
               República (é o lado "documento" da comparação).
"""

import logging
import os
import threading
import time
from contextlib import asynccontextmanager
from typing import Literal

from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, Field, field_validator

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
logger = logging.getLogger("embeddings-service")

# Tentativa 2 de usar GPU (ver README, "Descobertas reais"): a primeira
# suspendeu o driver sob carga real. Suspeita não confirmada mas plausível:
# FastAPI corre endpoints síncronos (def, não async def) num thread pool —
# vários pedidos concorrentes podiam estar a chamar encode() ao mesmo tempo,
# disparando kernels DirectML em simultâneo a partir de threads diferentes.
# Este lock garante UM SÓ encode() de cada vez, sempre — não só quando há
# só 1 worker de fila a mandar pedidos (isso dependeria de nunca mudar a
# configuração da fila no futuro; o lock é uma garantia real, não uma
# suposição sobre quem está do outro lado). Custo: zero em CPU (já era só
# um pedido de cada vez por processo, dado o GIL + natureza CPU/GPU-bound
# do encode()); só passa a importar mesmo com GPU.
_inference_lock = threading.Lock()

MODEL_NAME = "intfloat/multilingual-e5-base"
EMBEDDING_DIMENSIONS = 768
MAX_CHARS = 20_000  # limite defensivo: publicações completas podem ser longas.

# Um chunk de lei longa (App\Services\Chunking\TextChunker do lado Laravel)
# ronda os 2500 caracteres; 64 por pedido é um equilíbrio entre reduzir a
# sobrecarga de rede/HTTP (o motivo de existir este endpoint) e não deixar
# um único pedido bloqueado tempo demais nem o payload demasiado grande.
MAX_BATCH_SIZE = 64

_model_holder: dict = {"model": None, "load_error": None, "device": None}


def _resolve_device():
    """Lê EMBEDDINGS_DEVICE do ambiente — "cpu" por omissão (o caminho
    testado e usado dentro do Docker/CI). "directml:N" usa a GPU N via
    torch-directml, um caminho extra, opcional e só para correr fora do
    Docker no Windows (DirectML é uma API do Windows; não é viável dentro
    de um container Linux). Medido a sério contra o mesmo lote de 16
    textos: CPU 3547ms vs. GPU (AMD RX 9070 XT via DirectML) 1625ms — mais
    rápido, e sobretudo liberta os núcleos de CPU para os workers da fila
    em vez de competirem com o próprio microserviço (ver README).
    """
    device_setting = os.environ.get("EMBEDDINGS_DEVICE", "cpu")

    if device_setting.startswith("directml"):
        import torch_directml

        indice = int(device_setting.split(":")[1]) if ":" in device_setting else 0

        return torch_directml.device(indice)

    return device_setting


def _load_model() -> None:
    """Carrega o modelo uma única vez, no arranque do processo.

    Falhas de carregamento (ex.: sem rede na primeira vez, disco cheio)
    não fazem o processo rebentar — ficam registadas e reportadas via
    /health, para que o Laravel consiga distinguir "a arrancar" de
    "avariado" e decidir se deve fazer retry.
    """
    try:
        from sentence_transformers import SentenceTransformer

        device = _resolve_device()
        started = time.monotonic()
        _model_holder["model"] = SentenceTransformer(MODEL_NAME, device=device)
        _model_holder["device"] = str(device)
        elapsed = time.monotonic() - started
        logger.info("Modelo %s carregado em %.2fs (device=%s)", MODEL_NAME, elapsed, device)
    except Exception as exc:  # noqa: BLE001 - queremos capturar qualquer falha de carregamento
        _model_holder["load_error"] = str(exc)
        logger.error("Falha ao carregar o modelo %s: %s", MODEL_NAME, exc)


@asynccontextmanager
async def lifespan(app: FastAPI):
    _load_model()
    yield


app = FastAPI(
    title="Embeddings Service - Legislação PT Watcher",
    description="Gera embeddings multilingues (pt-PT) para publicações do DRE e perfis de interesse.",
    version="1.0.0",
    lifespan=lifespan,
)


class EmbedRequest(BaseModel):
    text: str = Field(..., min_length=1, max_length=MAX_CHARS)
    type: Literal["query", "passage"] = Field(
        ...,
        description=(
            "'query' para descrições curtas de perfis de interesse; "
            "'passage' para o texto de publicações do DRE."
        ),
    )


class EmbedResponse(BaseModel):
    embedding: list[float]
    dimensions: int
    model: str


class EmbedBatchRequest(BaseModel):
    texts: list[str] = Field(..., min_length=1, max_length=MAX_BATCH_SIZE)
    type: Literal["query", "passage"] = Field(
        ...,
        description="Aplica-se a TODOS os textos do lote — não há mistura de tipos num só pedido.",
    )

    @field_validator("texts")
    @classmethod
    def cada_texto_dentro_do_limite(cls, texts: list[str]) -> list[str]:
        for texto in texts:
            if not (1 <= len(texto) <= MAX_CHARS):
                raise ValueError(
                    f"cada texto do lote tem de ter entre 1 e {MAX_CHARS} caracteres (um tinha {len(texto)})"
                )
        return texts


class EmbedBatchResponse(BaseModel):
    embeddings: list[list[float]]
    dimensions: int
    model: str


class HealthResponse(BaseModel):
    status: Literal["ok", "degraded"]
    model_loaded: bool
    model_name: str
    device: str | None = None
    load_error: str | None = None


@app.get("/health", response_model=HealthResponse)
def health() -> HealthResponse:
    model_loaded = _model_holder["model"] is not None
    return HealthResponse(
        status="ok" if model_loaded else "degraded",
        model_loaded=model_loaded,
        model_name=MODEL_NAME,
        device=_model_holder["device"],
        load_error=_model_holder["load_error"],
    )


@app.post("/embed", response_model=EmbedResponse)
def embed(payload: EmbedRequest) -> EmbedResponse:
    model = _model_holder["model"]
    if model is None:
        # 503, não 500: é uma indisponibilidade temporária do modelo,
        # não um erro do pedido. O cliente (Laravel) deve fazer retry.
        raise HTTPException(
            status_code=503,
            detail=f"Modelo ainda não disponível: {_model_holder['load_error'] or 'a carregar'}",
        )

    prefixed_text = f"{payload.type}: {payload.text.strip()}"

    try:
        started = time.monotonic()
        with _inference_lock:
            vector = model.encode(prefixed_text, normalize_embeddings=True)
        elapsed_ms = (time.monotonic() - started) * 1000
        logger.info("Embedding gerado em %.1fms (tipo=%s, chars=%d)", elapsed_ms, payload.type, len(payload.text))
    except Exception as exc:  # noqa: BLE001
        logger.error("Falha ao gerar embedding: %s", exc)
        raise HTTPException(status_code=500, detail="Falha ao gerar embedding") from exc

    embedding_list = vector.tolist()
    if len(embedding_list) != EMBEDDING_DIMENSIONS:
        # Guarda de sanidade: se o modelo mudar de dimensão sem o resto
        # do sistema (schema pgvector fixo em 768) ser atualizado, falhar
        # de forma explícita em vez de gravar dados corrompidos.
        raise HTTPException(
            status_code=500,
            detail=f"Dimensão inesperada do embedding: {len(embedding_list)} (esperado {EMBEDDING_DIMENSIONS})",
        )

    return EmbedResponse(embedding=embedding_list, dimensions=len(embedding_list), model=MODEL_NAME)


@app.post("/embed-batch", response_model=EmbedBatchResponse)
def embed_batch(payload: EmbedBatchRequest) -> EmbedBatchResponse:
    """Gera vários embeddings numa só chamada — pensado para o cliente
    Laravel enviar todos os chunks de UMA publicação de uma vez
    (App\\Jobs\\GerarChunksPublicacao), em vez de um pedido HTTP por chunk.
    `model.encode()` do sentence-transformers já processa listas em lote
    internamente, por isso isto não é só menos overhead de rede — é
    também mais rápido a codificar em si.
    """
    model = _model_holder["model"]
    if model is None:
        raise HTTPException(
            status_code=503,
            detail=f"Modelo ainda não disponível: {_model_holder['load_error'] or 'a carregar'}",
        )

    prefixed_texts = [f"{payload.type}: {texto.strip()}" for texto in payload.texts]

    try:
        started = time.monotonic()
        with _inference_lock:
            vectors = model.encode(prefixed_texts, normalize_embeddings=True)
        elapsed_ms = (time.monotonic() - started) * 1000
        logger.info(
            "Lote de %d embeddings gerado em %.1fms (tipo=%s)",
            len(payload.texts), elapsed_ms, payload.type,
        )
    except Exception as exc:  # noqa: BLE001
        logger.error("Falha ao gerar lote de embeddings: %s", exc)
        raise HTTPException(status_code=500, detail="Falha ao gerar embeddings em lote") from exc

    embeddings_list = [vetor.tolist() for vetor in vectors]
    for embedding in embeddings_list:
        if len(embedding) != EMBEDDING_DIMENSIONS:
            raise HTTPException(
                status_code=500,
                detail=f"Dimensão inesperada do embedding: {len(embedding)} (esperado {EMBEDDING_DIMENSIONS})",
            )

    return EmbedBatchResponse(embeddings=embeddings_list, dimensions=EMBEDDING_DIMENSIONS, model=MODEL_NAME)
