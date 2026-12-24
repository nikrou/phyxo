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

namespace App\Tests\DataMapper;

use App\DataMapper\TagMapper;
use App\Entity\Image;
use App\Entity\ImageTag;
use App\Entity\User;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class TagMapperTest extends KernelTestCase
{
    use Factories;
    use GalleryFixturesTrait;
    use ResetDatabase;

    private User $john;
    private Image $sunset;
    private Image $harbour;
    private TagMapper $tagMapper;

    protected function setUp(): void
    {
        $this->john = $this->createUser('john');
        $travels = $this->createAlbum('Travels');
        $this->sunset = $this->createImage('Sunset', [$travels]);
        $this->harbour = $this->createImage('Harbour', [$travels]);

        /** @var TagMapper $tagMapper */
        $tagMapper = static::getContainer()->get(TagMapper::class);
        $this->tagMapper = $tagMapper;
    }

    public function testEachImageGetsOnlyItsOwnTags(): void
    {
        $beach = (int) $this->createTag('Beach', [])->getId();
        $boat = (int) $this->createTag('Boat', [])->getId();
        $sea = (int) $this->createTag('Sea', [])->getId();

        $this->setTagsOf([
            (int) $this->sunset->getId() => [$beach, $sea],
            (int) $this->harbour->getId() => [$boat, $sea],
        ]);

        $this->assertSame(['Beach', 'Sea'], $this->tagNames($this->sunset));
        $this->assertSame(['Boat', 'Sea'], $this->tagNames($this->harbour));
    }

    public function testPreviousTagsAreReplaced(): void
    {
        $this->createTag('Beach', [$this->sunset]);
        $sea = (int) $this->createTag('Sea', [])->getId();

        $this->setTagsOf([(int) $this->sunset->getId() => [$sea], (int) $this->harbour->getId() => []]);

        $this->assertSame(['Sea'], $this->tagNames($this->sunset));
        $this->assertSame([], $this->tagNames($this->harbour));
    }

    /**
     * @param array<int, list<int>> $tagIdsByImageId
     */
    private function setTagsOf(array $tagIdsByImageId): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->clear();
        $john = $entityManager->find(User::class, $this->john->getId());
        $this->assertInstanceOf(User::class, $john);

        $this->tagMapper->setTagsOf($tagIdsByImageId, $john);
    }

    /**
     * @return list<string>
     */
    private function tagNames(Image $image): array
    {
        $entityManager = $this->getEntityManager();
        $entityManager->clear();

        $names = [];
        foreach ($entityManager->getRepository(ImageTag::class)->findBy(['image' => $image->getId()]) as $imageTag) {
            $names[] = (string) $imageTag->getTag()?->getName();
        }
        sort($names);

        return $names;
    }
}
