<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\AST\ArithmeticExpression;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * @internal
 */
final class RowFunction extends FunctionNode
{
    public const string NAME = 'INFINITE_LISTING_ROW';

    /** @var list<ArithmeticExpression> */
    private array $values = [];

    public static function seeksIndex(EntityManagerInterface $entityManager): bool
    {
        $platform = $entityManager->getConnection()->getDatabasePlatform();

        return ($platform instanceof PostgreSQLPlatform || $platform instanceof SQLitePlatform)
            && self::class === $entityManager->getConfiguration()->getCustomStringFunction(self::NAME);
    }

    /**
     * @param non-empty-list<string> $expressions
     */
    public static function dql(array $expressions): string
    {
        return \sprintf('%s(%s)', self::NAME, implode(', ', $expressions));
    }

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->values[] = $parser->ArithmeticExpression();
        while ($parser->getLexer()->isNextToken(TokenType::T_COMMA)) {
            $parser->match(TokenType::T_COMMA);
            $this->values[] = $parser->ArithmeticExpression();
        }
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    public function getSql(SqlWalker $sqlWalker): string
    {
        return '('.implode(', ', array_map($sqlWalker->walkArithmeticExpression(...), $this->values)).')';
    }
}
