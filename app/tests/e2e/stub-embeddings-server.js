// Substituto mínimo do microserviço real de embeddings (embeddings-service/)
// usado só nos testes E2E. Devolve sempre o MESMO vetor fixo, para que o
// perfil criado pela UI e a publicação semeada por database/seeders/E2eDemoSeeder.php
// fiquem com a mesma direção no espaço vetorial (similaridade de cosseno = 1.0),
// garantindo que o motor de matching (F4) os associa de forma determinística
// sem depender do modelo real (esse já é testado a sério noutro lado — ver
// embeddings-service/tests/test_main.py e o critério de aceitação da F2).
import http from 'node:http';

const PORT = process.env.STUB_EMBEDDINGS_PORT || 8099;
const VETOR_FIXO = new Array(768).fill(0);
VETOR_FIXO[0] = 1.0;

const server = http.createServer((req, res) => {
    if (req.method === 'GET' && req.url === '/health') {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ status: 'ok', model_loaded: true, model_name: 'stub', load_error: null }));
        return;
    }

    if (req.method === 'POST' && req.url === '/embed') {
        let body = '';
        req.on('data', (chunk) => (body += chunk));
        req.on('end', () => {
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ embedding: VETOR_FIXO, dimensions: 768, model: 'stub' }));
        });
        return;
    }

    res.writeHead(404);
    res.end();
});

server.listen(PORT, () => {
    console.log(`stub-embeddings-server a ouvir em http://127.0.0.1:${PORT}`);
});
