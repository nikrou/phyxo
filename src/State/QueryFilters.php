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

namespace App\State;

use ApiPlatform\Validator\Exception\ValidationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Invalid values are reported like the parameter validation of API Platform: a 422 response listing the violations.
 */
final readonly class QueryFilters
{
    /**
     * @param array<string, mixed> $filters
     */
    private function __construct(private array $filters)
    {
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function fromContext(array $context): self
    {
        // API Platform only puts the query in the context for collections
        $request = $context['request'] ?? null;
        $filters = $context['filters'] ?? ($request instanceof Request ? $request->query->all() : []);
        if (!is_array($filters)) {
            return new self([]);
        }

        $stringKeyed = [];
        foreach ($filters as $name => $value) {
            $stringKeyed[(string) $name] = $value;
        }

        return new self($stringKeyed);
    }

    public function has(string $name): bool
    {
        return isset($this->filters[$name]) && $this->filters[$name] !== '';
    }

    public function getInt(string $name, int $min = 0): ?int
    {
        if (!$this->has($name)) {
            return null;
        }

        $value = $this->filters[$name];
        if (!is_scalar($value) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min]]) === false) {
            throw self::invalid($name, sprintf('Query parameter "%s" must be an integer greater than or equal to %d.', $name, $min));
        }

        return (int) $value;
    }

    public function getBool(string $name): bool
    {
        if (!$this->has($name)) {
            return false;
        }

        $value = $this->filters[$name];
        $bool = is_scalar($value) ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;
        if ($bool === null) {
            throw self::invalid($name, sprintf('Query parameter "%s" must be a boolean.', $name));
        }

        return $bool;
    }

    /**
     * @return list<int>
     */
    public function getIntList(string $name): array
    {
        if (!$this->has($name)) {
            return [];
        }

        $values = $this->filters[$name];
        $values = is_array($values) ? $values : [$values];
        $ints = [];
        foreach ($values as $value) {
            if (!is_scalar($value) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw self::invalid($name, sprintf('Query parameter "%s" must be a list of positive integers.', $name));
            }

            $ints[] = (int) $value;
        }

        return array_values(array_unique($ints));
    }

    /**
     * @param list<string> $allowed
     */
    public function getString(string $name, array $allowed = []): ?string
    {
        if (!$this->has($name)) {
            return null;
        }

        $value = $this->filters[$name];
        if (!is_string($value) || ($allowed !== [] && !in_array(strtolower($value), $allowed, true))) {
            throw self::invalid($name, $allowed === [] ? sprintf('Query parameter "%s" must be a string.', $name) : sprintf('Query parameter "%s" must be one of: %s.', $name, implode(', ', $allowed)));
        }

        return $allowed === [] ? $value : strtolower($value);
    }

    /**
     * Format: order[property]=asc|desc.
     *
     * @param array<string, string> $fields
     *
     * @return list<array{0: string, 1: string}>
     */
    public function getOrder(array $fields): array
    {
        if (!$this->has('order')) {
            return [];
        }

        $order = $this->filters['order'];
        if (!is_array($order)) {
            throw self::invalid('order', 'Query parameter "order" must look like order[property]=asc.');
        }

        $sorts = [];
        foreach ($order as $property => $direction) {
            $direction = is_string($direction) ? strtoupper($direction) : '';
            if (!isset($fields[$property]) || !in_array($direction, ['ASC', 'DESC'], true)) {
                throw self::invalid('order', sprintf('Invalid sort. Allowed properties: %s; directions: asc, desc.', implode(', ', array_keys($fields))));
            }

            $sorts[] = [$fields[$property], $direction];
        }

        return $sorts;
    }

    private static function invalid(string $name, string $message): ValidationException
    {
        return new ValidationException(new ConstraintViolationList([new ConstraintViolation($message, null, [], null, $name, null)]));
    }
}
