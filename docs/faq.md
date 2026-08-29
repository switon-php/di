# DI FAQ {#di-faq}

## Property injection {#getting-started}

### Why is a nullable service still `null` when the container knows it? {#optional-dependency-shape}

`#[Autowired] ?FooInterface $foo` opts in through an explicit value on the owner. Without one,
DI skips both `FooInterface#foo` and `FooInterface`. Supply an object or service ID by property
name or type. A missing explicit ID still fails. See [the three property forms](autowired.md#autowiring-rules).

### Why is a required property uninitialized? {#autowired-null}

Check who created the owner. Plain `new` skips injection. The default injector reads typed
properties and ignores methods marked with `#[Autowired]`. See [constructor timing](autowired.md#injection-timing).

### Why did a lazy dependency fail after construction? {#lazy}

A method call or property read on the proxy triggers lookup. Check the configured ID and the slot
matching the property name. Merely reading the proxy from its owner does not test the binding.

### Why did my default array entry survive? {#inject-scalars-or-arrays}

An empty configuration array keeps defaults. Set a specific key to `null` to remove it, or supply
a `Traversable` to replace the whole array. [See the column example](autowired.md#quick-start).

## Named services {#named-instances}

### Why did a property rename change the store? {#multiple-instances}

With no explicit override, a required property tries the slot matching its name. A rename can
select another slot or fall back to the plain type. [Pin the slot](factory.md#explicit-slot-redirects)
if the role must stay fixed.

### Why did `by()` fail when the property worked? {#lookup}

`by(StoreInterface::class, 'primary')` asks for exactly `StoreInterface#primary`.
The property `$primary` can fall back to `default` when that slot is absent.
Check `names(StoreInterface::class)` for registered names.

## Construction and inspection {#troubleshooting}

### Why did `make()` give me different settings from `get()`? {#choose-get-or-make}

For a class-based definition, `make()` uses the selected class and the arguments supplied to this call.
Pass the settings the new instance needs. A registered non-invokable object is returned unchanged.
An invokable definition determines its own result. [Compare the report limits](README.md#shared-versus-fresh).

### Why did `set()` reject my binding? {#important-exceptions}

`RedundantAutoMappingException` means a string binding repeats the interface naming convention.
`ServiceAlreadyResolvedException` means the ID is already cached. Register earlier or deliberately
use `replace()` for future lookups. Existing consumers retain their references.

### Why did `has()` succeed but `get()` fail? {#when-auto-resolution-works}

`has()` recognizes registered IDs and class candidates without building them. For example, a
concrete class can exist while `get()` requires its matching interface. A candidate may also
lack a required setting or dependency. Inspect the error from the actual lookup.

### Why is a working service missing from the definitions list? {#inspect-container}

Convention can resolve an interface without an explicit definition. The
[inspection commands](README.md#diagnostics) show definitions and cached instances separately,
within the CLI process running the command.
