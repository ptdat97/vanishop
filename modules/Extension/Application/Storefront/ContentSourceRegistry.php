<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Storefront;

use Closure;
use InvalidArgumentException;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Contracts\ContentSources;

/**
 * Nguồn ngoài do plugin khai báo (`contentSources()`); khai báo sai báo lỗi ngay lúc boot.
 */
final class ContentSourceRegistry implements ContentSources
{
    /** Origin HTTPS, cho phép `*.` trước tên miền có ít nhất hai phần; không đường dẫn. */
    private const string ORIGIN = '#^https://(\*\.)?([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}(:\d{1,5})?$#D';

    /** @var array<string, array{script: list<string>, connect: list<string>}> plugin id → nguồn */
    private array $sources = [];

    /**
     * @param  Closure(): PluginActivation  $activation
     */
    public function __construct(private readonly Closure $activation) {}

    public function add(string $plugin, array $script, array $connect = []): void
    {
        foreach ([...$script, ...$connect] as $origin) {
            if (preg_match(self::ORIGIN, $origin) !== 1) {
                throw new InvalidArgumentException("contentSources: nguồn [{$origin}] của plugin [{$plugin}] phải là origin HTTPS, vd. https://*.example.com.");
            }
        }
        $this->sources[$plugin] = ['script' => $script, 'connect' => $connect];
    }

    public function active(): array
    {
        $active = ['script' => [], 'connect' => []];
        foreach ($this->sources as $plugin => $sources) {
            if (($this->activation)()->isActive($plugin)) {
                array_push($active['script'], ...$sources['script']);
                array_push($active['connect'], ...$sources['connect']);
            }
        }

        return ['script' => array_values(array_unique($active['script'])), 'connect' => array_values(array_unique($active['connect']))];
    }
}
