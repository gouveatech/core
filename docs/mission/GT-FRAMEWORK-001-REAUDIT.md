# GT-FRAMEWORK-001-REAUDIT: reauditoria independente do GT Core

- Auditor: Claudinho. Correções auditadas: Capivara (GT-FRAMEWORK-001-FIX)
- Data: 17/12/2026
- SHA auditado: `96219621cc39fcc6ce60cc981fb0e2769c313f76` (`9b8b095` só acrescenta o relatório)
- Base de comparação: `bb83c6498c563f52f712755a27cec713d78404a5`

## Parecer: REPROVADO

Há 3 bloqueadores (BL1, BL2 e BL3). B2 e N8 não estão resolvidos; BL2 é uma regressão introduzida pela correção de B1.
**Não publicar a `v0.1.0`** neste estado e **nenhum SHA é recomendado para release**.
As três correções são pequenas e foram validadas em cópia temporária. O código do repositório não foi alterado.

## Matriz

| ID | Situação | Evidência independente |
|---|---|---|
| B1 captive dependency | **Resolvido** | `CaptiveDependencyException` em: autowiring direto e transitivo (inclusive com o scoped já em cache), fábrica com alias, escopo aberto dentro da fábrica e Fiber. Limite em "Riscos residuais", item 1. |
| B2 limpeza de escopos | **Não resolvido** | Exceção, `closeFiberScopes()` (aninhado, com falha de limpeza e retomada) corretos. Fiber descartada: BL1 e BL2. |
| N1 defaults opcionais | Resolvido | Interface, abstrata, enum e union usam o default; binding explícito prevalece; falha de fábrica não vira default. |
| N2 ciclos e concorrência | Resolvido | Ciclo de singletons (principal e Fiber, repetido) dá `CircularDependencyException`; concorrência entre Fibers dá `ConcurrentResolutionException` e a resolução termina depois. Ver BL2 para Fiber abandonada. |
| N3 PSR-11 | Resolvido | `NotFound` interno encapsulado, inclusive por alias; ID ausente no topo continua `NotFoundException`. |
| N4 ordem de providers | Resolvido | Ordem correta com módulo intermediário sem providers; shutdown reverso; dependência contrária à ordem dos módulos falha como ciclo. |
| N5 descarte na substituição | Resolvido | `replace(instance)` fecha uma vez, mesmo com `close()` repetido. |
| N6 variáveis numéricas | Resolvido | Processo real com `env 123=sintetico`: ignorada, sem erro. |
| N7 isolamento HTTP | Resolvido (achado original) | `php-cgi` real: `HTTP_*`, `CONTENT_TYPE` e `CONTENT_LENGTH` ausentes. Ver "Riscos residuais", item 2. |
| N8 prereleases | **Não resolvido** | BL3. |

## Bloqueadores

### BL1. Fiber descartada dentro de `run()` não é limpa quando a referência é solta (ALTA)

- **Local:** `src/Container/ScopeManager.php`, `run()`: `$fiber = Fiber::getCurrent();`.
- **Causa:** a variável local fica no quadro suspenso e a Fiber passa a referenciar a si mesma. `unset()` não a destrói;
  o `finally` só roda na próxima coleta de ciclos (automática quando o buffer de raízes enche, 10.000 por padrão, ou manual).
- **Efeito medido:** 200 Fibers abandonadas, 0 limpezas, 200 escopos ativos, igual no PHP 8.1 a 8.5. Até a coleta,
  transações, locks e conexões ficam abertos e `Application::shutdown()` é recusado.
- **Por que os testes passam:** `testDiscardedSuspendedFiberRunsFinallyAndDoesNotBlockShutdown` chama
  `gc_collect_cycles()` logo após o `unset`.
- **Correção validada:** não guardar a Fiber em variável de `run()`; mover a verificação para um método:

```php
if ($this->isCancelled()) { throw new ScopeManagerException(/* ... */); }

private function isCancelled(): bool
{
    $fiber = Fiber::getCurrent();
    return $fiber !== null && isset($this->cancelledFibers[$fiber]);
}
```

  Teste de regressão: repetir o cenário **sem** `gc_collect_cycles()`.

### BL2. Fiber suspensa durante a construção de um singleton nunca é liberada (ALTA, regressão)

- **Local:** `src/Container/Container.php`, `$creatingSingletons` passou a guardar a própria Fiber (antes, `true`).
- **Causa:** o container mantém referência forte à Fiber. Mesmo com a coleta de ciclos, ela continua viva.
- **Efeito medido:** depois de `unset()` e `gc_collect_cycles()`, todo `get()` do singleton lança
  `ConcurrentResolutionException` para sempre; dentro de `run()`, o escopo fica ativo, a limpeza não roda e
  `close()` falha. Na base `bb83c64` o singleton voltava a ser resolvido. É o caso de um timeout numa fábrica que
  faz I/O assíncrono.
- `closeFiberScopes()` libera o escopo, mas não o singleton, e exige uma referência que o dono pode já ter soltado.
- **Correção validada:** guardar `spl_object_id($fiber)` (0 para a execução principal) e comparar por esse valor;
  ajustar o PHPDoc para `array<string, int>`. Enquanto o dono mantiver a Fiber cancelada, o singleton continua
  reservado; documentar.

### BL3. Caret e til ainda aceitam prereleases da próxima versão (MÉDIA)

- **Local:** `src/Module/VersionConstraint.php`, limite superior `X.Y.Z-dev`.
- **Causa:** `version_compare()` coloca rótulos que não conhece **abaixo** de `dev`.
- **Efeito:** `^1.0.0` aceita `2.0.0-next`, `-canary`, `-nightly`, `-snapshot`, `-experimental`, `-milestone.1`, `-m1`,
  `-final`, `-x` e `-DEV`; o mesmo em `^0.1.0`, `^0.0.3` e `~1.2.3`. São versões que `ModuleMetadata` aceita, e
  `docs/MODULES.md` promete excluí-las.
- **Correção validada:** em `^` e `~`, comparar só a parte numérica:
  `version_compare(explode('-', $version, 2)[0], <limite X.Y.Z>) < 0`. Prereleases dentro da faixa não mudam.

### Reprodução mínima (BL1, BL2, BL3)

Salvar como `repro.php` e rodar `php repro.php <raiz do core com vendor>`.

```php
<?php
require $argv[1] . '/vendor/autoload.php';

use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Lifecycle\WorkUnitType as T;
use GouveaTech\Core\Module\VersionConstraint as V;

$c = new Container();
$log = new ArrayObject();
for ($i = 0; $i < 200; $i++) {
    $f = new Fiber(fn () => $c->runInScope(T::JOB, function ($s) use ($log) {
        $s->defer(function () use ($log) { $log[] = 1; });
        Fiber::suspend();
    }));
    $f->start();
    unset($f);
}
echo 'BL1 limpezas=', count($log), ' escopos ativos=', $c->activeScopeCount(), " (esperado 200 e 0)\n";

$c = new Container();
$c->factory('pool', function () {
    if (Fiber::getCurrent() !== null) { Fiber::suspend(); }
    return new stdClass();
}, Lifetime::SINGLETON);
$f = new Fiber(fn () => $c->get('pool'));
$f->start();
unset($f);
gc_collect_cycles();
try { $c->get('pool'); echo "BL2 get(pool)=ok\n"; }
catch (Throwable $e) { echo 'BL2 get(pool)=', $e::class, " (esperado: ok)\n"; }

foreach (['2.0.0-next' => '^1.0.0', '2.0.0-canary' => '^1.0.0', '0.2.0-nightly' => '^0.1.0', '1.3.0-snapshot' => '~1.2.3'] as $version => $constraint) {
    echo "BL3 matches($version, $constraint)=", V::matches($version, $constraint) ? 'true' : 'false', " (esperado false)\n";
}
```

| Execução (PHP 8.1.25 e 8.5.5) | `9621962` | Cópia com as correções |
|---|---|---|
| BL1 | 0 limpezas, 200 ativos | 200 limpezas, 0 ativos |
| BL2 | `ConcurrentResolutionException` | ok |
| BL3 | `true` nos quatro casos | `false` nos quatro casos |

Na cópia corrigida, os 49 testes (182 asserções) passaram no PHP 8.5 e o PHPStan não apontou erros.

## Riscos residuais (não bloqueiam)

Classificação pedida: **A** defeito, **B** limite arquitetural aceitável, **C** corrigir antes da release (os três BL).

1. **B.** Uma fábrica singleton que lê `currentScope()->get(...)` direto contorna a guarda de B1 e retém o objeto do
   job anterior (reproduzido). Recomendo uma frase em `docs/CONTAINER.md`. O mesmo vale para referências que o host
   guarda, Fibers criadas pela fábrica e singletons que guardam o container e fazem cache tardio.
2. **A, baixo.** Em CGI, `REDIRECT_HTTP_AUTHORIZATION` (valor do cliente) e `QUERY_STRING` entram no `Environment`
   (testado com `php-cgi` e variáveis simuladas; não testado em Apache ou FPM). O cliente não consegue criar nomes
   como `APP_ENV`, mas `docs/CONFIGURATION.md` diz que dados da requisição ficam fora. Recomendo ignorar
   `REDIRECT_HTTP_*` e ajustar a frase.
3. **A, baixo.** Numa limpeza chamada por `closeFiberScopes()`, abrir um escopo novo e resolver um scoped lança
   `ScopeManagerException`; numa limpeza normal funciona.
4. **B.** Falhas de limpeza de uma Fiber destruída pelo PHP são silenciosas. Documentar e preferir `closeFiberScopes()`.
5. **B.** O mesmo objeto registrado em duas entradas singleton recebe `close()` duas vezes (já era assim na base).
   Documentar que `close()` deve ser idempotente.

## Verificações

| Verificação | Resultado |
|---|---|
| `composer check` (PHP 8.5.13, Windows) | lint 75 arquivos, 49 testes, 182 asserções, PHPStan sem erros |
| `composer validate --strict` | válido |
| `composer audit --locked` | nenhum aviso |
| Matriz local PHP 8.1.25, 8.2.30, 8.3.30, 8.4.20, 8.5.5 | lint, 49 testes e PHPStan sem erros em todas |
| Demo de integração com o `src` auditado | validator, money, multitenant, qrcode e configuração corretos |
| Dependências de runtime | apenas `psr/container` |
| Workflow de CI | 10 jobs (Ubuntu e Windows, PHP 8.1 a 8.5) e demo; `permissions: contents: read`; ações por tag, não por SHA |
| GitHub Actions | runs `49939866943` (`9621962`) e `49940518884` (`9b8b095`): 11 jobs `success` |
| Relato privado de vulnerabilidades | habilitado (API do GitHub) |
| Publicação | nenhuma tag ou release; Packagist 404 |
| GouveaTech Code Audit (`scan`) | 98 arquivos, 0 achados |
| Autoria (`git-meta --range HEAD`) | 8 commits, 0 achados |

## Limitações

- Local só em Windows; Linux depende da CI.
- Sem teste em Apache ou FPM, sem fuzzing e sem teste de carga.

## Próximo passo

Capivara corrige BL1, BL2 e BL3, com testes de regressão que não dependam de coleta manual. A nova verificação pode se
limitar a esses três itens. Aprovados, o Core fica apto à `v0.1.0` no SHA das correções.
