<?php
declare(strict_types=1);

namespace DRESiteUrls\Service;

use DRESiteUrls\SiteUrls;
use DRESiteUrls\View\Helper\DreSiteUrls;
use Psr\Container\ContainerInterface;
use Laminas\ServiceManager\Factory\FactoryInterface;

final class DreSiteUrlsFactory implements FactoryInterface
{
    /**
     * @param string $requestedName
     * @param array<mixed>|null $options
     */
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): DreSiteUrls
    {
        return new DreSiteUrls($container->get(SiteUrls::class));
    }
}
