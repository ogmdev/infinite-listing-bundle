<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\XliffFileLoader;

final class TranslationsTest extends TestCase
{
    public function testEveryLocaleTranslatesTheSameKeysWithTheSamePlaceholders(): void
    {
        $loader = new XliffFileLoader();
        $directory = \dirname(__DIR__, 2).'/translations';
        $french = $loader->load($directory.'/ogmdev_infinite_listing.fr.xlf', 'fr', 'ogmdev_infinite_listing')->all('ogmdev_infinite_listing');
        $english = $loader->load($directory.'/ogmdev_infinite_listing.en.xlf', 'en', 'ogmdev_infinite_listing')->all('ogmdev_infinite_listing');

        self::assertSame(array_keys($french), array_keys($english));
        foreach ($french as $key => $message) {
            $translation = $english[$key];
            self::assertIsString($message);
            self::assertIsString($translation);
            preg_match_all('/%\w+%/', $message, $frenchPlaceholders);
            preg_match_all('/%\w+%/', $translation, $englishPlaceholders);
            self::assertEqualsCanonicalizing(array_unique($frenchPlaceholders[0]), array_unique($englishPlaceholders[0]), $key);
        }
    }
}
