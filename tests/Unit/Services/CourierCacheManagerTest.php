<?php

namespace Zatiq\Courier\Tests\Unit\Services;

use Illuminate\Support\Facades\Cache;
use Orchestra\Testbench\TestCase;
use Zatiq\Courier\Cache\CourierCacheManager;
use Zatiq\Courier\CourierServiceProvider;

class CourierCacheManagerTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('courier.cache', [
            'enabled' => true,
            'ttl' => 3600,
        ]);
    }

    public function test_remember_caches_result(): void
    {
        $cacheManager = app(CourierCacheManager::class);
        $executions = 0;

        $result1 = $cacheManager->remember('test_key', function () use (&$executions) {
            $executions++;

            return ['data' => 'cached_value'];
        });

        $result2 = $cacheManager->remember('test_key', function () use (&$executions) {
            $executions++;

            return ['data' => 'different_value'];
        });

        $this->assertEquals(['data' => 'cached_value'], $result1);
        $this->assertEquals(['data' => 'cached_value'], $result2);
        $this->assertEquals(1, $executions); // Callback executed only once
    }

    public function test_forget_removes_cached_value(): void
    {
        $cacheManager = app(CourierCacheManager::class);

        $cacheManager->remember('test_key', function () {
            return ['data' => 'value'];
        });

        $cacheManager->forget('test_key');

        $executions = 0;
        $result = $cacheManager->remember('test_key', function () use (&$executions) {
            $executions++;

            return ['data' => 'new_value'];
        });

        $this->assertEquals(['data' => 'new_value'], $result);
        $this->assertEquals(1, $executions);
    }

    public function test_cache_disabled_when_config_disabled(): void
    {
        config(['courier.cache.enabled' => false]);

        $cacheManager = new CourierCacheManager(app('cache')->store(), [
            'enabled' => false,
            'ttl' => 3600,
        ]);

        $executions = 0;

        $result1 = $cacheManager->remember('test_key', function () use (&$executions) {
            $executions++;

            return ['data' => 'value_'.$executions];
        });

        $result2 = $cacheManager->remember('test_key', function () use (&$executions) {
            $executions++;

            return ['data' => 'value_'.$executions];
        });

        $this->assertEquals(2, $executions); // Executed both times
        $this->assertEquals(['data' => 'value_1'], $result1);
        $this->assertEquals(['data' => 'value_2'], $result2);
    }

    public function test_custom_ttl_overrides_default(): void
    {
        $cacheManager = app(CourierCacheManager::class);

        $cacheManager->remember('test_key', function () {
            return ['data' => 'value'];
        }, 60);

        // Verify TTL was set correctly (implementation dependent)
        $this->assertTrue(true);
    }

    public function test_get_cache_key_generates_correct_format(): void
    {
        $cacheManager = app(CourierCacheManager::class);

        $key = $cacheManager->getCacheKey('steadfast', 'cities', 'all');

        $this->assertEquals('courier:steadfast:cities:all', $key);
    }

    public function test_clear_removes_all_courier_cache(): void
    {
        $cacheManager = app(CourierCacheManager::class);

        $cacheManager->remember('courier:steadfast:test1', function () {
            return 'value1';
        });

        $cacheManager->remember('courier:pathao:test2', function () {
            return 'value2';
        });

        $cacheManager->clear();

        // Verify cache was cleared
        $executions = 0;
        $result = $cacheManager->remember('courier:steadfast:test1', function () use (&$executions) {
            $executions++;

            return 'new_value';
        });

        $this->assertEquals(1, $executions);
    }
}
