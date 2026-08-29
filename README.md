# Switon DI Package

[![CI](https://img.shields.io/github/actions/workflow/status/switon-php/di/ci.yml?branch=main&label=CI)](https://github.com/switon-php/di/actions/workflows/ci.yml) [![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4)](https://www.php.net/)

A report reads from one store and archives to another. Both implement the same interface.
How does the service tell them apart without looking up either store?

## Highlights

- **Name the role on the property.** A configured `archive` slot supplies `$archive`. Other names can use the default store.
- **Configure the exception.** A same-namespace `StoreInterface` and `Store` pair works without a binding.
- **Use dependencies in the constructor.** Switon fills typed `#[Autowired]` properties before invoking it.

## Installation

```bash
composer require switon/di
```

## Quick Start

In a Switon app, put each type in its matching file under `app/Service`. The stores below just
report their paths, so you can check the wiring without touching the filesystem.

```php
namespace App\Service;

use Switon\Core\Attribute\Autowired;

interface StoreInterface
{
    public function path(): string;
}

final class Store implements StoreInterface
{
    #[Autowired] protected string $path = '/data';

    public function path(): string
    {
        return $this->path;
    }
}

final class Report
{
    #[Autowired] protected StoreInterface $primary;
    #[Autowired] protected StoreInterface $archive;

    /** @return array{string, string} */
    public function paths(): array
    {
        return [$this->primary->path(), $this->archive->path()];
    }
}
```

With no configuration, both properties receive the same store. Add two slots in `switon.yml`.

```yaml
App\Service\StoreInterface:
  class: Switon\Di\Factory
  default:
    path: /data
  archive:
    path: /history
```

Call `paths()` on the injected `Report` after startup. It returns `['/data', '/history']`.
The property `$archive` matches a slot. There is no `primary` slot, so `$primary` uses `default`.

## Documentation

- [Usage guide](docs/README.md) shows when properties are ready and what a fresh instance shares.
- [Design rationale](docs/design.md) explains when renaming a property changes wiring.
- [FAQ](docs/faq.md) diagnoses unexpected instances, missing bindings and deferred failures.

## License

MIT.
