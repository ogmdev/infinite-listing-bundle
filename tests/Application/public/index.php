<?php

declare(strict_types=1);

use Ogmdev\InfiniteListingBundle\Tests\Application\Kernel;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$environment = $_SERVER['APP_ENV'] ?? 'dev';
$kernel = new Kernel(is_string($environment) ? $environment : 'dev', true);
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
