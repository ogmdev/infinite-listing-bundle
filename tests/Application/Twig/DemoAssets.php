<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Twig;

use Symfony\Component\AssetMapper\AssetMapperInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class DemoAssets
{
    public function __construct(private AssetMapperInterface $assets)
    {
    }

    #[AsTwigFunction('demo_asset')]
    public function publicPath(string $logicalPath): string
    {
        return $this->assets->getPublicPath($logicalPath) ?? throw new \InvalidArgumentException(\sprintf('The asset "%s" is not mapped.', $logicalPath));
    }
}
