# GT-FRAMEWORK-001-REAUDIT-002: revalidação de BL1, BL2 e BL3

- Auditor: Claudinho. Correções auditadas: Capivara (GT-FRAMEWORK-001-FIX-002)
- Data: 17/12/2026
- Commits inspecionados: `5983a3507660629d498e2e9d2257d192d4fd7aed` (código, testes e documentação) e
  `2353abfc86f968b77d6347264d4a705e4565ac6f` (só o relatório), ambos presentes em `main`
- Comparação: `248193a9ab4fba44515ed0ff4a0ce53e35566f11`

## Parecer: APROVADO

Nenhum bloqueador material remanescente. **Commit candidato à release `v0.1.0`:**
`5983a3507660629d498e2e9d2257d192d4fd7aed`.

## Resultado por bloqueador

| ID | Situação | Provas próprias (PHP 8.1.25, 8.2.30, 8.3.30, 8.4.20 e 8.5.5) |
|---|---|---|
| BL1 | **Resolvido** | 122/122 em cada versão |
| BL2 | **Resolvido** | 50/50 em cada versão |
| BL3 | **Resolvido** | 46/46 verificações, que cobrem 175.824 combinações de versão e restrição |

Contra o código anterior (`248193a`) as mesmas provas falham, portanto distinguem o defeito.

### BL1: destruição de Fibers

Com `gc_disable()`:

- Suspensão em sete pontos (operação, fábricas singleton, transient, scoped e via alias, construtor autowired e
  `runInScope` aninhado), nas profundidades 1, 3 e 6: a Fiber é destruída no `unset`, não sobra escopo ativo, as
  limpezas vão do interno ao externo, cada recurso é fechado uma vez e o container fecha.
- 5.000 Fibers abandonadas: 5.000 recursos, um `close()` cada; `fiberIds`, `fiberResolutionStacks`, `fiberStacks` e
  `cancelledFibers` ficam vazios.
- Fiber ainda referenciada permanece aberta e retoma com o mesmo objeto scoped.
- `closeFiberScopes()` fecha na hora, sem segundo `close()` ao descartar ou retomar; a retomada recusa scoped e
  novo escopo.
- Com o coletor religado, um ciclo criado pelo próprio host é limpo na coleta seguinte (limite esperado).

### BL2: singleton em construção

- Abandono na fábrica e no construtor de um singleton dependente, dentro e fora de `run()`: as reservas são
  liberadas, nada incompleto é armazenado e a resolução seguinte devolve o objeto completo, sem reiniciar.
- Com referência externa ativa a reserva se mantém, a concorrência é recusada e a retomada entrega a mesma instância.
- IDs: execução principal sempre 0; 1.000 Fibers receberam 1 a 1.000, apesar de o `spl_object_id()` ter sido
  reutilizado pelo PHP no mesmo cenário.
- Ciclos de dependência, captive dependency (inclusive depois de suspender e retomar) e isolamento entre Fibers e
  containers sem regressão.

### BL3: caret e til

- Oráculo próprio para o teto, com mais de 300 sufixos (conhecidos e aleatórios), `+build`, faixas `0.x` e limites
  inferiores com prerelease: nenhuma versão com núcleo igual ou acima do teto é aceita.
- A única diferença de comportamento para `248193a`, nessas combinações SemVer, são recusas na fronteira superior.
  `>=`, `<=`, `>`, `<`, `=` e `*` não mudaram.

## Regressões diretas

| Verificação | Resultado |
|---|---|
| `composer check` (PHP 8.5.13, Windows) | metadados válidos, lint 75 arquivos, 51 testes, 1.635 asserções, PHPStan sem erros |
| PHPUnit e PHPStan no PHP 8.1 a 8.5 | 51 testes e PHPStan sem erros em todas |
| Testes novos contra o `src` antigo | 4 falham (1 erro e 3 falhas), como esperado |
| `gc_collect_cycles()` na suíte | nenhuma chamada |
| `composer audit --locked` | nenhum aviso |
| Demo de integração com o `src` auditado | correta |
| GitHub Actions | `50065891941` e `50066617737`: 11 jobs `success` cada |
| Code Audit / autoria | 100 arquivos, 0 achados / 11 commits, 0 achados |
| Publicação | nenhuma tag; Packagist 404 |

Os diffs de `Container.php`, `ScopeManager.php` e `VersionConstraint.php` são restritos aos três itens, sem mudança de
assinatura pública, e a documentação nova corresponde ao comportamento observado.

## Reprodução independente resumida

`php repro.php <raiz do core com vendor>`:

```php
<?php
require $argv[1] . '/vendor/autoload.php';

use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Lifecycle\WorkUnitType as T;
use GouveaTech\Core\Module\VersionConstraint as V;

gc_disable();
$c = new Container();
$c->factory('pool', function () {
    if (Fiber::getCurrent() !== null) { Fiber::suspend(); }
    return new stdClass();
}, Lifetime::SINGLETON);
$log = new ArrayObject();
for ($i = 0; $i < 200; $i++) {
    $f = new Fiber(fn () => $c->runInScope(T::JOB, function ($s) use ($c, $log) {
        $s->defer(function () use ($log) { $log[] = 1; });
        $c->get('pool');
    }));
    $f->start();
    unset($f);
}
echo 'BL1 limpezas=', count($log), ' ativos=', $c->activeScopeCount(), "\n";
echo 'BL2 get(pool)=', $c->get('pool') instanceof stdClass ? 'ok' : 'falha', "\n";
foreach (['2.0.0-qualquer' => '^1.0.0', '0.2.0-zzz' => '^0.1.0', '0.0.4-next' => '^0.0.3', '1.3.0-m1+b' => '~1.2.3'] as $v => $r) {
    echo "BL3 matches($v, $r)=", V::matches($v, $r) ? 'true' : 'false', "\n";
}
```

Saída em `5983a35`: `limpezas=200 ativos=0`, `get(pool)=ok` e `false` nos quatro casos.

## Riscos residuais

Os limites documentados no FIX-002 foram avaliados e **não bloqueiam**: fábrica singleton que lê `currentScope()`
direto, reserva mantida enquanto houver referência à Fiber suspensa, falhas de limpeza silenciosas na destruição
automática, variáveis de CGI no `Environment` e `close()` repetido para o mesmo objeto em duas entradas.

## Melhorias futuras (não bloqueiam)

1. **Mudança introduzida por esta correção, fora do SemVer:** chamado direto, `VersionConstraint::matches()` agora
   aceita `2.0.0rc1`, `2.0.0beta`, `2.0.0_beta` e `2.0.0.alpha` em `^1.0.0` (antes recusava). O registro de módulos
   não é afetado, porque `ModuleMetadata` recusa essas formas, e o contrato documentado é de versões semânticas.
   Sugestão: extrair o núcleo com `preg_match('/^\d+\.\d+\.\d+/')` ou recusar entrada inválida.
2. Já existia: `ModuleMetadata` aceita quebra de linha no fim da versão (`"2.0.0\n"`), que passa em `^1.0.0`. Usar `\z`
   em vez de `$` na expressão.
3. Já existia: `+build` no próprio limite inferior é recusado (`1.0.0+build` em `^1.0.0`), ao contrário do SemVer.
   `ModuleMetadata` não aceita `+build`.

## Observação para a preparação da release

`README.md` e `CHANGELOG.md` ainda dizem que a `0.1.0` aguarda revisão independente. Um commit só de documentação
pode atualizá-los antes da tag; o `src/` deve permanecer idêntico ao de `5983a35`. Esta missão não cria tag nem
release.

## Limitações

Local só em Windows (Linux pela CI). Sem teste em Apache ou FPM, sem teste de carga e sem fuzzing fora das versões.
