<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Ogmdev\InfiniteListingBundle\Cursor\CursorCodec;
use Ogmdev\InfiniteListingBundle\Http\ListingRequestValueResolver;
use Ogmdev\InfiniteListingBundle\Http\ListingResponder;
use Ogmdev\InfiniteListingBundle\Keyset\KeysetPaginator;
use Ogmdev\InfiniteListingBundle\Listing\ListingRegistry;
use Ogmdev\InfiniteListingBundle\Twig\ListingAttributes;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(CursorCodec::class)
        ->args([param('infinite_listing.cursor_secret')]);

    $services->set(ListingRegistry::class)
        ->args([abstract_arg('definitions'), abstract_arg('names by class'), abstract_arg('sources')]);

    $services->set(KeysetPaginator::class)
        ->args([service(CursorCodec::class)]);

    $services->set(ListingResponder::class)
        ->args([service(KeysetPaginator::class), service('twig')]);

    $services->set(ListingRequestValueResolver::class)
        ->args([service(ListingRegistry::class), service(CursorCodec::class)])
        ->tag('controller.targeted_value_resolver', ['name' => ListingRequestValueResolver::class]);

    $services->set(ListingAttributes::class)
        ->tag('twig.attribute_extension');
};
