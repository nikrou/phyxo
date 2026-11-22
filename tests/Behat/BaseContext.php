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

namespace App\Tests\Behat;

use Behat\Behat\Context\Context;
use Behat\Mink\Element\NodeElement;
use Behat\Mink\Exception\ExpectationException;
use Behat\MinkExtension\Context\RawMinkContext;
use Exception;

/**
 * @method getPage()
 * @method findLink(string $locator)
 * @method visit(string $url)
 * @method fillField(string $locator, string $value)
 * @method findField(string $locator)
 * @method checkField(string $locator)
 * @method pressButton(string $locator)
 */
abstract class BaseContext extends RawMinkContext implements Context
{
    public function findByDataTestid(string $data_id, ?NodeElement $parent = null): NodeElement
    {
        if (!$parent instanceof NodeElement) {
            $parent = $this->getSession()->getPage();
        }

        $element = $parent->find('css', sprintf('*[data-testid="%s"]', $data_id));

        if ($element === null) {
            throw new Exception(sprintf('Element with data-testid="%s" not found', $data_id));
        }

        return $element;
    }

    protected function throwExpectationException(string $message): void
    {
        throw new ExpectationException($message, $this->getSession());
    }
}
