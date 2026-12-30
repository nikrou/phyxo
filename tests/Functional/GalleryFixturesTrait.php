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

namespace App\Tests\Functional;

use App\Entity\Album;
use App\Entity\Image;
use App\Entity\ImageAlbum;
use App\Entity\ImageTag;
use App\Entity\Tag;
use App\Entity\TagProposal;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Migrations\Version20261230120000;
use App\Tests\Factory\UserFactory;
use DateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Builds a small gallery (users, albums, images, tags) for functional tests.
 */
trait GalleryFixturesTrait
{
    protected function createUser(string $username = 'john', UserStatusType $status = UserStatusType::NORMAL): User
    {
        if ($status !== UserStatusType::GUEST && UserFactory::findBy(['username' => 'guest']) === []) {
            UserFactory::new(['username' => 'guest'])->withUserInfos(['status' => UserStatusType::GUEST])->create();
        }

        return UserFactory::new(['username' => $username])
            ->withUserInfos(['status' => $status])
            ->afterInstantiate(static fn (User $user) => $user->addRole(User::getRoleFromStatus($status)))
            ->create();
    }

    /**
     * The configuration the installer inserts, without which some pages cannot be displayed.
     */
    protected function insertInstallationConfiguration(): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $prefix = $_SERVER['DATABASE_PREFIX'] ?? 'phyxo_';
        /** @var string $projectDir */
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        $sql = (string) file_get_contents($projectDir . '/install/config.sql');
        $sql = preg_replace('/^--.*$/m', '', $sql);
        // ConfigurationStory inserted some of them
        $connection->executeStatement(sprintf('DELETE FROM %sconfig WHERE param IN (?)', $prefix), [array_keys(Version20261230120000::PARAMETERS)], [ArrayParameterType::STRING]);
        foreach (array_filter(array_map(trim(...), explode(";\n", (string) $sql))) as $query) {
            $connection->executeStatement(str_replace('phyxo_', $prefix, rtrim($query, ';')));
        }
    }

    protected function getEntityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        return $entityManager;
    }

    protected function createAlbum(string $name, ?Album $parent = null, string $status = Album::STATUS_PUBLIC, bool $visible = true): Album
    {
        $album = new Album();
        $album->setName($name);
        $album->setParent($parent);
        $album->setStatus($status);
        $album->setVisible($visible);
        $album->setGlobalRank('0');
        $this->getEntityManager()->persist($album);
        $this->getEntityManager()->flush();

        $uppercats = $parent instanceof Album ? $parent->getUppercats() . ',' . $album->getId() : (string) $album->getId();
        $album->setUppercats($uppercats);
        $album->setGlobalRank(str_replace(',', '.', $uppercats));
        $this->getEntityManager()->flush();

        return $album;
    }

    /**
     * @param list<Album> $albums
     */
    protected function createImage(string $name, array $albums, UserPrivacyLevelType $level = UserPrivacyLevelType::DEFAULT): Image
    {
        $file = strtolower(str_replace(' ', '_', $name)) . '.jpg';
        $image = new Image();
        $image->setName($name);
        $image->setFile($file);
        $image->setPath('./upload/2026/01/01/' . $file);
        $image->setWidth(1600);
        $image->setHeight(1200);
        $image->setDateAvailable(new DateTime('2026-01-01 10:00:00'));
        $image->setAddedBy(1);
        $image->setLevel($level);
        $this->getEntityManager()->persist($image);

        foreach ($albums as $album) {
            $imageAlbum = new ImageAlbum();
            $imageAlbum->setImage($image);
            $imageAlbum->setAlbum($album);
            $image->addImageAlbum($imageAlbum);
            $this->getEntityManager()->persist($imageAlbum);
        }

        $this->getEntityManager()->flush();

        return $image;
    }

    /**
     * @param list<Image> $images
     */
    protected function createTag(string $name, array $images, bool $validated = true): Tag
    {
        $tag = new Tag();
        $tag->setName($name);
        $tag->setUrlName(strtolower($name));
        $this->getEntityManager()->persist($tag);

        foreach ($images as $image) {
            if (!$validated) {
                $this->getEntityManager()->persist(TagProposal::addition($image, $tag, null));
                continue;
            }

            $imageTag = new ImageTag();
            $imageTag->setImage($image);
            $imageTag->setTag($tag);
            $this->getEntityManager()->persist($imageTag);
        }

        $this->getEntityManager()->flush();

        return $tag;
    }
}
