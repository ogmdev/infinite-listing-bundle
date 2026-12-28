<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Ogmdev\InfiniteListingBundle\Bridge\SyliusGrid\GridListingResponder;
use Ogmdev\InfiniteListingBundle\Bridge\SyliusGrid\KeysetDriver;
use Ogmdev\InfiniteListingBundle\OgmdevInfiniteListingBundle;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('ogmdev_infinite_listing.sylius_grid.driver', KeysetDriver::class)
        ->args([
            service('sylius.grid_driver.doctrine.orm'),
            service('ogmdev_infinite_listing.paginator'),
            service('ogmdev_infinite_listing.request_factory'),
            service('request_stack'),
            param(OgmdevInfiniteListingBundle::DEFAULTS_PARAMETER),
        ])
        ->tag('sylius.grid_driver', ['alias' => KeysetDriver::NAME]);

    $services->set('ogmdev_infinite_listing.sylius_grid.responder', GridListingResponder::class)
        ->args([service('sylius.grid.provider'), service('sylius.grid.view_factory'), service('ogmdev_infinite_listing.responder')]);
    $services->alias(GridListingResponder::class, 'ogmdev_infinite_listing.sylius_grid.responder');
};
