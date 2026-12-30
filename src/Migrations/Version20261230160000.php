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

namespace App\Migrations;

use App\Doctrine\Migrations\AbstractPhyxoMigration;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Before 6.0, the watermarks sent by the admin were in local/watermarks, the last use of the local directory.
 * The original files are kept: the maintainer of the gallery can delete the local directory.
 */
final class Version20261230160000 extends AbstractPhyxoMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Move the watermarks to the upload directory';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $this->copyFiles($this->getRootProjectDir() . '/local/watermarks', $this->getRootProjectDir() . '/upload/watermarks');
        $this->replaceDirectory('local/watermarks/', 'upload/watermarks/');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->replaceDirectory('upload/watermarks/', 'local/watermarks/');
    }

    private function copyFiles(string $from, string $to): void
    {
        $fs = new Filesystem();
        foreach (glob($from . '/*.png') ?: [] as $file) {
            $target = $to . '/' . basename($file);
            if ($fs->exists($target)) {
                continue;
            }

            try {
                $fs->copy($file, $target);
            } catch (IOException $exception) {
                $this->warnIf(true, sprintf('Copy "%s" to "%s" by hand: %s', $file, $to, $exception->getMessage()));
            }
        }
    }

    /**
     * The value is changed without unserialize(), so that this migration does not depend on the current classes.
     */
    private function replaceDirectory(string $from, string $to): void
    {
        $value = $this->connection->fetchOne(sprintf("SELECT value FROM %s WHERE param = 'derivatives'", $this->table('config')));
        $serialized = is_string($value) ? base64_decode($value, true) : false;
        if ($serialized === false) {
            return;
        }

        $changed = (string) preg_replace_callback(
            sprintf('#s:\d+:"%s(.*?)";#s', preg_quote($from, '#')),
            static fn (array $matches): string => sprintf('s:%d:"%s";', strlen($to . $matches[1]), $to . $matches[1]),
            $serialized
        );
        if ($changed !== $serialized) {
            $this->addSql(sprintf("UPDATE %s SET value = ? WHERE param = 'derivatives'", $this->table('config')), [base64_encode($changed)]);
        }
    }
}
