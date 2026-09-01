"""Testes do microserviço de embeddings.

Duas categorias, deliberadamente separadas:

1. Testes rápidos que NÃO carregam o modelo real (usam um FastAPI
   TestClient contra a app, mas com o modelo por carregar) — cobrem
   validação de input e o comportamento de "modelo indisponível".

2. Um teste de integração (marcado `slow`) que carrega o modelo
   `intfloat/multilingual-e5-base` a sério e confirma, com frases em
   português, que a noção de similaridade semântica que a app promete
   vender realmente existe: duas frases sobre o mesmo assunto devem
   ficar mais próximas entre si do que uma frase sobre um assunto
   completamente diferente. Isto é o "caso de sucesso" pedido pelo
   documento de especificação para o cálculo de similaridade — testá-lo
   aqui, e não só do lado Laravel com vetores inventados, é o que evita
   testar apenas a matemática do cosseno e não o pipeline real.

O teste de integração descarrega ~1.1GB na primeira execução; corre em
CI com cache do Hugging Face Hub (ver .github/workflows/ci.yml).
"""

import math

import pytest
from fastapi.testclient import TestClient

from app.main import EMBEDDING_DIMENSIONS, app


@pytest.fixture()
def client_without_model():
    """Cliente contra a app tal como fica ANTES do lifespan carregar o modelo.

    Simulamos isto chamando os endpoints sem passar pelo `lifespan` (o
    TestClient como context manager dispara o lifespan; aqui usamo-lo
    sem `with`, pelo que o startup nunca corre e `_model_holder['model']`
    fica None — exatamente o estado real do processo nos primeiros
    segundos a seguir ao arranque, ou depois de uma falha de carregamento).
    """
    return TestClient(app)


def test_health_reports_degraded_before_model_loads(client_without_model):
    response = client_without_model.get("/health")
    assert response.status_code == 200
    body = response.json()
    assert body["status"] == "degraded"
    assert body["model_loaded"] is False


def test_embed_returns_503_when_model_not_loaded(client_without_model):
    response = client_without_model.post("/embed", json={"text": "Código do Trabalho", "type": "query"})
    assert response.status_code == 503


def test_embed_rejects_empty_text(client_without_model):
    response = client_without_model.post("/embed", json={"text": "", "type": "query"})
    assert response.status_code == 422


def test_embed_rejects_invalid_type(client_without_model):
    response = client_without_model.post("/embed", json={"text": "algo", "type": "documento"})
    assert response.status_code == 422


def test_embed_rejects_missing_fields(client_without_model):
    response = client_without_model.post("/embed", json={"text": "algo"})
    assert response.status_code == 422


def test_embed_batch_returns_503_when_model_not_loaded(client_without_model):
    response = client_without_model.post(
        "/embed-batch", json={"texts": ["Código do Trabalho", "Código Civil"], "type": "passage"}
    )
    assert response.status_code == 503


def test_embed_batch_rejects_empty_list(client_without_model):
    response = client_without_model.post("/embed-batch", json={"texts": [], "type": "passage"})
    assert response.status_code == 422


def test_embed_batch_rejects_lote_maior_que_o_limite(client_without_model):
    from app.main import MAX_BATCH_SIZE

    response = client_without_model.post(
        "/embed-batch",
        json={"texts": ["texto"] * (MAX_BATCH_SIZE + 1), "type": "passage"},
    )
    assert response.status_code == 422


def test_embed_batch_rejects_texto_vazio_dentro_do_lote(client_without_model):
    response = client_without_model.post(
        "/embed-batch", json={"texts": ["texto válido", ""], "type": "passage"}
    )
    assert response.status_code == 422


def test_embed_batch_rejects_invalid_type(client_without_model):
    response = client_without_model.post(
        "/embed-batch", json={"texts": ["algo"], "type": "documento"}
    )
    assert response.status_code == 422


@pytest.mark.slow
def test_semantic_similarity_with_real_model():
    """Caso de sucesso e caso de "falha" (baixa similaridade) com o modelo real."""
    with TestClient(app) as client:
        health = client.get("/health").json()
        assert health["model_loaded"] is True, health.get("load_error")

        perfil_tvde = client.post(
            "/embed",
            json={"text": "Regulação da atividade de transporte de passageiros em veículos descaracterizados (TVDE)", "type": "query"},
        ).json()["embedding"]

        lei_tvde_relacionada = client.post(
            "/embed",
            json={
                "text": "Decreto-Lei que altera o regime jurídico do transporte individual e remunerado de passageiros em veículos descaracterizados a partir de plataforma eletrónica",
                "type": "passage",
            },
        ).json()["embedding"]

        lei_nao_relacionada = client.post(
            "/embed",
            json={
                "text": "Portaria que fixa o valor da renda apoiada para efeitos de arrendamento de habitação social no âmbito do Instituto da Habitação e da Reabilitação Urbana",
                "type": "passage",
            },
        ).json()["embedding"]

        assert len(perfil_tvde) == EMBEDDING_DIMENSIONS
        sim_relacionada = _cosine_similarity(perfil_tvde, lei_tvde_relacionada)
        sim_nao_relacionada = _cosine_similarity(perfil_tvde, lei_nao_relacionada)

        assert sim_relacionada > sim_nao_relacionada, (
            f"esperado que a lei sobre TVDE fosse mais próxima do perfil TVDE do que a portaria de "
            f"habitação, mas obteve-se {sim_relacionada=} <= {sim_nao_relacionada=}"
        )


@pytest.mark.slow
def test_embed_batch_matches_individual_calls_with_real_model():
    """O ponto do batch é performance (menos overhead HTTP + encode() em
    lote), não um resultado diferente — cada embedding do lote tem de ser
    (praticamente) idêntico ao mesmo texto pedido individualmente a
    /embed. "Praticamente" porque normalize_embeddings faz operações em
    ponto flutuante cuja ordem pode diferir ligeiramente entre um lote e
    chamadas separadas.
    """
    with TestClient(app) as client:
        textos = [
            "Decreto-Lei que regula o transporte individual e remunerado de passageiros.",
            "Portaria que fixa o valor da renda apoiada para habitação social.",
        ]

        individuais = [
            client.post("/embed", json={"text": t, "type": "passage"}).json()["embedding"]
            for t in textos
        ]

        resposta_lote = client.post("/embed-batch", json={"texts": textos, "type": "passage"})
        assert resposta_lote.status_code == 200
        lote = resposta_lote.json()["embeddings"]

        assert len(lote) == len(textos)
        for individual, do_lote in zip(individuais, lote):
            similaridade = _cosine_similarity(individual, do_lote)
            assert similaridade > 0.999, f"esperado quase-idêntico, obteve-se {similaridade=}"


def _cosine_similarity(a: list[float], b: list[float]) -> float:
    dot = sum(x * y for x, y in zip(a, b))
    norm_a = math.sqrt(sum(x * x for x in a))
    norm_b = math.sqrt(sum(y * y for y in b))
    return dot / (norm_a * norm_b)
