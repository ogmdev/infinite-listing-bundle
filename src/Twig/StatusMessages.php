<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Twig;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * @internal
 */
final readonly class StatusMessages
{
    private const string DOMAIN = 'ogmdev_infinite_listing';
    private const array COUNT_PER_PLURAL_CATEGORY_OF_CLDR = [0, 1, 2, 3, 5, 6, 7, 11, 21, 100, 1_000_000];

    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * @return array{loaded: array{forms: list<string>, formOfCount: array<int, int>}, loadedOf: array{forms: list<string>, formOfCount: array<int, int>}}
     */
    #[AsTwigFunction('infinite_listing_status_messages')]
    public function pluralForms(): array
    {
        return [
            'loaded' => $this->pluralFormsOf('status.loaded'),
            'loadedOf' => $this->pluralFormsOf('status.loaded_of'),
        ];
    }

    /**
     * @return array{forms: list<string>, formOfCount: array<int, int>}
     */
    private function pluralFormsOf(string $message): array
    {
        $forms = [];
        $formOfCount = [];
        foreach (self::COUNT_PER_PLURAL_CATEGORY_OF_CLDR as $count) {
            $form = $this->translator->trans($message, ['%count%' => $count], self::DOMAIN);
            $known = array_search($form, $forms, true);
            if (false === $known) {
                $forms[] = $form;
                $known = array_key_last($forms);
            }
            $formOfCount[$count] = $known;
        }

        return ['forms' => $forms, 'formOfCount' => $formOfCount];
    }
}
