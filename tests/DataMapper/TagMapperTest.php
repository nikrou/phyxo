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
use App\Entity\User;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class TagMapperTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    public function testEachImageGetsItsOwnTags(): void
    {
        $userId = $this->createUser('john')->getId();
        $beach = $this->createImage('Beach', []);
        $mountain = $this->createImage('Mountain', []);
        $this->createTag('Old', [$beach]);
        [$sea, $snow, $sun] = [$this->createTag('Sea', []), $this->createTag('Snow', []), $this->createTag('Sun', [])];
        $this->getEntityManager()->clear();
        $user = $this->getEntityManager()->find(User::class, $userId);
        $this->assertInstanceOf(User::class, $user);

        /** @var TagMapper $tagMapper */
        $tagMapper = static::getContainer()->get(TagMapper::class);
        $tagMapper->setTagsOf([
            (int) $beach->getId() => [(int) $sea->getId(), (int) $sun->getId()],
            (int) $mountain->getId() => [(int) $snow->getId(), (int) $sun->getId()],
        ], $user);

        $this->assertSame(['Sea', 'Sun'], $this->getTagNames($beach));
        $this->assertSame(['Snow', 'Sun'], $this->getTagNames($mountain));
    }

    /**
     * @return list<string>
     */
    private function getTagNames(Image $image): array
    {
        $this->getEntityManager()->clear();
        $names = [];
        foreach ($this->getEntityManager()->find(Image::class, $image->getId())?->getImageTags() ?? [] as $imageTag) {
            $names[] = $imageTag->getTag()->getName();
        }

        sort($names);

        return $names;
    }
}
