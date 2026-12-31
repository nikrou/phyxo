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

use App\DataMapper\ImageMapper;
use App\Entity\Image;
use App\Enum\ConfEnum;
use App\Tests\Functional\GalleryFixturesTrait;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use Phyxo\Conf;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class ImageMapperTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private string $workingDirectory;
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        // the current directory of a web request is public/, not the project directory
        $this->workingDirectory = (string) getcwd();
        chdir(sys_get_temp_dir());

        $this->directory = 'tests/upload/deletion_' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        chdir($this->workingDirectory);
        new Filesystem()->remove(dirname(__DIR__, 2) . '/' . $this->directory);
        parent::tearDown();
    }

    public function testTheOriginalFileIsDeletedWithThePhoto(): void
    {
        $this->createUser('john');
        $deleted = $this->createImageWithFile('Beach');
        $kept = $this->createImageWithFile('Mountain');

        /** @var ImageMapper $imageMapper */
        $imageMapper = static::getContainer()->get(ImageMapper::class);
        $this->assertSame(1, $imageMapper->deleteElements([(int) $deleted->getId()], true));

        $this->assertFileDoesNotExist($this->getFile('Beach'));
        $this->assertFileExists($this->getFile('Mountain'));
        $this->getEntityManager()->clear();
        $images = $this->getEntityManager()->getRepository(Image::class)->findAll();
        $this->assertSame([$kept->getId()], array_map(static fn (Image $image): ?int => $image->getId(), $images));
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testTheOriginalFileIsKeptWhenTheSettingAsksForIt(bool $neverDelete): void
    {
        $this->createUser('john');
        $image = $this->createImageWithFile('Beach');
        /** @var Conf $conf */
        $conf = static::getContainer()->get(Conf::class);
        $conf->addOrUpdateParam('never_delete_originals', $neverDelete, ConfEnum::BOOLEAN);

        /** @var ImageMapper $imageMapper */
        $imageMapper = static::getContainer()->get(ImageMapper::class);
        $this->assertSame(1, $imageMapper->deleteElements([(int) $image->getId()], true));

        $this->assertSame($neverDelete, is_file($this->getFile('Beach')));
        $this->getEntityManager()->clear();
        $this->assertSame([], $this->getEntityManager()->getRepository(Image::class)->findAll());
    }

    private function createImageWithFile(string $name): Image
    {
        $image = $this->createImage($name, []);
        $image->setPath(sprintf('./%s/%s.jpg', $this->directory, $name));
        $this->getEntityManager()->flush();
        new Filesystem()->copy(__DIR__ . '/../fixtures/media/sample.jpg', $this->getFile($name));

        return $image;
    }

    private function getFile(string $name): string
    {
        return sprintf('%s/%s/%s.jpg', dirname(__DIR__, 2), $this->directory, $name);
    }
}
