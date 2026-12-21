<?php
declare(strict_types=1);

namespace App\Services;

use App\Services\JobSources\LeverAdapter;
use App\Services\JobSources\ArbeitnowAdapter;
use App\Services\JobSources\GreenhouseAdapter;
use App\Services\JobSources\HimalayasAdapter;
use App\Services\JobSources\JobicyAdapter;
use App\Services\JobSources\JobSourceInterface;
use App\Services\JobSources\RemotiveAdapter;
use App\Services\JobSources\RemoteOkAdapter;
use App\Services\JobSources\RssAdapter;

final class SourceRegistry
{
    private const ADAPTERS = [
        'RemotiveAdapter' => RemotiveAdapter::class,
        'ArbeitnowAdapter' => ArbeitnowAdapter::class,
        'RemoteOkAdapter' => RemoteOkAdapter::class,
        'HimalayasAdapter' => HimalayasAdapter::class,
        'GreenhouseAdapter' => GreenhouseAdapter::class,
        'LeverAdapter' => LeverAdapter::class,
        'JobicyAdapter' => JobicyAdapter::class,
        'RssAdapter' => RssAdapter::class,
    ];

    private const SLUGS = [
        'remotive' => RemotiveAdapter::class,
        'arbeitnow' => ArbeitnowAdapter::class,
        'remoteok' => RemoteOkAdapter::class,
        'himalayas' => HimalayasAdapter::class,
        'greenhouse' => GreenhouseAdapter::class,
        'lever' => LeverAdapter::class,
        'jobicy' => JobicyAdapter::class,
        'rss' => RssAdapter::class,
    ];

    public static function make(string $adapter, ?string $slug = null): JobSourceInterface
    {
        $class = self::ADAPTERS[$adapter] ?? ($slug !== null ? (self::SLUGS[$slug] ?? null) : null);
        if ($class === null || !class_exists($class)) {
            throw new \RuntimeException('Unknown job source adapter: ' . $adapter);
        }
        $instance = new $class();
        if (!$instance instanceof JobSourceInterface) {
            throw new \RuntimeException('Adapter does not implement JobSourceInterface: ' . $class);
        }
        return $instance;
    }

    /** @return string[] */
    public static function available(): array
    {
        return array_keys(self::ADAPTERS);
    }
}
