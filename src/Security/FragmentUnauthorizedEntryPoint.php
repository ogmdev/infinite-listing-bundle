<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Security;

use Ogmdev\InfiniteListingBundle\Http\FragmentRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final readonly class FragmentUnauthorizedEntryPoint implements AuthenticationEntryPointInterface
{
    public function __construct(private AuthenticationEntryPointInterface $entryPoint)
    {
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        if (FragmentRequest::targetsAPager($request)) {
            return new Response('', Response::HTTP_UNAUTHORIZED, ['Cache-Control' => 'no-store']);
        }

        return $this->entryPoint->start($request, $authException);
    }
}
