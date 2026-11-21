<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Composer\InstalledVersions;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Type;

/**
 * @internal
 */
final readonly class DoctrineTypes
{
    private const string TYPE_PROVIDER_SINCE = '4.6.0';

    public function __construct(private Connection $connection)
    {
    }

    public function get(?string $name): ?Type
    {
        if (null === $name) {
            return null;
        }

        if ($this->hasTypeProvider()) {
            return $this->connection->getConfiguration()->getTypeProvider()->get($name);
        }

        return Type::getType($name);
    }

    private function hasTypeProvider(): bool
    {
        return version_compare(InstalledVersions::getVersion('doctrine/dbal') ?? '0', self::TYPE_PROVIDER_SINCE, '>=');
    }

    public function bindingType(?string $name): ?ParameterType
    {
        return $this->get($name)?->getBindingType();
    }
}
