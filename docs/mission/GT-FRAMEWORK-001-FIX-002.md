# GT-FRAMEWORK-001-FIX-002 — bloqueadores da reauditoria

- Data: 17/12/2026
- Repositório: `gouveatech/core`
- Base: `248193a9ab4fba44515ed0ff4a0ce53e35566f11`
- Commit das correções: `5983a3507660629d498e2e9d2257d192d4fd7aed`
- Situação: correções publicadas; aguardando reauditoria direcionada de BL1, BL2 e BL3 antes de preparar a `v0.1.0`.

## Bloqueadores

| ID | Causa | Correção |
|---|---|---|
| BL1 | `ScopeManager::run()` guardava `Fiber::getCurrent()` em variável local suspensa. Essa referência autorretida impedia a destruição imediata e adiava o `finally`. | A verificação de cancelamento foi movida para `isCancelled()`, cujo quadro termina antes da operação do usuário. O teste descarta 200 Fibers aninhadas sem chamar `gc_collect_cycles()`. |
| BL2 | `$creatingSingletons` guardava o objeto Fiber e o mantinha vivo; a resolução interrompida continuava marcada como concorrente e não armazenava o resultado incompleto. | O estado guarda um ID monotônico por container, associado a uma chave fraca em `WeakMap` (`0` para a execução principal). Não mantém Fiber vivo e não reutiliza `spl_object_id()`. A `finally` da resolução remove o marcador quando o Fiber termina ou é destruído. |
| BL3 | `version_compare()` ordena sufixos prerelease desconhecidos abaixo de `-dev`; por isso comparar com o limite `X.Y.Z-dev` aceitava valores como `X.Y.Z-next`. | Caret e tilde agora comparam apenas o prefixo numérico contra o limite superior estável. A comparação do limite inferior e os operadores `=`, `<`, `<=`, `>` e `>=` permanecem inalterados. O prefixo numérico também descarta metadados `+build`. |

## Reprodução antes e depois

As reproduções foram executadas com objetos e nomes sintéticos, sem coleta manual no caso BL1.

| Repro | Antes das correções | Depois das correções |
|---|---|---|
| BL1 — 200 Fibers descartadas em `run()` | 0 limpezas; 200 escopos ativos. | 200 limpezas; 0 escopos ativos. O teste de regressão inclui escopos aninhados e 400 recursos descartáveis, cada um fechado uma vez. |
| BL2 — Fiber abandonada durante factory singleton | `get('pool')` lançava `ConcurrentResolutionException`, inclusive após `gc_collect_cycles()`. | Sem coleta manual, a próxima resolução cria e armazena o singleton completo; a factory é chamada novamente e o valor resultante é reutilizado. |
| BL3 — prereleases na fronteira superior | Os casos medidos `next`, `canary`, `nightly`, `snapshot`, `experimental`, `milestone.1`, `m1`, `final`, `x` e `DEV`, além das fronteiras `0.x` e tilde, retornavam `true`. | Todos retornam `false`, incluindo `alpha`, `beta`, `RC`, `dev`, `preview.7` e os demais rótulos testados. Prereleases dentro do intervalo continuam válidos. |

O teste existente de Fiber descartada também deixou de chamar `gc_collect_cycles()`. Não há chamadas a essa função na suíte.

## Homologação local

- `composer check` em Windows com PHP 8.5.13: 75 arquivos PHP passaram no lint; 51 testes e 1.635 assertions passaram; PHPStan no nível máximo configurado sem erros.
- `composer validate --strict`: válido.
- `composer audit --locked`: nenhum aviso de vulnerabilidade. O Composer local avisou que sua versão está desatualizada; a auditoria de segurança também passou na CI. A ferramenta e as dependências não foram atualizadas nesta missão.
- Demo independente: `validator=passes`, `money_brl=39.80`, `tenant=synthetic-tenant`, `qrcode=<svg` e configuração CLI carregada.
- GouveaTech Code Audit: 8 arquivos da correção, zero achados.
- Auditoria de autoria antes do push: 1 commit, zero achados; autor e committer Angelo Gouvea.
- Os testes existentes de ciclo, concorrência entre Fibers, captive dependency, `closeFiberScopes()`, escopos aninhados e cleanup continuaram passando.

## CI e publicação

- GitHub Actions [run 50065891941](https://github.com/gouveatech/core/actions/runs/50065891941): `success` nos dez jobs da matriz — Ubuntu e Windows, PHP 8.1, 8.2, 8.3, 8.4 e 8.5 — e na demo de integração do pacote publicado.
- Commit de código `5983a3507660629d498e2e9d2257d192d4fd7aed` publicado em `main` por push normal.
- Nenhum outro repositório ou biblioteca homologada foi alterado. Não houve tag, release ou publicação no Packagist.
- SHA candidato à release: `5983a3507660629d498e2e9d2257d192d4fd7aed`, sujeito à reauditoria direcionada. Esta missão não publica a `v0.1.0`.

## Limites remanescentes preservados

- A proteção captive cobre resoluções pelo container durante a construção no mesmo Fiber. Acesso direto a `currentScope()->get()`, referências retidas ou transferidas pelo host e cache tardio por singleton que mantém o container continuam fora da guarda automática.
- Uma referência externa mantém suspensa a execução e a reserva do singleton. `closeFiberScopes()` fecha escopos, mas não cancela a factory nem termina o Fiber; a reserva é liberada quando a execução termina ou o Fiber é destruído.
- Falhas de cleanup durante destruição automática podem não chegar ao chamador; usar `closeFiberScopes()` para observá-las. Callbacks de cleanup explícito não devem abrir novo trabalho scoped.
- `Environment::fromProcess()` ainda pode receber variáveis de CGI como `REDIRECT_HTTP_AUTHORIZATION` e `QUERY_STRING`; a documentação recomenda tratá-las como entrada não confiável.
- Uma instância descartável registrada em mais de um ID singleton pode receber `close()` por registro; implementações devem ser idempotentes.

## Arquivos alterados

- Implementação: `src/Container/Container.php`, `src/Container/ScopeManager.php`, `src/Module/VersionConstraint.php`.
- Regressões: `tests/Container/ContainerTest.php`, `tests/Lifecycle/KernelModuleProviderTest.php`.
- Documentação dos contratos e limites: `docs/CONTAINER.md`, `docs/LIFECYCLE.md`, `docs/CONFIGURATION.md`.
- Relatório desta missão: `docs/mission/GT-FRAMEWORK-001-FIX-002.md`.
