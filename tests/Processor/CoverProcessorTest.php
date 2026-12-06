<?php

namespace App\Tests\Processor;

use App\Entity\Cover;
use App\Enum\StorageType;
use App\Processor\CoverProcessor;
use App\Processor\InvalidMediaException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class CoverProcessorTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->files, is_file(...)));
    }

    public function testInspectReadsTheImageData(): void
    {
        $path = $this->tempFile(self::png());
        $file = new UploadedFile($path, 'My Cover.PNG', 'application/octet-stream', test: true);

        $media = new CoverProcessor()->inspect($file);

        self::assertSame('image/png', $media->mimeType, 'The MIME type comes from the content, not from the client.');
        self::assertSame('png', $media->extension);
        self::assertSame('My Cover.PNG', $media->originalFilename);
        self::assertSame(filesize($path), $media->sizeInBytes);
        self::assertSame(hash_file('sha256', $path), $media->checksum);
        self::assertSame(3, $media->width);
        self::assertSame(2, $media->height);
    }

    public function testCreateEntityBuildsACover(): void
    {
        $processor = new CoverProcessor();
        $media = $processor->inspect(new UploadedFile($this->tempFile(self::png()), 'cover.png', test: true));

        $cover = $processor->createEntity($media->withStorageKey('covers/2026/12/abc.png')->withStorage(StorageType::Local));

        self::assertInstanceOf(Cover::class, $cover);
        self::assertSame('covers/2026/12/abc.png', $cover->file->storageKey);
        self::assertSame('image/png', $cover->file->mimeType);
        self::assertSame(3, $cover->width);
        self::assertSame(2, $cover->height);
    }

    public function testTextFileWithImageExtensionIsRejected(): void
    {
        $file = new UploadedFile($this->tempFile('<?php echo "not an image";'), 'cover.jpg', 'image/jpeg', test: true);

        $this->expectException(InvalidMediaException::class);
        $this->expectExceptionMessage('JPEG or PNG');
        new CoverProcessor()->inspect($file);
    }

    public function testTooLargeFileIsRejected(): void
    {
        $file = new UploadedFile($this->tempFile(self::png()), 'cover.png', test: true);

        $this->expectException(InvalidMediaException::class);
        $this->expectExceptionMessage('larger than');
        new CoverProcessor(maxSizeInBytes: 10)->inspect($file);
    }

    public function testFailedUploadIsRejected(): void
    {
        $file = new UploadedFile($this->tempFile(self::png()), 'cover.png', error: \UPLOAD_ERR_INI_SIZE, test: true);

        $this->expectException(InvalidMediaException::class);
        new CoverProcessor()->inspect($file);
    }

    /** A PNG image of 3 x 2 pixels. */
    public static function png(): string
    {
        $image = "\x89PNG\r\n\x1a\n";
        $chunk = static fn (string $type, string $data): string => pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $image .= $chunk('IHDR', pack('NNCCCCC', 3, 2, 8, 2, 0, 0, 0));
        $image .= $chunk('IDAT', gzcompress(str_repeat("\x00".str_repeat("\xff\x00\x00", 3), 2)));

        return $image.$chunk('IEND', '');
    }

    private function tempFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cover');
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }
}
