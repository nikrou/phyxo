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

namespace Phyxo;

use App\Entity\Config;
use App\Enum\ConfEnum;
use App\Repository\ConfigRepository;
use ArrayAccess;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Exception;

/**
 * The configuration of Phyxo, kept in database.
 *
 * Do not allow direct save via ArrayAccess::offsetSet because type cannot be retrieved
 *
 * @implements ArrayAccess<string, mixed>
 */
class Conf implements ArrayAccess
{
    /** @var array<string, mixed> */
    private array $values = [];

    public function __construct(private readonly ConfigRepository $configRepository)
    {
    }

    /**
     * Replaces the values in memory with the ones in database.
     */
    public function loadFromDB(): void
    {
        try {
            $configs = $this->configRepository->findAll();
        } catch (TableNotFoundException) {
            // no schema yet (the console on an empty database, a test database being reset): no parameter in database
            return;
        }

        $this->values = [];
        foreach ($configs as $config) {
            $this->values[$config->getParam()] = $this->dbToConf($config->getValue(), $config->getType());
        }
    }

    /**
     * Add or update a config parameter.
     */
    public function addOrUpdateParam(string $param, mixed $value, ConfEnum $type = ConfEnum::STRING): void
    {
        $config = $this->configRepository->findOneBy(['param' => $param]);
        if (is_null($config)) {
            $config = new Config();
            $config->setParam($param);
        }

        $config->setValue($this->confToDb($value, $type));
        $config->setType($type);

        $this->configRepository->addOrUpdateConfig($config);

        $this->values[$param] = $value;
    }

    public function dbToConf(?string $value, ConfEnum $type = ConfEnum::STRING): mixed
    {
        if (is_null($value)) {
            return null;
        } elseif ($type === ConfEnum::BOOLEAN) {
            return $value === 'true';
        } elseif ($type === ConfEnum::INTEGER) {
            return (int) $value;
        } elseif ($type === ConfEnum::JSON) {
            return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } elseif ($type === ConfEnum::BASE64) {
            return unserialize(base64_decode($value));
        }

        return $value;
    }

    protected function confToDb(mixed $value, ConfEnum $type = ConfEnum::STRING): ?string
    {
        if (is_null($value)) {
            return null;
        } elseif ($type === ConfEnum::BOOLEAN) {
            return ($value === true) ? 'true' : 'false';
        } elseif ($type === ConfEnum::BASE64) {
            return base64_encode(serialize($value));
        } elseif ($type === ConfEnum::JSON || is_array($value) || is_object($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR);
        }

        return $value;
    }

    public function offsetExists(mixed $param): bool
    {
        return array_key_exists($param, $this->values);
    }

    public function offsetGet(mixed $param): mixed
    {
        return $this->values[$param] ?? null;
    }

    public function offsetSet(mixed $param, mixed $value): void
    {
        throw new Exception('Use Conf::addOrUpdateParam method');
    }

    public function offsetUnset(mixed $param): void
    {
        if (isset($this[$param])) {
            $this->deleteParam($param);
        }
    }

    /**
     * Delete one or more config parameters.
     *
     * @param string|string[] $params
     */
    protected function deleteParam(string|array $params): void
    {
        if (!is_array($params)) {
            $params = [$params];
        }

        if ($params === []) {
            return;
        }

        $this->configRepository->delete($params);

        foreach ($params as $param) {
            unset($this->values[$param]);
        }
    }
}
