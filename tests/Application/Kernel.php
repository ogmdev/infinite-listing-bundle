<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Ogmdev\InfiniteListingBundle\OgmdevInfiniteListingBundle;
use Sylius\Bundle\GridBundle\SyliusGridBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\UX\StimulusBundle\StimulusBundle;
use Symfony\UX\Turbo\TurboBundle;

final class Kernel extends BaseKernel
{
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
        yield new SecurityBundle();
        yield new StimulusBundle();
        yield new TurboBundle();
        if (self::withSyliusGrid()) {
            yield new SyliusGridBundle();
        }
        yield new OgmdevInfiniteListingBundle();
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(__DIR__.'/config/config.php');
    }

    public static function withSyliusGrid(): bool
    {
        return '0' !== ($_SERVER['DEMO_SYLIUS_GRID'] ?? $_ENV['DEMO_SYLIUS_GRID'] ?? '1');
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return __DIR__.'/var/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return __DIR__.'/var/log';
    }
}
