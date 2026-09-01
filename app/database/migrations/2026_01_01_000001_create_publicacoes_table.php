<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publicacoes', function (Blueprint $table) {
            $table->id();

            // Identificador do documento tal como o legalize-pt o expõe no
            // frontmatter de cada ficheiro (campo `identifier`, ex.:
            // "DRE-DL-111-A-2017"). Nem todo o documento tem um ELI real
            // (European Legislation Identifier) atribuído pelo DRE, mas o
            // legalize-pt garante este identificador estável para todos —
            // é por isso que o guardamos aqui em vez de exigir um ELI real.
            $table->string('eli_id')->unique();

            $table->string('tipo', 100);
            $table->string('serie', 10)->default('I');
            $table->date('data_publicacao');
            $table->text('titulo');
            $table->longText('texto_completo');

            // Hash do commit do legalize-pt de onde esta versão do documento
            // foi lida. Usado pelo job de ingestão (F1) para saber, na
            // próxima corrida, a partir de que commit deve continuar.
            $table->string('hash_commit_origem', 64)->nullable();

            // Caminho do ficheiro dentro do checkout do legalize-pt (ex.:
            // "pt/DRE-DL-111-A-2017.md"). Não faz parte do schema original
            // da spec, mas é indispensável para a vista de diff (F7), que
            // precisa de correr `git log`/`git show` sobre o ficheiro real.
            $table->string('origem_path')->nullable();

            $table->vector('embedding', 768)->nullable();

            $table->timestamp('processado_em')->nullable();
            $table->text('erro_processamento')->nullable();

            // Contador de tentativas de embedding falhadas. Permite ao job
            // de retry (F2) desistir após um número razoável de tentativas
            // em vez de martelar indefinidamente um documento com texto
            // que o microserviço nunca vai conseguir processar.
            $table->unsignedSmallInteger('tentativas_embedding')->default(0);

            $table->timestamps();

            $table->index('data_publicacao');
            $table->index('processado_em');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publicacoes');
    }
};
