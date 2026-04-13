<?php

declare(strict_types=1);

namespace Repro;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;

final class Loader
{
    /**
     * Demonstrates the bug: Builder<T>::get() returns Collection<int, Model>
     * instead of Collection<int, T> when T is an unresolved template type.
     *
     * PHPStan reports:
     *   Method Repro\Loader::loadAllBroken() should return
     *   Collection<int, T of Model> but returns Collection<int, Model>.
     *
     * @template T of Model
     *
     * @param class-string<T> $modelClass
     * @return EloquentCollection<int, T>
     */
    public function loadAllBroken(string $modelClass): EloquentCollection
    {
        $instance = new $modelClass;

        return $instance->newQuery()->get();
    }

    /**
     * Demonstrates the known workaround: using newCollection() on the model
     * instance preserves the template type because HasCollection::newCollection()
     * is resolved via standard PHPStan generic inference rather than Larastan's
     * collection-of<TModel> alias.
     *
     * PHPStan passes this method without error.
     *
     * @template T of Model
     *
     * @param class-string<T> $modelClass
     * @return EloquentCollection<int, T>
     */
    public function loadAllWorkaround(string $modelClass): EloquentCollection
    {
        $instance = new $modelClass;
        $models = $instance->newQuery()->get()->all();

        return $instance->newCollection($models);
    }
}
