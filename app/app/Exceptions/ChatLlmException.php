<?php

namespace App\Exceptions;

use Exception;

/**
 * Falha ao comunicar com o LLM de chat (indisponível, timeout, resposta
 * malformada). Funcionalidade extra (fora do F1-F9 da spec original) —
 * ver README, secção "Assistente de legislação (extra)".
 */
class ChatLlmException extends Exception {}
