<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Ogmdev\InfiniteListingBundle\Security\FragmentUnauthorizedEntryPoint;
use Ogmdev\InfiniteListingBundle\Tests\Application\Doctrine\PriorityType;
use Ogmdev\InfiniteListingBundle\Tests\Application\Entity\Book;
use Ogmdev\InfiniteListingBundle\Tests\Application\Kernel;
use Psr\Log\NullLogger;
use Symfony\Component\Security\Core\User\InMemoryUser;

return static function (ContainerConfigurator $container): void {
    $twigBundleConfig = \dirname(__DIR__, 3).'/vendor/symfony/twig-bundle/Resources/config';
    $container->import($twigBundleConfig.'/importmap.php');
    $container->parameters()->set('env(DATABASE_URL)', 'sqlite:///%kernel.project_dir%/var/data_%kernel.environment%.db');

    $container->extension('framework', [
        'secret' => 'infinite-listing-demo-secret',
        'test' => 'test' === $container->env(),
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'session' => ['storage_factory_id' => 'test' === $container->env() ? 'session.storage.factory.mock_file' : 'session.storage.factory.native'],
        'router' => ['resource' => '%kernel.project_dir%/config/routes.php', 'type' => 'php', 'utf8' => true],
        'default_locale' => 'fr_FR',
        'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => ['en']],
        'asset_mapper' => ['paths' => ['assets/']],
        'csrf_protection' => false,
        'property_access' => true,
        'http_client' => true,
        'validation' => true,
    ]);

    $container->extension('doctrine', [
        'dbal' => ['url' => '%env(resolve:DATABASE_URL)%', 'types' => [PriorityType::NAME => PriorityType::class]],
        'orm' => [
            'enable_native_lazy_objects' => true,
            'mappings' => [
                'Demo' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => '%kernel.project_dir%/Entity',
                    'prefix' => 'Ogmdev\InfiniteListingBundle\Tests\Application\Entity',
                    'alias' => 'Demo',
                ],
            ],
        ],
    ]);

    $container->extension('twig', ['default_path' => '%kernel.project_dir%/templates', 'strict_variables' => true]);

    $container->extension('security', [
        'password_hashers' => [InMemoryUser::class => 'plaintext'],
        'providers' => ['demo' => ['memory' => ['users' => ['reader' => ['password' => 'reader', 'roles' => ['ROLE_USER']]]]]],
        'firewalls' => [
            'main' => [
                'lazy' => true,
                'provider' => 'demo',
                'form_login' => ['login_path' => 'demo_login', 'check_path' => 'demo_login', 'enable_csrf' => false],
                'entry_point' => 'demo.entry_point',
            ],
        ],
        'access_control' => [['path' => '^/private', 'roles' => 'ROLE_USER']],
    ]);

    if (Kernel::withSyliusGrid()) {
        $container->extension('framework', ['form' => true]);
        $container->import($twigBundleConfig.'/form.php');
        $container->extension('sylius_grid', [
            'grids' => [
                'demo_books' => [
                    'driver' => ['name' => 'ogmdev_infinite_listing/doctrine_orm', 'options' => ['class' => Book::class, 'listing' => 'grid-books']],
                    'sorting' => ['title' => 'asc'],
                    'fields' => [
                        'title' => ['type' => 'string', 'label' => 'Titre', 'sortable' => null],
                        'author' => ['type' => 'string', 'label' => 'Auteur', 'sortable' => null],
                    ],
                    'filters' => [
                        'search' => ['type' => 'string', 'options' => ['fields' => ['title', 'author']]],
                    ],
                ],
            ],
        ]);
    }

    $container->extension('ogmdev_infinite_listing', ['batch_size' => 25]);

    $services = $container->services()->defaults()->autowire()->autoconfigure();
    $services->load('Ogmdev\InfiniteListingBundle\Tests\Application\\', __DIR__.'/../{Controller,EventListener,Fixtures,Listing,Twig}/');
    if ('test' === $container->env()) {
        $services->set('logger', NullLogger::class);
    }
    $services->set('demo.entry_point', FragmentUnauthorizedEntryPoint::class)
        ->args([service('security.authenticator.form_login.main')]);
};
