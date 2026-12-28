<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Ogmdev\InfiniteListingBundle\Cursor\CursorCodec;
use Ogmdev\InfiniteListingBundle\Http\ListingRequestFactory;
use Ogmdev\InfiniteListingBundle\Http\ListingRequestValueResolver;
use Ogmdev\InfiniteListingBundle\Http\ListingResponder;
use Ogmdev\InfiniteListingBundle\Keyset\KeysetPaginator;
use Ogmdev\InfiniteListingBundle\Listing\ListingRegistry;
use Ogmdev\InfiniteListingBundle\Twig\ListingAttributes;
use Ogmdev\InfiniteListingBundle\Twig\StatusMessages;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('ogmdev_infinite_listing.cursor_codec', CursorCodec::class)
        ->args([abstract_arg('cursor secret')]);

    $services->set('ogmdev_infinite_listing.registry', ListingRegistry::class)
        ->args([abstract_arg('definitions'), abstract_arg('names by class'), abstract_arg('sources')]);

    $services->set('ogmdev_infinite_listing.paginator', KeysetPaginator::class)
        ->args([service('ogmdev_infinite_listing.cursor_codec')]);

    $services->set('ogmdev_infinite_listing.responder', ListingResponder::class)
        ->args([service('ogmdev_infinite_listing.paginator'), service('twig')]);
    $services->alias(ListingResponder::class, 'ogmdev_infinite_listing.responder');

    $services->set('ogmdev_infinite_listing.request_factory', ListingRequestFactory::class)
        ->args([service('ogmdev_infinite_listing.cursor_codec')]);

    $services->set('ogmdev_infinite_listing.request_value_resolver', ListingRequestValueResolver::class)
        ->args([service('ogmdev_infinite_listing.registry'), service('ogmdev_infinite_listing.request_factory')])
        ->tag('controller.targeted_value_resolver', ['name' => ListingRequestValueResolver::class]);

    $services->set('ogmdev_infinite_listing.twig.listing_attributes', ListingAttributes::class)
        ->tag('twig.attribute_extension');

    $services->set('ogmdev_infinite_listing.twig.status_messages', StatusMessages::class)
        ->args([service('translator')])
        ->tag('twig.attribute_extension')
        ->tag('twig.runtime');
};
