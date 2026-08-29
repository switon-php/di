# Design Rationale {#design-rationale}

Two reports use the same storage contract. One writes to the default store and the other needs
an archive. How much of that choice should appear in the report code?

## Shared Dependency Pattern {#shared-dependency-shape}

The property type names a capability. Its name describes the role. Configuration connects the
role to a deployment choice such as a storage directory. A reader can see that a report needs
an archive without knowing the path or the container's service IDs.

## Interface First {#interface-first}

A conventional `StoreInterface` and `Store` pair gives the container a default without a duplicate
registration. An explicit binding is useful when it adds information, such as another implementation
or configuration values. Rejecting a redundant string mapping keeps those exceptions visible.

## Property Injection First {#property-injection-first}

A constructor can check several injected settings together or derive a value from them.
That convenience depends on who creates the object. A direct `new` runs the constructor before
an external injector has a chance to supply anything. Tests that exercise constructor logic
should use the same [construction path](README.md#standalone) as the application.

### Why skip automatic lookup for a nullable property?

An optional callback should run only when the caller supplies one. Installing another package
or adding a same-name slot should not silently enable it. A successful `has()` check cannot
prove that construction will succeed, and treating every construction failure as absence would
hide broken configuration. An explicit value expresses intent and a bad reference stays visible.

## When does a rename change behavior? {#named-slots}

Changing `$archive` to `$history` can silently select the default store. The property name
participates in lookup. Review matching slots and overrides when renaming a dependency.
If the choice varies per job, [select the slot explicitly](factory.md#runtime-lookup) at that point.

## How long does a shared service live? {#container-state}

The cache belongs to a container and is keyed by ID. A long-running worker can reuse the same
service across jobs. Making a fresh report does not make its injected stores fresh.
Keep per-job data on a short-lived owner or in a [context](https://github.com/switon-php/context/blob/main/docs/README.md).

## Bootstrap Belongs to the Framework {#bootstrap-belongs-to-the-framework}

The DI provider registers the injector and callable invoker. Loading configuration and ordering
providers belong to the [kernel](https://github.com/switon-php/kernel/blob/main/docs/README.md).
This lets a small test exercise real DI with just the definitions it needs.

## See also {#see-also}

- [Property injection](autowired.md#autowiring-rules) gives the exact lookup order.
- [FAQ](faq.md#di-faq) covers surprising results and diagnostic commands.
