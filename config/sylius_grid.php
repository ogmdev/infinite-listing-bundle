<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Ogmdev\InfiniteListingBundle\Bridge\SyliusGrid\GridListingResponder;
use Ogmdev\InfiniteListingBundle\Bridge\SyliusGrid\KeysetDriver;
use Ogmdev\InfiniteListingBundle\Cursor\CursorCodec;
use Ogmdev\InfiniteListingBundle\Keyset\KeysetPaginator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(KeysetDriver::class)
        ->args([
            service('sylius.grid_driver.doctrine.orm'),
            service(KeysetPaginator::class),
            service(CursorCodec::class),
            service('request_stack'),
            param('infinite_listing.defaults'),
        ])
        ->tag('sylius.grid_driver', ['alias' => KeysetDriver::NAME]);

    $services->set(GridListingResponder::class)
        ->args([service('sylius.grid.provider'), service('sylius.grid.view_factory'), service('twig')]);
};
