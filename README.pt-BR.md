# GouveaTech Core

O núcleo modular de aplicações do GouveaTech PHP Framework. O GT Core oferece injeção de dependências, configuração, service providers, gerenciamento de módulos e orquestração do ciclo de vida.

> **Estado da versão:** a série source-available `0.2.x` está disponível pelo Packagist. O release `0.1.0` permanece sob seus termos MIT originais.

## Requisitos

- PHP 8.1 a 8.5.
- Composer 2.
- `psr/container` 2.x, a única dependência de runtime.

O pacote mantém compatibilidade com PHP 8.1 para implantações existentes. O PHP 8.1 não recebe mais correções de segurança upstream. Para novas aplicações em produção, use PHP 8.5 ou outra versão com suporte vigente, depois de confirmar que a versão escolhida do GT Core é compatível. A matriz atual de CI valida até PHP 8.5.

## Instalação

Depois da publicação do pacote no Packagist:

```sh
composer require gouveatech/core:^0.2
```

## Inicialização

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Lifecycle\WorkUnitType;

$container = new Container();
$container->bind(ReportFormatter::class);

$application = new Application(
    new ConfigRepository(['app' => ['name' => 'reports']]),
    $container,
);
$application->boot();

$application->run(WorkUnitType::CLI_COMMAND, static function () use ($application): void {
    $formatter = $application->container()->get(ReportFormatter::class);
    // Use o formatador durante este comando.
});

$application->shutdown();
```

Aplicações registram módulos e providers antes de `boot()`. Primeiro os providers registram todos os serviços; depois o kernel executa os métodos `boot()`. Durante a aplicação ativa, o container e a configuração ficam congelados.

## Injeção de dependências

O container implementa PSR-11. A aplicação precisa registrar explicitamente cada entrada. Assim, um nome de classe recebido de HTTP, CLI ou outra origem externa não é instanciado só porque a classe existe.

```php
$container->bind(PaymentGateway::class, HttpPaymentGateway::class, Lifetime::SINGLETON);
$container->factory(Clock::class, static fn (): Clock => new SystemClock(), Lifetime::SINGLETON);
$container->instance('app.locale', 'pt_BR');
$container->alias('payments', PaymentGateway::class);
$container->autowire(InvoiceService::class);
```

Dependências de classe no construtor podem ser resolvidas recursivamente. Parâmetros escalares e outros tipos nativos devem ser informados pelo nome ou ter um valor padrão no PHP. Consulte [Container](docs/CONTAINER.md).

## Módulos e providers

O host registra objetos de módulo explicitamente. Cada módulo declara metadados, dependências, configuração e instâncias de providers. O GT Core valida versões, dependências ausentes e ciclos antes da inicialização. O Composer continua responsável pela instalação dos pacotes; o Core não procura classes arbitrárias nem baixa código em runtime.

Consulte [Modules](docs/MODULES.md) e [Lifecycle](docs/LIFECYCLE.md).

## Unidades de trabalho

Use `Application::run()` para cada requisição, comando, job ou outra unidade de trabalho. Serviços scoped são mantidos apenas durante essa chamada e limpos em `finally`. Cada Fiber possui sua própria pilha e não herda serviços scoped da Fiber que a criou. Passe o contexto necessário explicitamente. Escopo de execução não autentica usuários nem isola dados de tenants.

## Demonstração independente

O [consumidor de integração](examples/integration/) instala o Core por um caminho Composer local e instala Validator, Money, Multitenant e QR Code pelas versões exatas registradas no Packagist. Cada biblioteca é integrada por um provider explícito, e a demonstração roda pela CLI:

```sh
cd examples/integration
composer install
php bin/demo.php
```

A demonstração usa valores sintéticos e não exige banco de dados nem interface web.

## Qualidade e segurança

```sh
composer install
composer validate --strict
composer lint
composer test
composer analyse
composer audit
```

Ações do GitHub executam as verificações em Linux e Windows com PHP 8.1 a 8.5, além da integração independente.

Leia [Security Policy](SECURITY.md) e [Threat Model](docs/THREAT-MODEL.md). O GT Core é uma fundação; sozinho, não garante a segurança completa de uma aplicação.

## Licença

O release `0.2.0` é source-available sob a licença MIT, a Commons Clause 1.0 e o adendo GouveaTech de integração comercial e atribuição 1.0. Permite uso, estudo, modificação, redistribuição gratuita e integração em software comercial e SaaS pago com funcionalidade independente substancial, inclusive quando o Core contribui substancialmente para o valor do produto. Continua restrita a venda ou hospedagem do próprio Core ou de pacote renomeado ou alterado superficialmente que seja essencialmente equivalente. Preserve os avisos originais e identifique corretamente a autoria. O release `v0.1.0` publicado continua sob os termos MIT originais. Esta não é uma licença Open Source aprovada pela OSI. Consulte [LICENSE](LICENSE).
