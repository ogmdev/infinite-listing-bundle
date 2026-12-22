<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Doctrine;

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

final class PriorityType extends Type
{
    public const string NAME = 'demo_priority';
    public const array RANKS = ['low' => 1, 'mid' => 2, 'high' => 3];

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getSmallIntTypeDeclarationSQL($column);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        $priority = array_search(is_numeric($value) ? (int) $value : null, self::RANKS, true);

        return false === $priority ? throw new \UnexpectedValueException('The stored rank is not a priority.') : $priority;
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?int
    {
        if (null === $value) {
            return null;
        }

        return \is_string($value) && isset(self::RANKS[$value]) ? self::RANKS[$value] : throw new \UnexpectedValueException('A priority is low, mid or high.');
    }

    public function getBindingType(): ParameterType
    {
        return ParameterType::INTEGER;
    }
}
