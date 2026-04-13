# Larastan repro: `Builder<T>::get()` loses abstract template type

Minimal reproduction for the issue where `Builder<T>::get()` (and related methods stubbed with `collection-of<TModel>`) returns `Collection<int, Model>` instead of `Collection<int, T>` when `T` is an unresolved `@template` parameter.

## Versions

- `php` 8.3
- `laravel/framework` ^13.0
- `larastan/larastan` 3.9.5 (pinned)
- `phpstan/phpstan` 2.1.47 (pinned)
- `phpstan/phpstan-strict-rules` ^2.0

## Reproduce

```
composer install
vendor/bin/phpstan analyse
```

## Expected

PHPStan passes with no errors — both `loadAllBroken()` and `loadAllWorkaround()` declare `@return Collection<int, T>` and should be accepted.

## Actual

```
 ------ -----------------------------------------------------------------
  Line   Loader.php
 ------ -----------------------------------------------------------------
  29     Method Repro\Loader::loadAllBroken() should return
         Illuminate\Database\Eloquent\Collection<int, T of ...\Model>
         but returns
         Illuminate\Database\Eloquent\Collection<int, ...\Model>.
          return.type
 ------ -----------------------------------------------------------------
```

`loadAllWorkaround()` passes — it uses `$instance->newCollection(...)` to rewrap the models, which goes through standard PHPStan generic resolution (via `HasCollection::newCollection()`'s `@template TCollection`) rather than Larastan's `collection-of<TModel>` alias.

## Affected methods

All of these drop the abstract template and return `Collection<int, Model>`:

- `$modelClass::query()->get()`
- `$modelClass::findMany($ids)`
- `$modelClass::find($arrayOfIds)`
- `(new $modelClass)->newQuery()->get()`
- `$builder->whereIn(...)->get()` when `$builder` is `Builder<T>`

## Root cause

`vendor/larastan/larastan/src/Types/CollectionOf/CollectionOfType.php` — `getResult()` iterates `$this->type->getObjectClassNames()`, which collapses template types to their bound class name (`Model`) by the time it reaches:

`vendor/larastan/larastan/src/Support/CollectionHelper.php:102` — `determineCollectionClass(string $modelClassName)` takes a plain string (already collapsed) and builds a concrete `GenericObjectType` with `new ObjectType($modelClassName)`, losing the original template identity.

A potential fix: change `determineCollectionClass` to accept a `Type` (so it can forward template types through to the resulting `GenericObjectType`), and have `CollectionOfType::getResult()` pass `$this->type` directly rather than iterating class names.

## Why this matters now

PHPStan 2.1.47 ([#5400](https://github.com/phpstan/phpstan-src/pull/5400) + [#5437](https://github.com/phpstan/phpstan-src/pull/5437)) now reports `varTag.type` under strict/bleeding-edge checks when the `@var` type is not a subtype of the inferred type. Since `Collection`'s `TModel` is invariant, the common user workaround:

```php
/** @var Collection<int, T> $models */
$models = $query->get();
```

…is rejected, because `Collection<int, T>` is not a subtype of `Collection<int, Model>`. Projects on `level: max` + `phpstan-strict-rules` + `bleedingEdge.neon` are left with only the `newCollection()` escape hatch shown in `loadAllWorkaround()`.
