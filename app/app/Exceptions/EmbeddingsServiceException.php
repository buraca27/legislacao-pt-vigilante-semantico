<?php

namespace App\Exceptions;

use Exception;

/**
 * Falha ao comunicar com o microserviço de embeddings (indisponível,
 * timeout, resposta malformada). A F2 exige que isto nunca perca dados:
 * quem apanha esta exceção deve marcar a publicação para retry, não
 * descartá-la.
 */
class EmbeddingsServiceException extends Exception {}
