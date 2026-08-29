# `#[Autowired]` {#autowired}

Which value reaches a property when several sources could supply it? Start with its type,
then check overrides on the owner.

## Quick Start {#quick-start}

In a Switon app, let the container construct this service.

```php
namespace App\Service;

use Switon\Core\Attribute\Autowired;
use Switon\Core\ClockInterface;
use Switon\Core\Lazy;

final class ExportOptions
{
    #[Autowired] public int $batch = 100;
    #[Autowired] public array $columns = ['id' => true, 'email' => true];
    #[Autowired] public ClockInterface|Lazy $clock;
}
```

Add this to `switon.yml`.

```yaml
App\Service\ExportOptions:
  batch: 250
  columns:
    email: null
    name: true
```

The injected object has `batch` set to `250` and `columns` equal to
`['id' => true, 'name' => true]`. Calling `$options->clock->time()` resolves the clock.
Before that call, the property can still hold a proxy. Passing it directly to a parameter
typed as `ClockInterface` can fail. Use a required `ClockInterface` property when another
service needs the object itself.

## Core Concepts {#core-concepts}

### When can the constructor read a property? {#injection-timing}

The container allocates the object, fills its marked properties, then invokes its constructor.
A constructor assignment to the same property can overwrite the injected value. Calling
`InjectorInterface::inject()` on an existing object only fills properties.

### Which object wins? {#autowiring-rules}

Choose the declaration by what an absent configuration should mean.

| Marked property | Without an explicit value |
| --- | --- |
| `FooInterface $foo` | Resolve during injection. A missing service fails immediately. |
| `?FooInterface $foo` | Assign `null`, even if a default service or matching slot exists. |
| `FooInterface\|Lazy $foo` | Defer required lookup until the first forwarded call or property read. |

For a nullable property, a non-null value keyed by property name or type opts in. A bad
explicit reference still fails. For example, `archive: '#missing'` reports the missing slot.

For a required service property such as `StoreInterface $archive`, check these sources in order.

1. An explicit value keyed by `archive` on the owner.
2. An explicit value keyed by the interface's fully qualified name on the owner.
3. A registered `StoreInterface#archive` slot.
4. The plain `StoreInterface` binding or its conventional implementation.

An explicit service ID that cannot be resolved fails at lookup. The injector does not retry
with the next candidate.

### How do type and defaults affect the result? {#value-forms}

| Property | Behavior |
| --- | --- |
| Scalar | A named value overrides the property default. Without either, a nullable scalar becomes `null` and a required scalar raises `MissingConfigurationException`. |
| Array | String keys override defaults at the top level. Nested arrays replace whole values. A configured `null` removes a key. A `Traversable` replaces the array. |
| Array with `instances: true` | After merging, a string ID uses `get()` and an inline array needs a `class` for `make()`. Keys are preserved during resolution. |
| `Type\|Lazy` | For an implicit lookup or a service ID, the owner initially holds a proxy. A forwarded method call or property read replaces it with the resolved object. |

Reading `$options->clock` alone still gives you the proxy. Avoid passing it to a parameter that
accepts only `ClockInterface` before resolution. An object supplied directly needs no proxy.

### How do I document a list of services? {#instance-defaults}

Describe the objects the service reads after injection. For example, a logger can start
with a file appender and accept replacements by name.

```php
use Switon\Core\Attribute\Autowired;
use Switon\Logging\AppenderInterface;
use Switon\Logging\Appender\FileAppender;

final class ReportLog
{
    /** @var array<string, AppenderInterface> */
    #[Autowired(instances: true)] protected array $appenders = ['file' => FileAppender::class];
}
```

Before injection the values are service IDs. Let DI build the owner before using the array.
With the Core PHPStan extension enabled, each known class or interface in the default
must fit the declared element type, and the keys must fit the array type. For example,
a string key is invalid for `list<AppenderInterface>`.

PHPStan keeps its original diagnostic for unresolved IDs and inline definitions.
Runtime configuration can replace the defaults. The injector resolves those entries
without checking PHPDoc element types.

### How do I override one dependency? {#explicit-wiring}

For the [report example](../README.md#quick-start), configure `primary: '#archive'` under
`App\Service\Report`. A full ID such as `'App\Service\StoreInterface#archive'` works too.
In PHP, an explicit object supplies the instance directly. An inline array can specify `class`
and construction parameters.

## Keep in Mind {#keep-in-mind}

The default injector scans typed properties, including private properties declared by the class.
An attribute on a method does not schedule a call. Use one unambiguous target for a lazy union.
The injector cannot choose a service from an intersection such as `A&B`, including a branch
of `(A&B)|C`. If a service must implement both contracts, declare one interface that extends
both and bind the implementation to that interface.

## Next {#next}

- [Factory](factory.md#slot-matching) shows how property names select slots.
- [FAQ](faq.md#optional-dependency-shape) distinguishes nullable properties from lazy dependencies.
