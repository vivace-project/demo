<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The upload of a product picture (feature flag product_picture_upload): stored under a name of its own, shown instead
 * of the drawn picture, replaced and removed; a file that is no image is refused, and without the flag the form has no
 * upload and ignores a file sent anyway. The tests use SKU-0921 and leave it without a picture.
 */
final class ProductPictureTest extends DemoWebTestCase
{
    private const SKU = 'SKU-0921';

    private string $files;

    protected function setUp(): void
    {
        parent::setUp();
        $this->files = sys_get_temp_dir() . '/demo-pictures-' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->files);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->files);
        parent::tearDown();
    }

    public function testUploadReplaceAndRemoveAPicture(): void
    {
        $this->logIn('lukas');

        $this->submit($this->picture('site photo.png', 640, 480));
        self::assertResponseRedirects();
        $this->refresh();
        $first = $this->product(self::SKU)->getPictureName();
        self::assertNotNull($first);
        self::assertMatchesRegularExpression('/^\w+\.png$/', $first, 'a name of its own, with the type of the content');
        self::assertFileExists($this->uploads() . '/' . $first);

        $show = $this->client->request('GET', \sprintf('/admin/app/product/%d/show', $this->productId()));
        self::assertSame('/uploads/test/products/' . $first, $show->filter('img.img-fluid')->attr('src'), 'shown instead of the drawn picture');
        $form = $this->client->request('GET', \sprintf('/admin/app/product/%d/edit', $this->productId()));
        self::assertSame('/uploads/test/products/' . $first, $form->filter('.vich-image img')->attr('src'), 'shown in the form');

        $this->submit($this->picture('ladder.jpg', 800, 600));
        self::assertResponseRedirects();
        $this->refresh();
        $second = $this->product(self::SKU)->getPictureName();
        self::assertNotNull($second);
        self::assertMatchesRegularExpression('/^\w+\.jpe?g$/', $second);
        self::assertFileExists($this->uploads() . '/' . $second);
        self::assertFileDoesNotExist($this->uploads() . '/' . $first, 'the replaced picture is deleted');

        $page = $this->client->request('GET', \sprintf('/admin/app/product/%d/edit', $this->productId()));
        $form = $page->selectButton('btn_update_and_edit')->form();
        $form[$this->fieldName($form, '[pictureFile][delete]')]->setValue('1');
        $this->client->submit($form);
        self::assertResponseRedirects();
        $this->refresh();
        self::assertNull($this->product(self::SKU)->getPictureName());
        self::assertFileDoesNotExist($this->uploads() . '/' . $second, 'the removed picture is deleted');
        $show = $this->client->request('GET', \sprintf('/admin/app/product/%d/show', $this->productId()));
        self::assertStringStartsWith('data:image/svg+xml;base64,', (string) $show->filter('img.img-fluid')->attr('src'), 'the drawn picture again');
    }

    public function testAFileThatIsNoImageIsRefused(): void
    {
        $this->logIn('lukas');

        $script = $this->files . '/picture.php';
        file_put_contents($script, '<?php echo "hello";');
        $page = $this->submit($script);
        self::assertResponseIsSuccessful('the form again, not a redirect');
        self::assertStringContainsString('The extension of the file is invalid', $page->text());

        $text = $this->files . '/photo.png';
        file_put_contents($text, 'Not a picture, only a name that says so.');
        $page = $this->submit($text);
        self::assertResponseIsSuccessful('the form again, not a redirect');
        self::assertStringContainsString('The mime type of the file is invalid ("text/plain")', $page->text());

        $this->refresh();
        self::assertNull($this->product(self::SKU)->getPictureName());
        self::assertSame([], glob($this->uploads() . '/*') ?: [], 'nothing is stored');
    }

    public function testWithoutTheFlagTheFormHasNoUploadAndIgnoresAFile(): void
    {
        $this->setEnv('APP_FEATURES', '{"product_picture_upload":false}');
        $this->logIn('lukas');

        $page = $this->client->request('GET', \sprintf('/admin/app/product/%d/edit', $this->productId()));
        self::assertCount(0, $page->filter('input[type="file"]'));
        self::assertStringNotContainsString('Picture', $page->filter('.nav-tabs')->text());

        // a request that sends a file anyway
        $form   = $page->selectButton('btn_update_and_edit')->form();
        $values = $form->getPhpValues();
        $root   = array_key_first(array_filter($values, 'is_array'));
        \assert(\is_string($root));
        $file = new UploadedFile($this->picture('sneaky.png', 64, 48), 'sneaky.png', 'image/png', null, true);
        $this->client->request('POST', $form->getUri(), $values, [$root => ['pictureFile' => ['file' => $file]]]);

        $this->refresh();
        self::assertNull($this->product(self::SKU)->getPictureName());
        self::assertSame([], glob($this->uploads() . '/*') ?: [], 'nothing is stored');
    }

    public function testTheResetRemovesTheUploadedPictures(): void
    {
        (new Filesystem())->dumpFile($this->uploads() . '/left-over.png', 'a picture of a product that the reset replaces');
        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        $command = new CommandTester((new Application($kernel))->find('app:demo:reset'));
        $command->execute([], ['interactive' => false]);

        $command->assertCommandIsSuccessful();
        self::assertDirectoryDoesNotExist($this->uploads());
    }

    private function uploads(): string
    {
        $directory = self::getContainer()->getParameter('app.uploads_directory');
        self::assertIsString($directory);

        return $directory . '/products';
    }

    private function productId(): int
    {
        return (int) $this->product(self::SKU)->getId();
    }

    /**
     * A picture with the given name and size, of the type its extension says.
     */
    private function picture(string $name, int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 11, 140, 120));
        $path = $this->files . '/' . $name;
        self::assertTrue(str_ends_with($name, '.png') ? imagepng($image, $path) : imagejpeg($image, $path));

        return $path;
    }

    /**
     * Sends the product form with the given file as its picture.
     */
    private function submit(string $path): Crawler
    {
        $page  = $this->client->request('GET', \sprintf('/admin/app/product/%d/edit', $this->productId()));
        $form  = $page->selectButton('btn_update_and_edit')->form();
        $field = $form[$this->fieldName($form, '[pictureFile][file]')];
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload($path);

        return $this->client->submit($form);
    }
}
