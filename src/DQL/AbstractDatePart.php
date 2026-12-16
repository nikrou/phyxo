<?php
/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\DQL;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;
use Override;

/**
 * A part of a date, as an integer: EXTRACT() in MySQL and PostgreSQL, strftime() in SQLite which has no EXTRACT().
 */
abstract class AbstractDatePart extends FunctionNode
{
    /**
     * The parts, as named by EXTRACT(), with their format of strftime().
     */
    private const array SQLITE_FORMATS = ['YEAR' => '%Y', 'MONTH' => '%m', 'DAY' => '%d'];

    public Node|string $date;

    /**
     * The part, as named by EXTRACT(): YEAR, MONTH or DAY.
     *
     * @return 'YEAR'|'MONTH'|'DAY'
     */
    abstract protected function getPart(): string;

    /**
     * SQL of a part of a date, for native queries as well.
     *
     * @param 'YEAR'|'MONTH'|'DAY' $part
     */
    public static function toSql(AbstractPlatform $platform, string $part, string $date): string
    {
        if ($platform instanceof SQLitePlatform) {
            return sprintf("CAST(strftime('%s', %s) AS INTEGER)", self::SQLITE_FORMATS[$part], $date);
        }

        return sprintf('EXTRACT(%s FROM %s)', $part, $date);
    }

    #[Override]
    public function getSql(SqlWalker $sqlWalker): string
    {
        return self::toSql($sqlWalker->getConnection()->getDatabasePlatform(), $this->getPart(), $sqlWalker->walkArithmeticPrimary($this->date));
    }

    #[Override]
    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);

        $this->date = $parser->ArithmeticPrimary();

        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }
}
