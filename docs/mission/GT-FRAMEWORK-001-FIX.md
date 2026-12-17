# GT-FRAMEWORK-001-FIX — correções do GT Core

- Data: 16/12/2026
- Repositório: `gouveatech/core`
- Base auditada: `bb83c6498c563f52f712755a27cec713d78404a5`
- Commit das correções: `96219621cc39fcc6ce60cc981fb0e2769c313f76`
- Situação: correções publicadas; aguardando reauditoria direcionada do Claudinho antes de preparar a `v0.1.0`.

## Achados e resolução

| ID | Situação | Causa e correção |
|---|---|---|
| B1 | Corrigido | Um singleton podia receber um serviço scoped durante sua construção e reter o contexto entre jobs. O container agora lança `CaptiveDependencyException` quando a resolução scoped ocorre no mesmo Fiber em que um singleton está sendo construído. A guarda cobre autowiring, transients, aliases, factories e resoluções aninhadas; a falha não armazena o singleton. |
| B2 | Corrigido | `ScopeManager::run()` limpava o escopo depois do bloco que capturava a falha, sem `finally`. O fechamento e a remoção do escopo agora ficam em `finally`. A API `Container::closeFiberScopes()` permite liberar escopos de Fiber suspenso ainda referenciado, incluindo escopos aninhados e falhas de descarte. |
| N1 | Corrigido | Parâmetros opcionais sem binding falhavam para interface, classe abstrata e enum. A resolução usa o default quando o tipo não pode ser construído; valores escalares continuam usando seus defaults. Binding explícito continua prevalecendo e falha interna de factory não é ocultada. |
| N2 | Corrigido | A marca de singleton em construção era consultada antes da pilha de resolução e mascarava ciclos como concorrência entre Fibers. A detecção de ciclo agora ocorre primeiro; um Fiber concorrente continua recebendo `ConcurrentResolutionException`. |
| N3 | Corrigido | Uma factory registrada podia propagar `NotFoundExceptionInterface` de uma dependência ausente, apesar de `has()` retornar `true` para seu ID. A falha interna agora é encapsulada em `ContainerException`; `has()` permanece sem executar factories. |
| N4 | Corrigido | A ordenação de providers não incorporava as dependências entre módulos, especialmente através de módulo intermediário sem providers. O Kernel propaga as dependências de providers transitivamente e o registro ordena os boots antes dos providers dependentes. |
| N5 | Corrigido | `replace(Definition::instance())` não colocava a instância no conjunto de singletons descartáveis. A instância substituta agora é fechada uma vez quando o container encerra. |
| N6 | Corrigido | `getenv()` pode expor chave numérica; ela era passada a uma expressão regular que exige string. A leitura agora valida o tipo e o formato do nome antes de aceitar a entrada. |
| N7 | Corrigido | Valores `HTTP_*` presentes no processo ou em `$_ENV`, além de variáveis SAPI em `$_SERVER`, podiam misturar cabeçalhos do cliente com configuração. `fromProcess()` agora ignora `$_SERVER`, nomes `HTTP_*`, `CONTENT_TYPE` e `CONTENT_LENGTH`. |
| N8 | Corrigido | O limite superior estável de caret/tilde aceitava prerelease da próxima versão principal/secundária. Os limites agora terminam em `-dev`, excluindo tais prereleases. |

## Limites documentados

- A guarda B1 atua no Fiber que está construindo o singleton. O container não consegue inferir que um Fiber criado por uma factory pertence à execução de outro Fiber, inspecionar objetos fornecidos externamente ou controlar referências que o código host mantém ou transfere entre Fibers. Esses usos continuam sob responsabilidade da aplicação; não devem transferir serviços scoped para singletons.
- `closeFiberScopes()` fecha os recursos, mas não termina o Fiber nativo. O proprietário deve tratá-lo como cancelado e não retomar trabalho que dependa do escopo antigo. Se retomado, uma nova resolução scoped falha por ausência de escopo.

## Testes e reproduções

- `composer check` em Windows com PHP 8.5.13: 75 arquivos PHP passaram no lint; 49 testes e 182 assertions passaram; PHPStan no nível máximo configurado sem erros.
- `composer validate --strict`: válido.
- `composer audit --locked`: nenhum aviso de vulnerabilidade. A execução local alertou que a versão instalada do Composer está desatualizada; o audit da CI também passou. Nenhuma atualização de ferramenta ou dependência foi feita nesta missão.
- Probe independente `GT-FRAMEWORK-001-AUDIT-probe.php`: P1 falhou explicitamente com `CaptiveDependencyException`; P2 limpou o escopo e permitiu shutdown; P3 reportou ciclo circular; P4 encapsulou NotFound; P5 resolveu os defaults; P6 ordenou `base.log`, `base.main`, `billing.p`; P7 descartou uma vez; P8 não expôs o cabeçalho ao Environment; P9 rejeitou `2.0.0-beta`. Controles C1–C4 passaram.
- Regressões novas cobrem captura direta e transitiva, alias/factory, worker persistente, Fibers intercaladas, ciclo direto/indireto, concorrência, defaults opcionais, PSR-11, substituição de instância, providers através de módulo sem providers e descarte de escopos/Fibers.
- Reprodução HTTP local isolada: uma requisição sintética enviou `X-GT-Core-Probe: synthetic-client-header`; o fixture observou o cabeçalho em `$_SERVER`, enquanto `Environment::fromProcess()` retornou `null`. Nenhuma produção foi acessada.
- Demo independente de integração: `validator=passes`, `money_brl=39.80`, `tenant=synthetic-tenant`, `qrcode=<svg` e configuração CLI carregada.
- GouveaTech Code Audit: 16 arquivos da correção, zero achados. Auditoria de autoria do commit de correções: 1 commit, zero achados; autor e committer Angelo Gouvea.

## CI e publicação

- GitHub Actions [run 49939866943](https://github.com/gouveatech/core/actions/runs/49939866943): `success` para os dez jobs da matriz (`ubuntu-latest` e `windows-latest`, PHP 8.1, 8.2, 8.3, 8.4 e 8.5) e para a demo de integração do pacote publicado.
- Commit das correções: `96219621cc39fcc6ce60cc981fb0e2769c313f76`, publicado em `main`; após push, `HEAD` e `origin/main` coincidiram.
- Nenhum outro repositório ou biblioteca homologada foi alterado. Não foi criada tag/release nem houve cadastro no Packagist.
- SHA candidato à release: `96219621cc39fcc6ce60cc981fb0e2769c313f76`, sujeito à reauditoria direcionada. A missão não publica a `v0.1.0`.
