<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Bridge\SyliusGrid;

use Ogmdev\InfiniteListingBundle\Http\ListingRequestFactory;
use Ogmdev\InfiniteListingBundle\Keyset\KeysetPaginator;
use Sylius\Bundle\GridBundle\Doctrine\DataSourceInterface as DoctrineDataSourceInterface;
use Sylius\Component\Grid\Data\DataSourceInterface;
use Sylius\Component\Grid\Data\DriverInterface;
use Sylius\Component\Grid\Parameters;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @internal
 */
final readonly class KeysetDriver implements DriverInterface
{
    public const string NAME = 'ogmdev_infinite_listing/doctrine_orm';

    /**
     * @param array{batchSize: int, untilMaxRows: int, countTotal: bool, virtualize: bool, overscan: int, estimatedRowHeight: int} $defaults
     */
    public function __construct(
        private DriverInterface $doctrineDriver,
        private KeysetPaginator $paginator,
        private ListingRequestFactory $listingRequests,
        private RequestStack $requests,
        private array $defaults,
    ) {
    }

    /**
     * @param array<string, mixed> $configuration
     */
    public function getDataSource(array $configuration, Parameters $parameters): DataSourceInterface
    {
        $listing = $configuration['listing'] ?? null;
        if (!\is_string($listing)) {
            throw new \InvalidArgumentException(\sprintf('A grid served by the "%s" driver needs the "listing" driver option: the prefix of its ids and events.', self::NAME));
        }

        $settings = [
            'batchSize' => $this->integer($configuration, 'batch_size', $this->defaults['batchSize']),
            'untilMaxRows' => $this->defaults['untilMaxRows'],
            'countTotal' => $this->boolean($configuration, 'count_total', $this->defaults['countTotal']),
            'virtualize' => $this->boolean($configuration, 'virtualize', $this->defaults['virtualize']),
            'overscan' => $this->integer($configuration, 'overscan', $this->defaults['overscan']),
            'estimatedRowHeight' => $this->integer($configuration, 'estimated_row_height', $this->defaults['estimatedRowHeight']),
        ];
        unset($configuration['listing'], $configuration['batch_size'], $configuration['count_total'], $configuration['virtualize'], $configuration['overscan'], $configuration['estimated_row_height']);

        $dataSource = $this->doctrineDriver->getDataSource($configuration, $parameters);
        if (!$dataSource instanceof DoctrineDataSourceInterface) {
            throw new \LogicException('The keyset grid driver wraps the Doctrine ORM grid driver.');
        }

        return new KeysetDataSource($dataSource, $this->paginator, $this->listingRequests, $this->requests, $listing, $settings);
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function integer(array $configuration, string $option, int $default): int
    {
        $value = $configuration[$option] ?? $default;
        if (!\is_int($value) || $value < 0) {
            throw new \InvalidArgumentException(\sprintf('The "%s" option of the "%s" grid driver must be a positive integer.', $option, self::NAME));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function boolean(array $configuration, string $option, bool $default): bool
    {
        $value = $configuration[$option] ?? $default;
        if (!\is_bool($value)) {
            throw new \InvalidArgumentException(\sprintf('The "%s" option of the "%s" grid driver must be a boolean.', $option, self::NAME));
        }

        return $value;
    }
}
