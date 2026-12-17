# GT-FRAMEWORK-001-RELEASE: publicação do GouveaTech Core v0.1.0

- **Situação:** concluída.
- **Data:** 17/12/2026.
- **Pacote:** [`gouveatech/core`](https://packagist.org/packages/gouveatech/core).

## Integridade e identificação da versão

- SHA do código homologado na reauditoria: `5983a3507660629d498e2e9d2257d192d4fd7aed`.
- Commit documental que preparou a versão: `e03116a64232126ba6fedffca6709a9e9142c47c`.
- A tag anotada `v0.1.0` aponta para o commit documental `e03116a64232126ba6fedffca6709a9e9142c47c`.
- SHA do objeto anotado da tag: `d94fa6a274d8a0d88be464f67d2caae71d180a80`.
- A comparação de `src/`, testes, dependências, configurações e workflows entre o commit da tag e o SHA homologado não encontrou diferenças.
- README e CHANGELOG foram as únicas alterações no commit documental. O relatório foi publicado posteriormente em commit separado, sem mover a tag.

## Homologação e auditorias

| Verificação | Resultado |
|---|---|
| `composer check` (PHP 8.5.13, Windows) | aprovado; 75 arquivos PHP lintados, 51 testes, 1.635 assertions e PHPStan sem erros |
| `composer validate --strict` | metadados válidos |
| `composer audit --locked` | nenhuma vulnerabilidade reportada |
| Demo de integração do repositório | aprovada com Validator, Money, Multitenant e QR Code |
| GouveaTech Code Audit (`scan --changed`) | 2 arquivos, 0 achados |
| Auditoria de autoria/metadados do commit documental | 1 commit, 0 achados; autor e committer Angelo Gouvea |
| CI de `main` | [run 50076573048](https://github.com/gouveatech/core/actions/runs/50076573048), tentativa final 6: 11/11 jobs aprovados |
| CI da tag | [run 50081957581](https://github.com/gouveatech/core/actions/runs/50081957581): 11/11 jobs aprovados |

As cinco primeiras tentativas da CI de `main` pararam no provisionamento de PHP 8.5 para Windows, antes das verificações do pacote. A tentativa 6 concluiu todos os jobs com sucesso; a execução da tag também passou integralmente.

## GitHub Release

A tag `v0.1.0` foi publicada sem sobrescrever tag existente. A [GitHub Release v0.1.0](https://github.com/gouveatech/core/releases/tag/v0.1.0) está publicada como versão estável, com `draft=false` e `prerelease=false`. As notas estão em inglês e descrevem somente funcionalidades entregues.

## Packagist

- Página pública: https://packagist.org/packages/gouveatech/core.
- A atualização automática GitHub–Packagist está ativa; a página informa que o pacote é autoatualizado e não exibe aviso de sincronização pendente.
- O Packagist reconheceu `v0.1.0` pela tag publicada.
- `source` e `dist` apontam para `https://github.com/gouveatech/core.git` e para o ZIP público do GitHub, ambos na referência `e03116a64232126ba6fedffca6709a9e9142c47c`.
- Metadados confirmados: tipo `library`, licença MIT, requisito PHP `>=8.1 <8.6`, dependência de execução `psr/container:^2.0` e autoload PSR-4 `GouveaTech\Core\` → `src/`.
- Homepage, source, issues e security links apontam para os destinos definidos no pacote.

## Instalação e integração pública independente

Em `C:\Users\User\AppData\Local\Temp\gouveatech-core-consumer-GT-FRAMEWORK-001-RELEASE`, fora do repositório de desenvolvimento, foi executado:

```sh
composer require gouveatech/core:0.1.0
```

O Composer baixou o pacote `v0.1.0` pelo Packagist usando o ZIP do GitHub. O lock confirma a referência `e03116a64232126ba6fedffca6709a9e9142c47c` e `psr/container` `2.0.2`. O consumidor não tinha `repositories`, dependências de desenvolvimento nem symlinks; o `COMPOSER_HOME` e o cache estavam isolados na pasta temporária.

No mesmo consumidor foram instaladas as versões públicas `0.1.0` de Validator, Money, Multitenant e QR Code. O harness utilizou o Core publicado para inicializar um módulo e provider, carregar configuração, resolver dependências aninhadas, registrar uma factory, executar dois escopos de trabalho, conferir a recriação de serviço scoped, executar limpeza e shutdown. Os quatro serviços das bibliotecas públicas foram resolvidos pela factory do provider. **As 16 verificações passaram.**

`composer show --locked --no-dev --tree` confirmou as versões e requisitos; `composer audit` não reportou vulnerabilidades. O Composer local exibiu um aviso de que sua versão está desatualizada, mas a resolução, o download, o autoload e a auditoria foram concluídos.

## Limitações conhecidas e melhorias futuras

As limitações não bloqueantes aceitas na reauditoria permanecem documentadas no README e nos contratos. Em especial, escopos não substituem autenticação, autorização ou isolamento de tenant; fábricas singleton podem contornar a proteção de dependência cativa por acesso direto ao escopo; valores de CGI expostos pelo SAPI precisam ser tratados como entrada não confiável; e o Core não cancela Fibers nem oferece scheduler. Objetos descartáveis registrados sob múltiplos IDs devem tolerar chamadas repetidas a `close()`.

Não foram implementadas nesta versão as três melhorias SemVer registradas como trabalho futuro:

1. Rejeitar ou tratar explicitamente versões fora do padrão SemVer no matching direto.
2. Validar estritamente o final da versão de módulo.
3. Aceitar metadados `+build` no limite inferior de uma restrição.

## Situação final

`gouveatech/core` `v0.1.0` está publicado no GitHub e Packagist, com atualização automática confirmada. A instalação independente da versão pública e a integração foram aprovadas. A tag permanece apontada para o commit documental homologado; o relatório foi acrescentado depois sem alterar a tag nem o código aprovado.
