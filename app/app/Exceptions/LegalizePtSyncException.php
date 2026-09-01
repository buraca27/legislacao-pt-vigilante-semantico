<?php

namespace App\Exceptions;

use Exception;

/**
 * Falha ao sincronizar (clonar/atualizar/ler) o repositório legalize-pt.
 *
 * Cobre indisponibilidade de rede, timeout do git, e o binário `git` não
 * estar disponível no ambiente — todos os casos que a F1 exige que sejam
 * tratados explicitamente em vez de deixar o job rebentar sem contexto.
 */
class LegalizePtSyncException extends Exception {}
