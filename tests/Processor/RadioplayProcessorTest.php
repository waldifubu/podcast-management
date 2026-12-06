<?php

namespace App\Tests\Processor;

use App\Entity\Radioplay;
use App\Enum\StorageType;
use App\Processor\InvalidMediaException;
use App\Processor\RadioplayProcessor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class RadioplayProcessorTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->files, is_file(...)));
    }

    public function testInspectReadsTheDurationAndTheType(): void
    {
        $path = $this->tempFile(self::mp3(200));
        $file = new UploadedFile($path, 'Chapter 1.MP3', 'application/octet-stream', test: true);

        $media = new RadioplayProcessor()->inspect($file);

        self::assertSame('audio/mpeg', $media->mimeType, 'The MIME type comes from the content, not from the client.');
        self::assertSame('mp3', $media->extension);
        self::assertSame('Chapter 1.MP3', $media->originalFilename);
        self::assertSame(filesize($path), $media->sizeInBytes);
        self::assertSame(hash_file('sha256', $path), $media->checksum);
        // 200 frames of 1152 samples at 44100 Hz are 5.2 seconds.
        self::assertSame(5, $media->durationInSeconds);
    }

    public function testCreateEntityBuildsARadioplayWithTheDuration(): void
    {
        $processor = new RadioplayProcessor();
        $media = $processor->inspect(new UploadedFile($this->tempFile(self::mp3(200)), 'a.mp3', test: true));

        $radioplay = $processor->createEntity($media->withStorageKey('radioplays/abc.mp3')->withStorage(StorageType::Local));

        self::assertInstanceOf(Radioplay::class, $radioplay);
        self::assertSame('radioplays/abc.mp3', $radioplay->file->storageKey);
        self::assertSame(5, $radioplay->durationInSeconds);
    }

    public function testTextFileWithAudioExtensionIsRejected(): void
    {
        $file = new UploadedFile($this->tempFile('not audio'), 'a.mp3', 'audio/mpeg', test: true);

        $this->expectException(InvalidMediaException::class);
        $this->expectExceptionMessage('audio file');
        new RadioplayProcessor()->inspect($file);
    }

    public function testImageIsRejected(): void
    {
        $file = new UploadedFile($this->tempFile(CoverProcessorTest::png()), 'a.mp3', 'audio/mpeg', test: true);

        $this->expectException(InvalidMediaException::class);
        new RadioplayProcessor()->inspect($file);
    }

    public function testTooLargeFileIsRejected(): void
    {
        $file = new UploadedFile($this->tempFile(self::mp3(200)), 'a.mp3', test: true);

        $this->expectException(InvalidMediaException::class);
        $this->expectExceptionMessage('larger than');
        new RadioplayProcessor(maxSizeInBytes: 10)->inspect($file);
    }

    public function testFailedUploadIsRejected(): void
    {
        $file = new UploadedFile($this->tempFile(self::mp3(200)), 'a.mp3', error: \UPLOAD_ERR_INI_SIZE, test: true);

        $this->expectException(InvalidMediaException::class);
        new RadioplayProcessor()->inspect($file);
    }

    /**
     * An MP3 of silent frames (MPEG 1 Layer III, 128 kbit/s, 44.1 kHz): each frame has 417 bytes and plays 26 ms.
     */
    public static function mp3(int $frames): string
    {
        return str_repeat("\xFF\xFB\x90\x00".str_repeat("\x00", 413), $frames);
    }

    private function tempFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'radioplay');
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }
}
