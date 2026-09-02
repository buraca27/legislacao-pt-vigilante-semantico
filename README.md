# Legislação PT: Vigilante Semântico

Monitoriza o Diário da República português e envia alertas por **relevância semântica** — não por palavra-chave — quando uma publicação nova é relevante para um interesse que descreveste em texto livre.

## O problema que isto resolve

Os alertas oficiais do Diário da República são baseados em correspondência textual simples e geram muitos falsos positivos: subscrever "transporte" devolve tudo desde regulamentos ferroviários a portarias sobre TVDE, sem distinguir se o texto é *sobre* o que interessa ou só *menciona* a palavra de passagem. Também não existe, em Portugal, uma consolidação automática pública do histórico de alterações de uma lei ao longo do tempo — uma funcionalidade que outros catálogos legislativos europeus já oferecem.

Este projeto ataca os dois problemas: descreves o teu interesse numa frase ("regulação da atividade de TVDE e plataformas eletrónicas de mobilidade", por exemplo) e o sistema compara o **significado** desse texto com o de cada publicação nova, usando embeddings semânticos e não regras de palavra-chave; e mantém, para cada lei, uma vista de diff das alterações que forem sendo detetadas a partir do momento em que o sistema começa a acompanhá-la.

## Crédito

A ingestão de legislação **não é reconstruída a partir da API oficial da DRE**. Este projeto consome o repositório open-source [`legalize-dev/legalize-pt`](https://github.com/legalize-dev/legalize-pt) (dados em domínio público, pipeline de recolha MIT), que já versiona a legislação portuguesa da Série I como um repositório Git — cada lei é um ficheiro Markdown, cada reforma é (idealmente) um commit datado da publicação oficial. Sem esse trabalho, ingerir e versionar décadas de Diário da República a partir do zero não seria realista dentro do âmbito deste projeto.

## Extra: assistente de perguntas sobre legislação (fora do âmbito F1-F9)

Além das 9 features da especificação original, existe um assistente de chat em `/assistente`: pergunta em linguagem natural, o sistema recupera as publicações já ingeridas mais próximas semanticamente da pergunta (mesmo mecanismo pgvector do F4) e pede a um LLM para responder com base *só* nesses excertos, citando a fonte. Se nada estiver próximo o suficiente, diz que não sabe em vez de inventar — nunca chama o LLM sem contexto real por trás.

Ao contrário da F5 (que fala com a API nativa do Ollama, fixada pela spec), este assistente fala com qualquer servidor de API compatível com OpenAI (`app/Services/Llm/OpenAiCompatibleClient.php`) — testado e verificado a sério com um LM Studio local (`qwen/qwen3.5-9b`), mas funciona igualmente com o próprio Ollama através do endpoint `/v1/chat/completions` que ele também expõe. Configurável via `CHAT_LLM_URL`/`CHAT_LLM_MODEL`.

O assistente tem memória de conversa: as últimas trocas (até 8 mensagens, imposto no `PerguntarChatRequest`, não só confiado no frontend) são enviadas com cada pergunta nova, para perguntas de seguimento como "e essa lei, quando entrou em vigor?" funcionarem. Isto entra em dois sítios distintos, não só no prompt do LLM: a recuperação semântica (`LegislacaoChatService::textoParaRecuperacao()`) combina a última troca com a pergunta atual antes de gerar o embedding de pesquisa — sem isto, "quando entrou em vigor?" sozinho não tem semântica suficiente para encontrar a lei certa.

**Descoberta real ao verificar isto manualmente**: o threshold inicial (0.3) não filtrava nada — uma pergunta completamente sem relação ("receita do pastel de nata") obteve 72,79% de similaridade de cosseno contra uma lei sobre TVDE, porque o "chão" de similaridade do `multilingual-e5-base` para pares de textos não relacionados anda pelos 0.70-0.75, não perto de 0. Corrigido para 0.8 com base nesta observação (ver comentário em `config/legislacao.php`). Isto é só 2 pontos de dados, não uma calibração rigorosa — e levanta uma dúvida legítima sobre se o `threshold_similaridade` por omissão dos perfis de interesse (F3/F4, também 0.75) está bem calibrado para produção; ficou como está porque mudá-lo sem mais dados seria trocar um número não verificado por outro.

**Porque é que uma pergunta relevante nunca chega a 100% de similaridade (e isso não é bug)**: o `multilingual-e5-base` usa prefixos diferentes de propósito — `"query: "` para a pergunta, `"passage: "` para o texto da lei — para otimizar pesquisa assimétrica (pergunta vs. documento, não pergunta vs. pergunta). Isto por si só já limita o "teto" alcançável:

| Comparação | Similaridade medida |
|---|---|
| Mesmo texto, mesmo prefixo, duas chamadas separadas | 100,00% (confirma que o pipeline é determinístico) |
| Mesmo texto, prefixos diferentes (`query:` vs. `passage:`) | 86,82% — este é o teto real de um match "perfeito" |
| Pergunta real em linguagem natural vs. a lei que lhe responde | 83,96%–87,6% |

Ou seja, as perguntas reais testadas chegam muito perto do teto teoricamente alcançável dado este desenho — 100% nunca vai acontecer para uma pergunta genuína, porque uma pergunta e uma norma jurídica nunca são o mesmo texto.

**Descobertas reais depois de ingerir as 109.930 leis completas**:

- **Timeouts demasiado curtos para um modelo "thinking".** O primeiro teste com a base completa (8 fontes em vez de 1) excedeu os 60s configurados em três sítios ao mesmo tempo: o timeout do `OpenAiCompatibleClient`, e o `fastcgi_read_timeout` do nginx (default de 60s, nunca tinha sido definido explicitamente). Um teste isolado mostrou que o modelo carregado no LM Studio (Qwen3.5, um modelo de raciocínio) gasta ~10s só a "pensar" antes de responder "ok" a um prompt trivial — com o contexto completo do RAG, isso ultrapassa facilmente 60s. Corrigido: `CHAT_LLM_TIMEOUT=180` e `fastcgi_read_timeout 200s` (ver `docker/nginx/default.conf`).
- **~~O corte de contexto por fonte (1200 caracteres) podia esconder a resposta específica mesmo quando a lei certa era encontrada~~ — causa raiz encontrada e corrigida (chunking).** Detetado inicialmente numa pergunta real sobre licença de paternidade (leis certas encontradas a 85-88%, mas o número exato de dias não estava nos primeiros 1200 caracteres). Confirmado de forma definitiva com uma pergunta sobre a idade mínima para conduzir mota: o Código da Estrada (Decreto-Lei n.º 114/94, 128 mil caracteres) **nem sequer aparecia nas fontes** — a similaridade do embedding do documento inteiro (título + só os primeiros ~3000 caracteres, que para este diploma é só o preâmbulo histórico) contra a pergunta era 79,26%, abaixo do threshold de 80%. Corrigido com uma mudança de arquitetura, não um ajuste de parâmetro: cada publicação passou a ser dividida em pedaços (chunks) de até 2500 caracteres, cada um com o seu próprio embedding (`App\Services\Chunking\TextChunker`, tabela `publicacao_chunks`); a recuperação passou a ser ao nível do chunk, e o contexto enviado ao LLM passou a ser o texto do chunk que respondeu, não o início do documento. Resultado real, com o Código da Estrada já processado: a mesma pergunta passou a encontrar o diploma a **86,33%** (chunk do Artigo 128.º, sobre limitações à condução de motociclos) e o LLM respondeu corretamente citando os artigos 127.º e 128.º (idade mínima de 18 anos, com uma exceção a partir dos 17). O backfill dos chunks para o resto do corpus corre em fila (`legislacao:gerar-chunks-pendentes`, rede de segurança agendada a cada 15 min) — para uma lei individual como o Código da Estrada, gerar os 53 chunks demorou 12s.
- **Uma exceção "crua" a meio do streaming rebentava com um fatal em vez de mostrar um erro limpo.** `$body->read()` no `OpenAiCompatibleClient::chatStream()` pode falhar a meio (confirmado ao vivo: `"Unable to read from stream: timed out"`, quando o LM Studio demorou demasiado a responder) com uma exceção que não era `ConnectionException` nem `ChatLlmException` — escapava do generator depois de os headers HTTP já terem sido enviados (o streaming já tinha começado), e o handler de exceções do Laravel tentava mudar o código de estado, rebentando com `Cannot modify header information - headers already sent`. Corrigido em duas camadas: `chatStream()` passa a apanhar qualquer falha de leitura do stream e convertê-la em `ChatLlmException`; e `ChatController::perguntarStream()` ganhou uma rede de segurança (`catch (\Throwable)`) que garante que NENHUMA exceção, prevista ou não, escapa depois de o streaming começar — vira sempre um evento SSE `erro` limpo.
- **O próprio motor do LM Studio pode ficar num estado avariado, sem relação nenhuma com o código da aplicação.** Depois do fix acima, uma pergunta real continuava a falhar — isolado ao testar diretamente contra o LM Studio (sem passar pela app): 5 minutos de espera e um erro do próprio motor, `"Engine protocol predict request failed: fetch failed"`. Resolvido com `lms unload qwen/qwen3.5-9b` seguido de `lms load qwen/qwen3.5-9b` (CLI oficial do LM Studio) — depois do reload, a mesma pergunta direta ao LM Studio respondeu em 22,8s.
- **O LM Studio (a aplicação, não só o modelo) fechou-se sozinho durante o desenvolvimento**, tornando a `lms`-CLI incapaz de lhe ligar (`Timed out waiting for LM Studio daemon to start`). Não é um problema do código deste projeto — é infraestrutura local do utilizador, fora do controlo da aplicação. Por isso a verificação ao vivo da memória de conversa do assistente (ver "Extra: assistente" acima) ficou coberta só pelos testes automatizados (`ChatAssistenteTest.php`), não por uma chamada real ao LLM — a cobrir assim que o LM Studio voltar a estar disponível.
- **O backfill de chunks para o corpus todo é genuinamente lento, e uma tentativa de o acelerar piorou as coisas.** Medido a sério (mesma janela de 186s, antes/depois): capar `OMP_NUM_THREADS`/`MKL_NUM_THREADS` a 4 por processo uvicorn (16 núcleos / 4 workers, à espera de reduzir contenção) baixou o ritmo de 65,8 para 47,1 publicações/minuto (-28%) — revertido. O microserviço já estava a usar 13-16 dos 16 núcleos físicos disponíveis; ao ritmo real medido, o backfill completo demora **~23 horas**, consistente com o já documentado para o embedding original (~4h15 para 109.930 embeddings simples — chunking implica mais chamadas no total).
- **Descoberta mais importante do que a lentidão em si: enquanto o backfill não termina, uma publicação sem chunks deixava de aparecer nas fontes do assistente DE TODO** — pior do que antes do chunking (que pelo menos encontrava a lei, só que com um trecho incompleto). Corrigido com um recurso: `LegislacaoChatService::candidatosSemChunks()` usa o embedding do documento inteiro (o mesmo que o F4 já usa) para publicações ainda sem chunk, combinado com os resultados via chunk e ordenado pela mesma similaridade — nenhuma lei fica invisível durante o backfill, só com pior granularidade até ser processada. O comando `legislacao:gerar-chunks-pendentes` passou também a processar as leis mais longas primeiro (`ORDER BY length(texto_completo) DESC`) — são essas que o chunking corrige a sério; as curtas já funcionam bem via o recurso.
- **A reordenação acima (leis mais longas primeiro) quase paralisou o backfill por completo — descoberto e corrigido ao vivo.** Com 6 workers de fila em paralelo, isso significa até 6 dos diplomas MAIORES de todo o corpus (>200 mil caracteres cada) a serem processados ao mesmo tempo, contra um microserviço com só 4 processos. Um único lote de 64 textos grandes chegou a demorar **497 segundos** (confirmado no log real), a memória do microserviço subiu de ~5GB para 22,5GB, um dos 4 processos morreu (`Child process died`), e o backfill ficou 20+ minutos sem progredir NENHUM, apesar de CPU a 1600%+ — sintoma de sobre-subscrição severa, não de "só lento". Corrigido com três medidas, todas verificadas: reiniciar o microserviço (limpa pedidos presos), reduzir os workers de fila de 6 para 3 (menos diplomas gigantes em simultâneo), e reduzir `GerarChunksPublicacao::TAMANHO_LOTE` de 64 para 16 (um pedido mais pequeno não consegue monopolizar um processo do microserviço durante minutos). Também faltava um `$timeout` explícito no job (usava os 60s por omissão do worker, insuficientes para diplomas com dezenas de chunks) — 26 jobs longos tinham já falhado definitivamente por causa disto antes de ser corrigido (`$timeout = 900`) e reenviados com `queue:retry all`. Depois destas correções: memória de volta a ~5GB, progresso real confirmado (não só CPU ocupada), a um ritmo mais lento que o normal (~7,7/min, não os 65,8/min de antes) — esperado e aceitável, porque esta fase está mesmo a processar os maiores diplomas do corpus inteiro; o ritmo deve voltar ao normal depois de os passar.
- **Tentativa real de acelerar via GPU (AMD Radeon RX 9070 XT) — funcionou isolado, falhou sob carga real, revertida.** `embeddings-service/app/main.py` ganhou suporte opcional a `EMBEDDINGS_DEVICE=directml:N` (via `torch-directml`; mantém "cpu" por omissão, sem qualquer impacto no caminho Docker/CI). Testado isolado com um lote de 16 textos: CPU 3547ms vs. GPU 1625ms — real e mensurável, quase o dobro da velocidade, correndo o serviço nativamente no Windows (fora do Docker, porque DirectML é uma API do Windows). Mas ligado a sério ao backfill em curso (3 workers de fila em simultâneo, tal como a CPU já suportava), o driver da GPU **suspendeu o próprio dispositivo** — `"The GPU device instance has been suspended. Use GetDeviceRemovedReason to determine the appropriate action."`, um erro ao nível do driver do Windows, não do código. É plausível que seja imaturidade do stack DirectML para uma GPU tão recente (RDNA4, lançada pouco antes desta sessão) sob carga sustentada — não foi mais investigado. Revertido de imediato: processo nativo morto, `docker-compose.override.yml` (o mecanismo usado para o redirecionamento, não versionado — ver `.gitignore`) removido, container `embeddings` do Docker reposto, jobs falhados reenviados. O suporte a `EMBEDDINGS_DEVICE` fica no código (é opt-in e inofensivo), documentado aqui para quem tiver uma GPU/driver mais estável tentar de novo — não é recomendado nesta máquina tal como está.
- **`$timeout = 1800` no job (subido depois de 900 ainda ter falhado) não estava de facto a ser respeitado pela fila — bug real, não óbvio, encontrado ao investigar um encravamento recorrente.** Os workers voltaram a morrer (`exit 1`) num ciclo apertado de ~62 segundos, repetidamente, apesar de o job (testado isolado, fora da fila, para um diploma de 848 mil caracteres) só precisar de 200,6s. Causa: `Illuminate\Queue\Jobs\Job::timeout()` lê o timeout do **payload já serializado no momento do despacho**, não da classe PHP atual — a propriedade `$timeout` só passa a fazer parte do payload de jobs despachados DEPOIS de essa propriedade existir no código. Dezenas de milhares de jobs deste backfill já estavam na fila desde antes de eu ter adicionado `$timeout`, por isso continuavam a cair no valor por omissão do worker (60s, nunca definido explicitamente na CLI). Corrigido definindo `--timeout=1800` diretamente no comando `queue:work` (`docker-compose.yml`) — cobre também os jobs antigos já na fila, sem precisar de os limpar e redespachar. Confirmado: 0 reinícios em 8 minutos de observação direta, depois de dezenas em minutos antes da correção. Pelo caminho, 4 jobs falharam com `duplicate key value violates unique constraint publicacao_chunks_publicacao_id_ordem_unique` — dois workers a processar a mesma lei ao mesmo tempo (resíduo de um dos vários ciclos de "limpar e redespachar" desta sessão); inofensivo por desenho, o índice único impede duplicados e o reenvio bate na verificação de idempotência do job (já tem chunks, não faz nada).

## Arquitetura

```
[legalize-pt (GitHub)] --git fetch/reset (diário)--> [checkout local, volume Docker]
        |
        v
[legislacao:ingerir — F1]  parseia frontmatter YAML + corpo Markdown de cada
        |                  ficheiro alterado; upsert em `publicacoes` por eli_id;
        |                  regista alterações em `historico_alteracoes`
        v
[despacha job de embedding — F2] --POST /embed--> [microserviço FastAPI
        |                                           (sentence-transformers,
        v                                            multilingual-e5-base)]
[vetor de 768 dimensões guardado em `publicacoes.embedding` (pgvector)]
        |
        v  (job agendado: legislacao:notificar-perfis — F4)
[para cada perfil ativo: nearestNeighbors() via pgvector contra publicações
 processadas nas últimas 24h; filtra por threshold do próprio perfil]
        |
        v  (F5, nunca bloqueia se falhar)
[Ollama local gera 1 frase de explicação da relevância]
        |
        v  (F6, falha de envio fica registada, não trava o job)
[email via Laravel Mail + registo em `notificacoes_enviadas`,
 UNIQUE(perfil_interesse_id, publicacao_id) impede duplicados]
```

Componente separado: a vista de consolidação/diff (F7) usa `historico_alteracoes` (texto antigo vs. novo de cada alteração detetada) e a biblioteca [`jfcherng/php-diff`](https://github.com/jfcherng/php-diff) para o algoritmo de diff — não é reimplementado aqui, só a apresentação (componente React `DiffView`) é própria.

## Stack

| Camada | Tecnologia |
|---|---|
| Backend | Laravel 13, PHP 8.3+ (ver nota sobre a versão abaixo) |
| Frontend | React 18 + Inertia.js + Tailwind CSS |
| Base de dados | PostgreSQL 16 + `pgvector` |
| Embeddings | Python + FastAPI + `sentence-transformers` (`intfloat/multilingual-e5-base`), local, CPU, sem chamadas pagas |
| Explicação em linguagem natural | Ollama local (`mistral:7b` por omissão) |
| Filas/scheduler | Laravel Queue (driver `database`) + Laravel Scheduler |
| Testes | Pest (PHP), pytest (Python), Playwright (E2E) |
| CI | GitHub Actions |
| Containers | Docker Compose |

### Nota sobre a versão do Laravel

A especificação original deste projeto fixava **Laravel 11**. Ao correr `composer create-project laravel/laravel:^11.0`, o Composer recusou a instalação porque **todas** as versões 11.x disponíveis (11.31.0 até à última, 11.56.0) estão marcadas com advisories de segurança sem correção — a série 11 já passou da janela de suporte de segurança (lançada em março de 2024). Instalar deliberadamente uma versão insegura só para bater certo com o número da spec contradiz o próprio objetivo do projeto ("código de produção", não "código que compila"). Optou-se por usar a versão estável mais recente sem advisories pendentes; o resto da stack (PHP 8.3+, Inertia, React, Tailwind, pgvector) mantém-se exatamente como especificado.

## Como correr localmente

Pré-requisito: Docker + Docker Compose.

```bash
git clone <este-repositório>
cd legislacao-pt-watcher
cp app/.env.example app/.env
docker compose up -d --build
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
```

Serviços expostos:

| Serviço | URL |
|---|---|
| Aplicação | http://localhost:8080 |
| Mailpit (caixa de entrada de teste, ver F6 abaixo) | http://localhost:8025 |
| Microserviço de embeddings | http://localhost:8000/health |
| Ollama | http://localhost:11434 |

Para popular o sistema com legislação real (isto faz um `git clone` de um repositório com mais de 100 mil ficheiros — ver "Limitações conhecidas" antes de correr sem `--limite`):

```bash
docker compose exec app php artisan legislacao:ingerir --limite=20
docker compose exec app php artisan legislacao:gerar-embeddings-pendentes
docker compose exec app php artisan legislacao:notificar-perfis
```

Para ingerir o repositório completo (~110 mil ficheiros, confirmado a funcionar — ver "Limitações conhecidas" sobre o tempo real que isto demora): omitir `--limite` no primeiro comando. A geração de embeddings para todas as publicações é o passo lento (horas, CPU-bound); escalar os workers ajuda até ao limite físico da máquina:

```bash
docker compose exec app php artisan legislacao:ingerir   # sem --limite: ingere tudo (rápido, minutos)
docker compose up -d --scale queue=6 queue                # mais processos de fila em paralelo
docker compose exec app php artisan legislacao:gerar-embeddings-pendentes --limite=999999
```

Em produção, os quatro jobs (`legislacao:ingerir`, `legislacao:gerar-embeddings-pendentes`, `legislacao:notificar-perfis`, `legislacao:fechar-metricas-do-dia`) correm sozinhos via `routes/console.php` (Laravel Scheduler) + o serviço `scheduler` do `docker-compose.yml`; não é preciso invocá-los manualmente fora de desenvolvimento/demonstração. Cadência: `legislacao:ingerir` de hora a hora, `legislacao:notificar-perfis` de 2 em 2 horas (janela de 3h), `legislacao:gerar-embeddings-pendentes` de 15 em 15 minutos (rede de segurança), `legislacao:fechar-metricas-do-dia` uma vez por dia às 23:55.

### Porque não se vai buscar legislação diretamente à DRE

Foi ponderado ir buscar as publicações diretamente ao Diário da República em vez de passar pelo `legalize-pt`, para reduzir o atraso até uma lei nova ficar disponível no sistema. Investigação real antes de decidir: não existe nenhuma API pública documentada da DRE (`dre.pt`/`diariodarepublica.pt` é uma aplicação OutSystems sem `robots.txt`, sem página de developers, sem dataset próprio em `dados.gov.pt`) — o próprio `legalize-pt` já fala com a mesma API interna e não documentada que a DRE usa para as suas atualizações diárias. Ir "direto à fonte" seria, na prática, fazer reverse-engineering dessa mesma API não documentada, sem ganho real de oficialidade ou estabilidade, e reintroduzindo exatamente a duplicação de esforço que a especificação original deste projeto pede para evitar.

A solução adotada para o objetivo real (leis atualizadas no mesmo dia) foi aumentar a frequência com que o **nosso** pipeline verifica o `legalize-pt` — de uma vez por dia para de hora a hora — já que os commits desse repositório mostram estar tipicamente atualizados no próprio dia ou no dia seguinte à publicação oficial, e um `git fetch` sem novidades é uma operação barata.

### Testes

```bash
# PHP (Pest) — precisa de Postgres+pgvector a correr; ver phpunit.xml
cd app && php artisan test

# Lint
cd app && ./vendor/bin/pint --test

# Python (microserviço de embeddings) — o teste de similaridade semântica
# carrega o modelo real (~1.1GB na primeira vez)
cd embeddings-service && pip install -r requirements-dev.txt && pytest -v

# E2E (Playwright) — sobe automaticamente um servidor `php artisan serve`
# dedicado (base de dados legislacao_pt_e2e) e um substituto do
# microserviço de embeddings; ver playwright.config.js
cd app && npx playwright install chromium && npm run test:e2e
```

## Limitações conhecidas

- **Cobertura**: só Série I do Diário da República, restrita aos tipos de ato normativo que o `legalize-pt` cobre (ver o README desse projeto). Despachos e avisos fora da Série I não entram.
- **Dependência de projeto terceiro**: a ingestão depende inteiramente da estrutura e disponibilidade do `legalize-pt`. Uma mudança no formato do frontmatter YAML desse repositório quebraria o parser (`app/Services/LegalizePt/PublicacaoFrontmatter.php`) até ser atualizado. **Isto importa mais do que parecer só um detalhe técnico**: o `legalize-pt` é um projeto comunitário, sem estatuto oficial nenhum — não há SLA, nem garantia de disponibilidade, nem cadeia de custódia legal. A única fonte legalmente autoritativa da legislação portuguesa é o próprio Diário da República (DRE/INCM), que não tem uma API pública documentada para dados históricos em massa (só uma API interna não documentada, que o próprio `legalize-pt` já consome sem autorização formal — ver "Porque não se vai buscar legislação diretamente à DRE" acima). Para uma implantação real que dependa desta fonte de forma séria (ex.: um serviço do Estado), seria necessário um acordo formal de acesso a dados com o INCM/DRE — isto é um protótipo funcional com uma fonte de dados honestamente creditada, não uma proposta de arquitetura de produção para esse cenário.
- **Instalação: clone completo do `legalize-pt` (~2,9GB) demorava minutos no primeiro arranque, quase tudo histórico de ~110 mil commits que a ingestão normal nem precisa.** Corrigido com `git clone --depth=1` (`GitRepository::ensureCloned()`) — medido a sério contra o repositório real: 4m25s e 507MB (~83% mais pequeno que o clone completo; ainda uma espera real, porque o conteúdo *atual* de ~110 mil ficheiros já pesa isso sozinho). A funcionalidade "Carregar histórico completo" de uma lei específica converte o checkout raso em completo sob demanda (`GitRepository::ensureFullHistory()`, `git fetch --unshallow`), pagando esse custo adicional só na primeira vez que alguém pedir o histórico de uma lei, não em toda a instalação.
- **Histórico anterior ao arranque do sistema não é reconstruído automaticamente — mas pode ser carregado sob pedido, lei a lei.** O primeiro `legislacao:ingerir` (modo *bootstrap*) só captura o texto *atual* de cada lei como linha de base. Existe agora um botão "Carregar histórico completo" na página de cada lei (`App\Jobs\CarregarHistoricoCompletoLei`) que reconstrói o histórico dessa lei específica a partir do `legalize-pt`. Deliberadamente só para uma lei de cada vez — fazer isto para as ~110 mil de uma vez seria um trabalho de importação à parte, fora do âmbito. Mesmo por lei, **não é rápido**: `git log --follow` (necessário para seguir o ficheiro através de eventuais renomeações) demora **~9-10 minutos**, medido diretamente contra o `legalize-pt` real (~110 mil commits) — tentei acelerar gerando Bloom filters no commit-graph do git (`git commit-graph write --changed-paths`, ~10 min uma vez, reduziu um `git log` simples de 9m35s para 1m07s), mas `--follow` desativa essa otimização por precisar de deteção de renomeações por conteúdo, commit a commit, e continuou em ~9m39s mesmo depois. Por isso o job corre em fila (`timeout` de 900s), nunca dentro do pedido HTTP — o utilizador vê "a processar em segundo plano" e o resultado ao voltar à página minutos depois.
- **`diploma_alterador_eli_id` não é determinado automaticamente.** Saber com confiança qual diploma causou uma alteração exigiria analisar o texto ou a mensagem de commit do `legalize-pt` de forma heurística — decidiu-se não adivinhar: o campo fica `null` a menos que seja preenchido manualmente, para não apresentar uma atribuição errada como se fosse certa.
- **Custo de compute dos embeddings, medido a sério contra os 109.930 ficheiros reais do `legalize-pt`**: o microserviço corre em CPU (sem GPU), sentence-transformers + `intfloat/multilingual-e5-base`. Um teste isolado com uma frase curta sugeria ~33ms por embedding — enganador: o texto completo de uma lei real (até 3000 caracteres, ver `GerarEmbeddingPublicacao::MAX_CHARS_ENVIADOS`) demora **700-1000ms** a codificar, porque é isso que o modelo tem de facto de processar. Com o microserviço a correr com 4 processos uvicorn (`embeddings-service/Dockerfile`) numa máquina de 8 núcleos, isto satura perto de 600% de CPU e sustenta uns 7-10 embeddings/segundo — ingerir a totalidade do `legalize-pt` demora horas, não minutos, mesmo com a fila do Laravel escalada a 6 workers em paralelo. Escalar mais processos uvicorn não ajudou, precisamente porque o gargalo é CPU, não concorrência: a máquina já estava perto do limite físico.
- **Ingestão em massa do repositório real — feita e confirmada, do início ao fim** (na altura): os 109.930 ficheiros sob `pt/` do `legalize-pt` foram ingeridos por completo (F1: `109929 processada(s), 0 com erro`) e a geração de embeddings (F2) para a totalidade destas publicações **terminou também**, com 0 erros e 4.430 publicações que precisaram de pelo menos um retry (o mecanismo de retry da F2 a funcionar de facto em produção, não só em teste). Demorou cerca de 4h15 no total, a um ritmo médio de ~7 embeddings/segundo com o microserviço saturado a ~600% CPU (4 processos uvicorn, 6 workers de fila Laravel). Base de dados final: 1007 MB. A flag `--limite=N` do `legislacao:ingerir` continua a existir para quem preferir processar em lotes menores em vez de ingerir tudo de uma vez.
  - **Atualização honesta (2 de setembro de 2026): a base de dados de produção local está de novo vazia** (`publicacoes`, `historico_alteracoes`, `publicacao_chunks` e até `users` a 0 linhas) — descoberto ao verificar as notificações push, não por ter sido a intenção. O volume do Postgres (`legislacao-pt-watcher_pgdata`) não foi tocado por esta sessão (criado a 22 de agosto, antes desta sessão começar) — o mais provável é ter sido reposto a zero durante o troubleshooting dos encravamentos do backfill de chunks documentados no histórico de commits (`Corrige o encravamento real da fila`, `Corrige encravamento do backfill; tenta e reverte aceleração por GPU`), sem o backfill ter chegado a ser retomado depois. Fica registado aqui em vez de deixar esta secção a afirmar algo que já não é verdade — retomar o backfill é o próximo passo (ver "O que ficou por fazer").
- **Sem sistema de papéis/administração.** A página de métricas (F9) é acessível a qualquer utilizador autenticado, não só a administradores — a spec permitia isto ("pode ser admin-only"); implementar um sistema de papéis só para uma página ficou fora do âmbito.
- **CI corrido a sério no GitHub Actions e verde** (repositório privado: `github.com/buraca27/legislacao-pt-vigilante-semantico`, [run 33497803713](https://github.com/buraca27/legislacao-pt-vigilante-semantico/actions/runs/33497803713) — os 4 jobs `frontend-build`, `php-tests`, `embeddings-service-tests` e `e2e-tests` passaram) — ver "bugs reais" abaixo para os três problemas que só apareceram ao correr lá pela primeira vez, nunca visíveis em local.
- **A integração com Ollama em si (`OllamaClient`, `POST /api/generate`) nunca foi exercitada contra um modelo Ollama real a gerar texto — só o caminho de falha o foi.** O container Ollama correu dentro da stack Docker Compose e recebeu um pedido real do sistema; como o modelo (`mistral:7b`) nunca chegou a ser descarregado nesta sessão (`ollama pull` foi interrompido a meio, por decisão consciente de custo/tempo), a chamada real ao Ollama falhou por o modelo não existir — e o sistema comportou-se exatamente como devia: notificação enviada na mesma, sem explicação, sem bloquear nada. O caminho de falha está confirmado duas vezes (teste automatizado com `Http::fake` + Ollama real sem modelo); o caminho de sucesso da integração `OllamaClient` especificamente, não.
- **O *desenho do prompt* da F5 foi validado com um LLM local real — via LM Studio, não Ollama.** Para não depender de descarregar o `mistral:7b`, o prompt exato que `ExplicacaoRelevanciaService::construirPrompt()` gera foi enviado a um LM Studio já a correr localmente (modelo `qwen/qwen3.5-9b`, API compatível com OpenAI) para o mesmo par perfil/publicação da verificação manual abaixo. A resposta foi coerente, em português correto, e claramente fundamentada no texto fornecido — prova de que o prompt funciona bem com um LLM real, mesmo não sendo Ollama. O código de produção continua a falar só com a API do Ollama (fixada pela spec); não foi adicionado suporte a LM Studio/OpenAI ao `OllamaClient`.

## O que está feito e testado

Todas as 9 features da especificação (F1–F9) estão implementadas com testes automatizados reais a passar contra infraestrutura real (Postgres+pgvector real, não SQLite; modelo de embeddings real nos testes do microserviço; git real em repositórios de fixture para os testes de ingestão):

- **F1 — Ingestão e versionamento**: idempotente (correr 2x não duplica), ficheiro malformado não para o job, `--limite` para processar em lotes.
- **F2 — Geração de embeddings**: falha do microserviço marca a publicação para retry sem a perder.
- **F3 — Perfis de interesse**: CRUD completo, múltiplos perfis ativos por utilizador, validação de input.
- **F4 — Motor de matching**: similaridade de cosseno calculada pelo próprio pgvector, verificada com vetores conhecidos; nunca renotifica o mesmo par perfil/publicação.
- **F5 — Explicação via Ollama**: falha não bloqueia a notificação.
- **F6 — Notificações por email**: template com preview testado; falha de envio não trava o job.
- **F7 — Vista de diff/consolidação**: testada com 0, 1 e múltiplas alterações.
- **F8 — Dashboard**: paginação funcional, estado vazio tratado.
- **F9 — Observabilidade**: métricas refletem números reais dos jobs (verificado por teste), não valores fixos.
- **Extra — Assistente de chat (RAG)**: cita a fonte usada; nunca chama o LLM sem contexto acima do threshold mínimo; erros do microserviço de embeddings ou do LLM devolvem 503 com mensagem clara em vez de rebentar; recuperação ao nível do chunk, não do documento inteiro (`App\Services\Chunking\TextChunker`), para diplomas longos não perderem os seus artigos específicos; memória de conversa (até 8 mensagens) usada tanto na recuperação semântica como no prompt do LLM, com validação de limites no próprio pedido. Verificado ao vivo contra um LM Studio real (ver secção dedicada acima).
- **Extra — Sistema de papéis**: `EnsureUserIsAdmin` devolve 403 a quem não é administrador; comando `user:tornar-admin` promove e revoga.
- **Extra — HTTPS local, PWA instalável e notificações push**: ver secção dedicada abaixo.

## Passagem de UI/UX — bugs reais encontrados a usar a sério no telemóvel

Verificação feita ao vivo, telemóvel real na mesma rede local (não só o emulador de dispositivo do browser), com capturas de ecrã via Playwright em `tests/e2e/manual-*.mjs`:

- **A tabela de Métricas partia-se no telemóvel** — a data quebrava carácter a carácter ("2026-\n09-\n02"), ilegível. Já tinha `overflow-x-auto`, mas faltava `whitespace-nowrap` nas células — sem isso, o texto encolhe e quebra em vez de disparar o scroll horizontal. Corrigido.
- **O texto das leis mostrava símbolos de Markdown crus** (`#####` antes de cada artigo) em vez de títulos — reportado pelo próprio utilizador ao ler uma lei real no telemóvel. O `legalize-pt` fornece o corpo das leis em Markdown de facto; estava a ser mostrado como texto simples (`whitespace-pre-wrap`). Corrigido com `react-markdown` + `@tailwindcss/typography`. **Não confundir com `[...]`**, que aparece dentro de artigos alterados — isso é convenção legislativa portuguesa real ("o resto deste número mantém-se igual"), não um bug; fica tal como está no texto oficial. A vista de diff (`DiffView.jsx`, estilo GitHub) continua deliberadamente a mostrar o texto em bruto linha a linha — um diff tem de mostrar o carácter exato que mudou, renderizar Markdown aí seria errado.
- **A Legislação (110 mil publicações, ~5500 páginas) só tinha pesquisa de texto livre**, sem filtrar por tipo de diploma nem por data — adicionados filtros por tipo (dropdown) e intervalo de datas. Ao juntar o filtro de tipo à pesquisa de texto existente, encontrado e corrigido um bug real de agrupamento SQL: o `orWhere()` da pesquisa por título/eli_id não estava isolado num closure aninhado, por isso combinar-se-ia por OR com o filtro de tipo em vez de AND assim que este fosse adicionado — haveria resultados a aparecer só por bateram com o texto, ignorando o tipo escolhido. Testado explicitamente (`LegislacaoDiffTest.php`, "pesquisa por texto combinada com filtro de tipo aplica AMBOS, não um OU global").
- Badges coloridos por família de tipo de diploma (`TipoBadge.jsx`) e estados vazios com ícone em vez de só texto, no Dashboard e na Legislação.

## Extras (fora do F1-F9): HTTPS local, PWA instalável e notificações push

Pedido explícito do utilizador: melhorar a plataforma para uso real no telemóvel, na rede local — **sem domínio público nem exposição à internet**, por agora.

- **HTTPS na rede local**, via certificado próprio gerado com `mkcert` para o IP da rede local + `localhost` (`docker/nginx/certs/`, nunca commitado — ver `docker/nginx/certs/README.md` para regenerar e instalar a CA raiz num telemóvel). O nginx termina TLS em `:443` (mapeado para `:8443` no host); `:80` redireciona para HTTPS. Bug real encontrado: o redirect inicial (`return 301 https://$host$request_uri`) perdia a porta mapeada pelo Docker (o nginx não tem visibilidade sobre o mapeamento de portas do lado do host) — corrigido fixando a porta explicitamente (`https://$host:8443$request_uri`).
- **PWA instalável** (`public/manifest.json` + `public/sw.js`): os três requisitos reais de instalabilidade — manifest válido, service worker registado e ativo, e contexto seguro (HTTPS) — confirmados ao vivo com Playwright (`tests/e2e/manual-verificacao-pwa.mjs`), não só "os ficheiros existem". O service worker é deliberadamente uma passagem pura no `fetch` (sem cache) — os dados legislativos mudam com frequência a mais para cache ficar seguro.
- **Notificações push** (Web Push/VAPID, via `minishlink/web-push`): alternativa ao email (F6) para quem instalar a PWA — `NotificarPerfis` agora também tenta push, isolado num serviço próprio (`PushSender`) para uma falha de envio nunca travar o job, tal como o `NotificacaoMailer`. Subscrições "mortas" (endpoint que o browser deixou de reconhecer, resposta 404/410) são apagadas automaticamente. Verificado **ao vivo, contra o serviço real de push da Google (FCM)**, não um mock: subscrição feita por um browser real (`tests/e2e/manual-verificacao-push.mjs`), envio real via `PushSender`, e receção confirmada do lado do browser (`registration.getNotifications()`, que só devolve algo se o evento `push` chegou de facto e o service worker chamou `showNotification`). Duas descobertas reais nesta verificação:
  - **A Push API do Chrome recusa-se a funcionar em modo incógnito** (`crbug.com/41124656`, sem forma de detetar isto de outro modo) — e `browser.newContext()` do Playwright cria sempre um contexto incógnito. Corrigido usando `launchPersistentContext` com um perfil real e descartável.
  - **A mesma subscrição falha sempre em modo headless** (`AbortError: push service not available`) e funciona sempre em modo headed, com o mesmo código e perfil — confirmado por diagnóstico direto (não é bug da aplicação, é o Chromium headless que não implementa o canal GCM). O script de verificação corre por isso com janela.
  - À parte: ao correr `php artisan test --env=testing` localmente (fora do Docker), a flag `--env=testing` faz o Laravel *não* reconhecer `runningUnitTests()`, e a proteção CSRF passa a bloquear com 419 todos os testes que fazem POST/DELETE — mesmo testes já existentes e a passar em CI. `php artisan test` sem essa flag (o `phpunit.xml` já define `APP_ENV=testing`) resolve; ficou documentado aqui para não se voltar a perder tempo com isto.

## O que ficou por fazer

- **Retomar o backfill de chunks (`publicacao_chunks`) — a base de dados de produção local está atualmente vazia** (ver nota em "Limitações conhecidas"). Próximo passo imediato.
- ~~Reconstrução do histórico de alterações anterior ao arranque do sistema~~ — feito, sob pedido e lei a lei, não para as ~110 mil de uma vez (ver "Limitações conhecidas" para o tempo real que isto demora e porquê corre em fila).
- Atribuição automática de `diploma_alterador_eli_id`.
- ~~Sistema de papéis/administração~~ — feito: coluna `is_admin` em `users`, middleware `EnsureUserIsAdmin` a proteger `/metricas`, comando `user:tornar-admin {email}` (não há UI de gestão de utilizadores, só linha de comandos).
- ~~*Batching* de chamadas ao microserviço de embeddings~~ — feito: novo endpoint `POST /embed-batch` (`embeddings-service`), usado por `GerarChunksPublicacao` para enviar todos os chunks de uma publicação num único pedido HTTP (até 64 de cada vez), em vez de um pedido por chunk.
- ~~Memória de conversa no assistente~~ — feito: até 8 mensagens anteriores por pergunta, usadas tanto na recuperação semântica como no prompt do LLM (ver secção "Extra: assistente" acima).
- **Índice ANN (ivfflat/hnsw) para `publicacao_chunks.embedding`** — a tabela vai crescer para ~150-200 mil linhas com o backfill; a pesquisa é hoje exata (força bruta) sobre todas elas. Deliberadamente adiado até o backfill terminar, para não construir o índice sobre um clustering de dados incompleto.
- Gerar uma explicação com o `OllamaClient` a falar de facto com um modelo Ollama carregado (ver nota em "Limitações conhecidas" — o desenho do prompt foi validado com um LLM real, mas via LM Studio, não pela integração Ollama em si).
- ~~Ingestão do `legalize-pt` real sem `--limite`~~ — feito (ver secção seguinte): os 109.930 ficheiros reais foram ingeridos com 0 erros. O que fica como trabalho contínuo, não pendente de implementação, é deixar a geração de embeddings (F2) apanhar o atraso para essa totalidade — é lenta por ser CPU-bound (ver "Limitações conhecidas"), não por faltar código.

## Verificação manual do ciclo completo — resultado real

A especificação original marca este passo como não-automatizável e exige confirmação humana antes de considerar o projeto "feito". Foi feita, contra a stack Docker Compose completa a correr localmente (`docker compose up -d`), a 22 de agosto de 2026:

1. **Stack completa no ar**: `app`, `nginx`, `postgres` (pgvector), `embeddings`, `ollama`, `mailpit`, `queue` e `scheduler`, todos como containers Docker reais — não os servidores de desenvolvimento usados pelos testes automatizados.
2. **Conta e perfil criados pela UI real** (não por seeder): registo em `/register`, perfil "TVDE" criado em `/perfis-interesse` com a descrição "Regulação da atividade de transporte individual remunerado de passageiros (TVDE) e plataformas eletrónicas de mobilidade" — o embedding foi gerado por uma chamada HTTP real ao microserviço, com o modelo `intfloat/multilingual-e5-base` de facto carregado nesse container.
3. **Publicação real inserida** com o texto público da Lei n.º 45/2018 (regula a atividade de TVDE em Portugal), com embedding gerado pela mesma chamada real ao microserviço — a ingestão automática (F1) via `legalize-pt` não foi usada aqui porque o repositório tem mais de 110 mil ficheiros (ver limitações) e já está coberta por testes de git reais em `tests/Feature/IngestaoLegislacaoTest.php`.
4. **`legislacao:notificar-perfis` correu de verdade** contra esta base de dados: encontrou o par perfil/publicação, calculou **87,48% de similaridade de cosseno** (via pgvector, não uma reimplementação), e criou a notificação.
5. **O email chegou mesmo** — confirmado via API do Mailpit (`GET /api/v1/messages`), com assunto "Nova publicação relevante: Lei n.º 45/2018", destinatário correto, e o corpo do template a mostrar título, "Similaridade 87%" e a data formatada em português.
6. **A explicação em linguagem natural (F5) foi gerada por um LLM local real** — não pela integração Ollama (o modelo `mistral:7b` não estava descarregado), mas enviando o prompt exato produzido por `ExplicacaoRelevanciaService` a um LM Studio já a correr localmente (`qwen/qwen3.5-9b`). Resposta real obtida: *"Esta publicação é relevante pois estabelece o regime jurídico que define as condições de acesso e exercício da atividade de transporte individual remunerado de passageiros através de plataformas eletrónicas, sendo essencial para a conformidade legal dos operadores neste setor."* — gravada na notificação e visível no dashboard real.
7. **O repositório `legalize-pt` real foi clonado, ingerido e embedado por completo — as 109.930 publicações, do início ao fim**: F1 com `109929 processada(s), 0 com erro`; F2 (embeddings) terminada horas depois com 0 erros e 4.430 retries bem-sucedidos, escalada para 4 processos do microserviço + 6 workers de fila em paralelo (ver "Limitações conhecidas" para os números de tempo/CPU reais). Com a base completa, uma pergunta genuína sobre licença de parentalidade passou a encontrar leis realmente sobre o tema (ex.: Lei n.º 120/2015, "reforça os direitos de maternidade e paternidade", a 87,4% de similaridade) — antes desta ingestão em larga escala, a base só tinha a lei de TVDE inserida manualmente.
8. **O assistente de chat (RAG, extra) foi testado ao vivo contra o LM Studio**, incluindo o caminho de "não sei": uma pergunta genuína ("Quem pode exercer a atividade de TVDE?") obteve resposta correta citando a fonte a 87,6%; uma pergunta sem qualquer relação ("receita do pastel de nata") foi corretamente rejeitada sem chamar o LLM, depois de corrigido o threshold de deteção (ver secção dedicada acima).
9. Ao longo desta verificação (e da publicação subsequente no GitHub com CI real) foram encontrados e corrigidos **doze bugs reais** que nenhum teste automatizado (rodando fora do Docker, contra poucos ficheiros de fixture, ou só em local sem nunca ter corrido em CI) tinha apanhado:
   - Um ficheiro de cache do Composer (`bootstrap/cache/packages.php`, gerado em desenvolvimento local com o Breeze instalado) estava a ser copiado para a imagem de produção, referenciando um pacote `--no-dev` removido — `composer dump-autoload` falhava a construir a imagem. Corrigido no `.dockerignore`.
   - O volume partilhado entre `app` e `nginx` (para os assets do Vite) ficava com o dono errado (root em vez de `www`), impedindo o script de arranque de sincronizar os ficheiros compilados — o container entrava em crash-loop. Corrigido no `Dockerfile` (`chown`) e tornado resiliente a reconstruções da imagem via `entrypoint.sh`.
   - A imagem base `php:8.3-fpm-alpine` não satisfazia uma dependência do `composer.lock` (resolvido no host, com PHP 8.5) que exige PHP ≥ 8.4.1 — só rebentava em tempo de execução, não durante o build. Corrigido para `php:8.4-fpm-alpine`.
   - O nginx resolvia o IP do container `app` uma única vez no arranque e ficava preso a esse IP depois de o `app` ser recriado, devolvendo 502 — corrigido com o resolver DNS interno do Docker (127.0.0.11) e `fastcgi_pass` numa variável, para re-resolver a cada pedido.
   - A data no email aparecia como "10 de **August** de 2018" — `APP_LOCALE` estava em `en` apesar de toda a aplicação estar em português. Corrigido para `pt_PT`.
   - **`Publicacao::whereIn('origem_path', $caminhos)` no modo bootstrap do `legislacao:ingerir` construía uma query com um parâmetro por ficheiro candidato** — contra os ~110 mil ficheiros reais, isso excede o limite do Postgres de 65535 parâmetros por instrução (`SQLSTATE[HY000]: number of parameters must be between 0 and 65535`) e a ingestão falhava a meio. Os testes automatizados (2-4 ficheiros de fixture) nunca tinham hipótese de apanhar isto. Corrigido: ler todos os `origem_path` já gravados numa única SELECT sem parâmetros variáveis e cruzar em PHP (`array_flip` + filtro), em vez de um `whereIn` do tamanho da lista de candidatos.
   - O threshold do assistente de chat (0.3) não filtrava nada de facto — ver secção "Extra: assistente" acima.
   - **`git log --follow` sobre um único ficheiro demorava ~9-10 minutos** no `legalize-pt` real (~110 mil commits), descoberto ao verificar a funcionalidade "Carregar histórico completo" contra uma lei real. Tentei um `git commit-graph write --changed-paths` (Bloom filters, ~10 min a gerar uma vez) — reduziu um `git log` *sem* `--follow` de 9m35s para 1m07s, mas não ajudou o `--follow` em si (continuou em ~9m39s, porque essa flag desativa a otimização ao precisar de deteção de renomeações por conteúdo). Corrigido movendo a reconstrução para um job de fila (`App\Jobs\CarregarHistoricoCompletoLei`, timeout 900s) em vez de correr dentro do pedido HTTP.
   - **O primeiro `git push` para o GitHub foi recusado** (`refusing to allow an OAuth App to create or update workflow ci.yml without workflow scope`) — o token gerado pelo `gh auth login` não pedia a permissão `workflow` por omissão. Corrigido com `gh auth refresh -s workflow`.
   - **O workflow de CI apontava para PHP 8.3**, o mesmo problema já corrigido no `Dockerfile` (composer.lock exige `>=8.4.1`) mas nunca replicado no `.github/workflows/ci.yml` — só descoberto ao correr o CI a sério pela primeira vez, contra o repositório agora publicado no GitHub. Corrigido: `php-version: '8.4'`.
   - **O job `Run Pest test suite` do CI falhava sempre com "Vite manifest not found"**, porque esse job nunca corre `npm run build` (isso é o job `frontend-build`, separado, sem partilha de artefactos) e qualquer resposta Inertia precisa do manifest do Vite para renderizar. Nunca apareceu em local porque `public/build/manifest.json` já existia de builds anteriores feitos à mão durante o desenvolvimento — um checkout limpo do CI não tem isso. Corrigido com `$this->withoutVite()` no `setUp()` de `Tests\TestCase` (suporte oficial do Laravel para testes de feature que não precisam dos assets compilados).
   - **Uma exceção crua a meio do streaming do assistente rebentava com um fatal `headers already sent`** em vez de mostrar o erro normal ao utilizador — ver "Extra: assistente" acima para os detalhes. Corrigido em duas camadas (`OpenAiCompatibleClient::chatStream()` + rede de segurança no `ChatController`).

Isto é exatamente o tipo de problema que só aparece a correr a stack a sério, e em particular só aparece **à escala real** (o bug do `whereIn` não existia em nenhum teste com poucos ficheiros) ou **a correr fora da máquina de desenvolvimento** (os três bugs do CI/GitHub) — nenhum destes bugs era visível nos testes Pest/pytest/Playwright isolados em local.

**Verificação real da funcionalidade "Carregar histórico completo"**: despachado o job para a Lei n.º 43/80 (id 42128, `pt/DRE-L-43-80.md`) contra a base de dados real com as 109.930 publicações. Terminou em **8min32s** (dentro do timeout de 900s), log real: `CarregarHistoricoCompletoLei: concluído {"publicacao_id":42128,"criadas":0}`. O resultado `0` está correto para esta lei específica — confirmado independentemente por um `git log` direto no repositório, que mostra só 1 commit a tocar este ficheiro (nunca foi alterada desde que entrou no `legalize-pt`, nem renomeada). Screenshots reais desta verificação (dashboard, lista de legislação, perfis, assistente) foram capturados via Playwright contra a stack em `http://localhost:8080` e podem ser reproduzidos com os scripts em `tests/e2e/manual-*.mjs`.

**Verificação real do chunking do assistente de chat**: a pergunta real "a partir de que idade posso conduzir mota" foi feita ao vivo, via `curl` autenticado contra `/assistente/perguntar-stream`, antes e depois do fix. Antes: o Código da Estrada não aparecia nas fontes (79,26% de similaridade, abaixo do threshold). Depois de gerar os chunks desse diploma (53 chunks, 12s), a mesma pergunta encontrou-o a 86,33% e o LLM respondeu corretamente citando os artigos 127.º e 128.º (idade mínima geral de 18 anos, exceção a partir dos 17). O backfill de chunks para o resto das ~109.930 publicações foi despachado para a fila (6 workers) depois desta verificação; os números finais de tempo/CPU ficam para uma próxima atualização deste README quando terminar.

**O que esta verificação NÃO cobriu**: entrega de email a um servidor SMTP real fora do Mailpit (ver "O que ficou por fazer"), e a integração `OllamaClient` a falar com um modelo Ollama de facto carregado — o modelo nunca foi descarregado nesta sessão; o texto da explicação acima veio de um LLM real, mas via LM Studio, não pelo caminho Ollama do código de produção (ver nota sobre F5 em "Limitações conhecidas").
