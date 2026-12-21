<?php
declare(strict_types=1);

namespace DRESiteUrls\View\Helper;

use DRESiteUrls\SiteUrls;
use Laminas\View\Helper\AbstractHelper;

/** `$this->dreSiteUrls()` in a template: the {@see SiteUrls} contract. */
class DreSiteUrls extends AbstractHelper
{
    private SiteUrls $siteUrls;

    public function __construct(SiteUrls $siteUrls)
    {
        $this->siteUrls = $siteUrls;
    }

    public function __invoke(): SiteUrls
    {
        return $this->siteUrls;
    }
}
