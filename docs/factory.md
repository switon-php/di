# Named services with `Factory` {#factory}

Use `Switon\Di\Factory` when a single contract has several configured roles. The property type
identifies the contract. Its name selects a role, also called a slot.

## Quick Start {#quick-start}

Using the [report and store classes](../README.md#quick-start), add this to `switon.yml`.

```yaml
App\Service\StoreInterface:
  class: Switon\Di\Factory
  default:
    path: /data
  archive:
    path: /history
  backup: '#archive'
```

`Factory` registers a separate service ID for each key and points the plain interface ID at
`#default`. The `backup` alias shares the archive object. A second array with the same path
would create a separately cached store.

## Core Concepts {#core-concepts}

### Which store will I get? {#slot-matching}

For required `StoreInterface` properties with no explicit override, the injector tries
`StoreInterface#propertyName` before the plain interface ID.

| Property | Selected slot | Result |
| --- | --- | --- |
| `$archive` | `archive` | `/history` |
| `$backup` | `backup` → `archive` | Same instance as `$archive` |
| `$primary` | `default` | `/data` |

Omitting `default` still allows direct access to registered slots. An unmatched property then fails
when DI follows the plain type to the missing `#default`.

### How do I keep a different property name? {#explicit-slot-redirects}

To make the report read from the archive too, add this separate binding to `switon.yml`.

```yaml
App\Service\Report:
  primary: '#archive'
```

Quote the value so YAML preserves the hash. Both properties now receive the archive store.
An explicit reference to a missing slot fails even if `default` exists.

### What if a job chooses the store? {#runtime-lookup}

Inject `Switon\Di\NamedLookupInterface` when the name comes from runtime data.
Pass just the slot name to `by()`. It looks up that exact ID without trying `default`.

```php
namespace App\Service;

use Switon\Core\Attribute\Autowired;
use Switon\Di\NamedLookupInterface;

final class JobStores
{
    /** @var NamedLookupInterface<StoreInterface> */
    #[Autowired] protected NamedLookupInterface $storeLookup;

    public function path(string $name): string
    {
        return $this->storeLookup->by(StoreInterface::class, $name)->path();
    }
}
```

With the configuration above, `path('backup')` returns `/history` and `path('primary')` throws
`Switon\Di\Exception\NotFoundException`. The property override belongs to `Report` alone.
The property annotation limits lookups to stores. PHPStan infers the return type of `by()`
from the class or interface passed as its first argument.
Use `names(StoreInterface::class)` on the lookup service to list registered names.

## Keep in Mind {#keep-in-mind}

Each ID has its own cache entry. Removing the plain type leaves its named definitions in place.
Replacing one slot does not update existing consumers or already resolved aliases.

## Next {#next}

- [Autowired](autowired.md#explicit-wiring) covers parameter precedence and full service IDs.
- [FAQ](faq.md#multiple-instances) explains unexpected slot choices.
