<?php

namespace VanOns\FilamentPreview\Support;

use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Store;

/**
 * The app's cache while a preview renders: reads fall through to the real
 * store, but writes stay in memory. Unsaved content and the markers in it
 * never reach the cache that visitors are served from.
 */
class PreviewCacheStore implements LockProvider, Store
{
    protected ArrayStore $memory;

    /**
     * Keys forgotten during the preview, which the real store must not answer.
     *
     * @var array<string, true>
     */
    protected array $forgotten = [];

    protected bool $isFlushed = false;

    public function __construct(protected Store $store)
    {
        $this->memory = new ArrayStore();
    }

    public function get($key)
    {
        $value = $this->memory->get($key);

        if ($value !== null || $this->isFlushed || isset($this->forgotten[$key])) {
            return $value;
        }

        return $this->store->get($key);
    }

    public function many(array $keys)
    {
        $values = [];

        foreach ($keys as $key) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    public function put($key, $value, $seconds)
    {
        unset($this->forgotten[$key]);

        return $this->memory->put($key, $value, $seconds);
    }

    public function putMany(array $values, $seconds)
    {
        foreach ($values as $key => $value) {
            $this->put($key, $value, $seconds);
        }

        return true;
    }

    public function increment($key, $value = 1)
    {
        $incremented = (int) $this->get($key) + $value;

        $this->forever($key, $incremented);

        return $incremented;
    }

    public function decrement($key, $value = 1)
    {
        return $this->increment($key, $value * -1);
    }

    public function forever($key, $value)
    {
        return $this->put($key, $value, 0);
    }

    public function touch($key, $seconds)
    {
        $value = $this->get($key);

        return $value !== null && $this->put($key, $value, $seconds);
    }

    public function forget($key)
    {
        $this->forgotten[$key] = true;

        return $this->memory->forget($key);
    }

    public function flush()
    {
        $this->isFlushed = true;

        return $this->memory->flush();
    }

    /**
     * Forgets what was written during the preview, so the real store answers again.
     */
    public function discardWrites(): void
    {
        $this->memory = new ArrayStore();
        $this->forgotten = [];
        $this->isFlushed = false;
    }

    public function getPrefix()
    {
        return $this->store->getPrefix();
    }

    /**
     * Tagged values stay in memory only: each store keeps tags its own way.
     *
     * @param  array<int, string>  $names
     */
    public function tags($names)
    {
        return $this->memory->tags($names);
    }

    public function lock($name, $seconds = 0, $owner = null)
    {
        return $this->memory->lock($name, $seconds, $owner);
    }

    public function restoreLock($name, $owner)
    {
        return $this->memory->restoreLock($name, $owner);
    }
}
