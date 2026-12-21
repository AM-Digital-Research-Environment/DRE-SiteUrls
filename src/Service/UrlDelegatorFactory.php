<?php
declare(strict_types=1);

namespace DRESiteUrls\Service;

use DRESiteUrls\View\Helper\Url;
use Laminas\ServiceManager\Factory\DelegatorFactoryInterface;
use Laminas\View\Helper\Url as LaminasUrl;
use Psr\Container\ContainerInterface;

/**
 * Wraps the `url()` helper Omeka's own delegator returns (module delegators
 * are applied after core's, in configuration order).
 */
final class UrlDelegatorFactory implements DelegatorFactoryInterface
{
    /**
     * @param string $name
     * @param array<mixed>|null $options
     */
    public function __invoke(ContainerInterface $container, $name, callable $callback, ?array $options = null): LaminasUrl
    {
        $helper = $callback();
        return $helper instanceof LaminasUrl ? new Url($helper) : $helper;
    }
}
