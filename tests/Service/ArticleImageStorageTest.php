<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ArticleImageStorage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ArticleImageStorageTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/article-image-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testValidImagesUseARandomFilenameAndAnExtensionBasedOnTheirActualType(): void
    {
        $source = $this->directory.'/upload';
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
        file_put_contents($source, $png);

        $name = (new ArticleImageStorage($this->directory))->store(new UploadedFile($source, 'image.php', 'text/x-php', UPLOAD_ERR_OK, true));

        self::assertMatchesRegularExpression('/^[a-f0-9]{24}\.png$/', $name);
        self::assertSame($png, file_get_contents($this->directory.'/'.$name));
    }

    /** @dataProvider invalidImages */
    public function testNonImagesAreRejectedEvenWithAnImageFilenameAndClientMime(string $content): void
    {
        $source = $this->directory.'/upload';
        file_put_contents($source, $content);
        $this->expectException(\InvalidArgumentException::class);

        (new ArticleImageStorage($this->directory))->store(new UploadedFile($source, 'image.jpg', 'image/jpeg', UPLOAD_ERR_OK, true));
    }

    public static function invalidImages(): array
    {
        return [
            'php' => ['<?php /* benign audit marker */ ?>'],
            'html' => ['<html><script>window.audit = 1</script></html>'],
            'svg' => ['<svg xmlns="http://www.w3.org/2000/svg" onload="window.audit=1"></svg>'],
            'empty' => [''],
        ];
    }

    public function testOversizedFilesAreRejected(): void
    {
        $source = $this->directory.'/upload';
        file_put_contents($source, str_repeat('a', 8 * 1024 * 1024 + 1));
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('8 MB');

        (new ArticleImageStorage($this->directory))->store(new UploadedFile($source, 'image.jpg', 'image/jpeg', UPLOAD_ERR_OK, true));
    }
}
