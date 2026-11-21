<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Support;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\ParentNode;

final readonly class Html
{
    public static function parse(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString(str_starts_with(ltrim($html), '<!DOCTYPE') ? $html : '<!DOCTYPE html><html><body>'.$html.'</body></html>', \LIBXML_NOERROR);
    }

    public static function templateContent(Element $template): HTMLDocument
    {
        $content = $template->innerHTML;

        return self::parse(str_starts_with(ltrim($content), '<tr') ? '<table><tbody>'.$content.'</tbody></table>' : $content);
    }

    public static function one(ParentNode $node, string $selector): Element
    {
        return $node->querySelector($selector) ?? throw new \LogicException(\sprintf('Nothing matches "%s".', $selector));
    }

    /**
     * @return list<string>
     */
    public static function ids(ParentNode $node, string $selector): array
    {
        $ids = [];
        foreach ($node->querySelectorAll($selector) as $element) {
            $ids[] = (string) $element->getAttribute('id');
        }

        return $ids;
    }
}
