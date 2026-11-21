<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final readonly class ContentSecurityPolicy
{
    public const string NONCE_ATTRIBUTE = 'csp_nonce';

    #[AsEventListener(KernelEvents::REQUEST, priority: 4096)]
    public function assignNonce(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getRequest()->attributes->set(self::NONCE_ATTRIBUTE, bin2hex(random_bytes(16)));
        }
    }

    #[AsEventListener(KernelEvents::RESPONSE)]
    public function sendPolicy(ResponseEvent $event): void
    {
        $nonce = $event->getRequest()->attributes->get(self::NONCE_ATTRIBUTE);
        if (!$event->isMainRequest() || !\is_string($nonce)) {
            return;
        }

        $event->getResponse()->headers->set('Content-Security-Policy', \sprintf(
            "default-src 'self'; script-src 'self' 'nonce-%1\$s'; style-src 'self' 'nonce-%1\$s'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
            $nonce,
        ));
    }
}
