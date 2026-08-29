# DI Package {#di-package}

What does a service need before its constructor can run? In Switon, declare the dependencies
next to the properties that use them. The container fills those properties first.

**Key features:**

- Resolve a conventional interface and implementation pair without a registration file.
- Select different instances of one interface by property name.
- Supply configuration, shared services and deferred dependencies through `#[Autowired]`.

## Terms at a Glance {#terms}

| Term | What it means here |
| --- | --- |
| Service ID | The key used for lookup and caching, usually an interface name. |
| Definition | Instructions or an object registered under an ID. Convention can work without a definition. |
| Property override | An explicit value for a property on the consuming service. |
| Slot | A named service ID such as `StoreInterface#archive`. |
| `Factory` | Registers slots and directs the plain type to `#default`. |

## Installation {#installation}

Requires PHP 8.3+ and `ext-json`.

```bash
composer require switon/di
```

The examples assume a Switon application. The kernel loads `switon.yml` and registers the DI
provider. For a [standalone container](#standalone), register the provider yourself.

## Quick Start {#quick-start}

A report should stop at a configured row limit. Put the following classes in their matching files
under `app/Service`, with the namespace and imports each file needs.

```php
namespace App\Service;

use Switon\Core\Attribute\Autowired;

interface LimitsInterface
{
    public function rows(): int;
}

final class Limits implements LimitsInterface
{
    #[Autowired] protected int $rows = 100;

    public function rows(): int
    {
        return $this->rows;
    }
}

final class ReportPlan
{
    #[Autowired] protected LimitsInterface $limits;
    public readonly int $rowLimit;

    public function __construct()
    {
        $this->rowLimit = $this->limits->rows();
    }
}
```

With no configuration, an injected `ReportPlan` has `rowLimit` equal to `100`.
To change the limit for every consumer of `LimitsInterface`, add this to `switon.yml`.

```yaml
App\Service\LimitsInterface:
  rows: 250
```

On the next boot, `ReportPlan::__construct()` reads `250`. The container found `Limits` by name,
applied its configuration and injected it before calling the report constructor.

### How can I try this without the kernel? {#standalone}

After loading Composer's autoloader and the classes above, run this in a separate script.
The PHP binding supplies the same value as the YAML example.

```php
use App\Service\LimitsInterface;
use App\Service\ReportPlan;
use Switon\Di\Container;
use Switon\Di\ServiceProvider;

$container = new Container();
(new ServiceProvider())->register($container);
$container->set(LimitsInterface::class, ['rows' => 250]);

echo $container->get(ReportPlan::class)->rowLimit, PHP_EOL;
```

## Core Concepts {#core-concepts}

### Which interfaces need a binding? {#interface-first-autowiring}

For `App\Service\LimitsInterface`, DI looks for `App\Service\Limits`. A redundant string mapping
between those names is rejected by `set()`. A configuration array can still supply values such as
`rows`. For a different implementation, use an [explicit binding](#explicit-binding).

### What can a property request? {#autowired-values}

Use a typed property for a service, scalar or array. For example, `#[Autowired] protected int $rows = 100;`
provides a default that configuration can override. An array of service IDs needs
`#[Autowired(instances: true)]` to turn its entries into objects. See [property rules](autowired.md#value-forms).

Choose the dependency contract before adding configuration. A required `FooInterface` resolves
during injection. A nullable `?FooInterface` stays `null` without an explicit value, even when
the service exists. Use `FooInterface|Lazy` to [defer a required lookup](autowired.md#autowiring-rules).

### What stays shared when I make a fresh object? {#shared-versus-fresh}

`get()` caches by ID within one container. For an ordinary class, `make()` builds a new owner.
The binding selects the implementation. Only the arguments you pass to `make()` override
the class defaults for this call. This lets you swap implementations without importing
the shared service's settings. Injected dependencies still use shared lookups.

With the standalone container above, `get(ReportPlan::class)` and `make(ReportPlan::class)`
both see `250` through the shared dependency. Calling `make(LimitsInterface::class)` directly
gives a new `Limits` with its own default of `100`. Pass `['rows' => 250]` to `make()` when
the new object itself needs that override. See [object definitions](faq.md#choose-get-or-make).

For static analysis, pass a class or interface name to `get()` or `make()` when possible.
PHPStan infers `LimitsInterface` from `make(LimitsInterface::class)` and keeps both types
when choosing between two class names. A service alias or arbitrary string gives `mixed`.

### Can two properties of the same type receive different objects? {#named-slots}

Yes. With a factory binding, `StoreInterface $archive` can receive `StoreInterface#archive`
while `StoreInterface $primary` falls back to the default store.
The [two-store example](../README.md#quick-start) shows the class and configuration together.

### What if I cannot rename the property? {#alias-redirects}

Set the property to `'#archive'` in the consuming service's configuration. This overrides name
matching. If a job decides the name at runtime, use [`NamedLookupInterface::by()`](factory.md#runtime-lookup).

### Is a shared object local to a request? {#scope}

A container can outlive a request. Keep request data in an
[execution context](https://github.com/switon-php/core/blob/main/docs/README.md#context-state)
or pass it as an argument.

### How can I inspect the wiring? {#diagnostics}

In a Switon CLI app, compare a service's definition with the instances already resolved in
that command's container. Inspection does not construct the target or query another worker.

```bash
bash bin/console container:inspect --id 'App\Service\LimitsInterface'
bash bin/console container:definitions --filter 'App\Service'
bash bin/console container:instances --filter 'App\Service'
```

## Configuration {#configuration}

### Explicit Binding {#explicit-binding}

If the application supplies a different implementation, set `class` to its fully qualified name.
For example, given an application-defined `LargeReportLimits` implementing `LimitsInterface`,
replace the Quick Start binding in `switon.yml` with the following.

```yaml
App\Service\LimitsInterface:
  class: App\Service\LargeReportLimits
```

### Named Instances {#named-instances}

Use [`Factory`](factory.md#quick-start) when several roles must coexist. Give the plain type a
`default` slot if consumers need a fallback.

## Keep in Mind {#keep-in-mind}

- Plain `new` skips injection. Injecting an existing object cannot replay its constructor.
- Register overrides before the first `get()`. Replacing a service later leaves existing references intact.
- A lazy proxy delays lookup until use. See [when it resolves](autowired.md#value-forms).

## Next {#next}

- [Autowired](autowired.md#autowired) explains overrides, arrays and deferred lookup.
- [Factory](factory.md#factory) covers slot names, aliases and runtime selection.
- [FAQ](faq.md#di-faq) diagnoses missing or unexpected services.
- [Design rationale](design.md#design-rationale) explains how names and lifetimes affect callers.
- [Kernel](https://github.com/switon-php/kernel/blob/main/docs/README.md) handles configuration and provider startup.
- [Binding](https://github.com/switon-php/binding/blob/main/docs/README.md) supplies arguments from HTTP and CLI input.
- [Invoker](https://github.com/switon-php/invoker/blob/main/docs/README.md) adds guards and interceptors around method calls.
