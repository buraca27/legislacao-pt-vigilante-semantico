<?php

namespace App\Exceptions;

use Exception;

/**
 * Falha ao gerar uma explicação via Ollama (F5). Nunca deve bloquear o
 * fluxo principal de notificação — quem apanha isto envia a notificação
 * sem explicação em vez de falhar tudo.
 */
class OllamaException extends Exception {}
