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

namespace App\Tests\Update;

/**
 * ZipArchive refuses the dangerous entry names that the tests need.
 */
final class ZipBuilder
{
    /**
     * @param array<string, string> $files
     */
    public static function create(string $path, array $files): string
    {
        $data = '';
        $centralDirectory = '';
        foreach ($files as $name => $content) {
            $offset = strlen($data);
            $crc = crc32($content);
            $size = strlen($content);
            $header = pack('vvvvvVVVvv', 20, 0, 0, 0, 0x21, $crc, $size, $size, strlen($name), 0);
            $data .= "PK\x03\x04" . $header . $name . $content;
            $centralDirectory .= "PK\x01\x02" . pack('vvvvvvVVVvvvvvVV', 20, 20, 0, 0, 0, 0x21, $crc, $size, $size, strlen($name), 0, 0, 0, 0, str_ends_with($name, '/') ? 0x10 : 0, $offset) . $name;
        }

        $end = "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($centralDirectory), strlen($data), 0);
        file_put_contents($path, $data . $centralDirectory . $end);

        return $path;
    }
}
