<?php

namespace App\Tests\StorageProvider;

use App\StorageProvider\GoogleCloudStorageProvider;
use Google\Cloud\Core\Exception\FailedPreconditionException;
use Google\Cloud\Core\Exception\NotFoundException;
use Google\Cloud\Core\Exception\ServiceException;
use Google\Cloud\Storage\Bucket;
use Google\Cloud\Storage\StorageClient;
use Google\Cloud\Storage\StorageObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Uses mocks of the Google client: the tests make no network requests.
 */
final class GoogleCloudStorageProviderTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'gcs');
        file_put_contents($this->file, 'image content');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testStoreFileStreamsTheFile(): void
    {
        $object = $this->createStub(StorageObject::class);
        $object->method('name')->willReturn('covers/test/abc.png');
        $object->method('info')->willReturn(['size' => '13']);

        $bucket = $this->createMock(Bucket::class);
        $bucket->expects(self::once())->method('upload')->with(
            self::callback(static fn ($data): bool => \is_resource($data)),
            self::callback(static function (array $options): bool {
                self::assertSame('covers/test/abc.png', $options['name']);
                self::assertSame('image/png', $options['metadata']['contentType']);
                self::assertSame('My Cover.png', $options['metadata']['metadata']['originalFilename']);

                return true;
            }),
        )->willReturn($object);

        $stored = $this->provider($bucket)->storeFile(new UploadedFile($this->file, 'My Cover.png', 'image/png', test: true), 'covers/test/abc.png', 'image/png');

        self::assertSame('covers/test/abc.png', $stored->storageKey);
        self::assertSame(13, $stored->sizeInBytes);
    }

    public function testExistingObjectIsAConflict(): void
    {
        $bucket = $this->createStub(Bucket::class);
        $bucket->method('upload')->willThrowException(new FailedPreconditionException('precondition failed', 412));

        $this->expectException(ConflictHttpException::class);
        $this->store($this->provider($bucket));
    }

    public function testGoogleErrorBecomesBadGateway(): void
    {
        $bucket = $this->createStub(Bucket::class);
        $bucket->method('upload')->willThrowException(new ServiceException('backend error', 503));

        try {
            $this->store($this->provider($bucket));
            self::fail('An exception was expected.');
        } catch (HttpException $exception) {
            self::assertSame(502, $exception->getStatusCode());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function googleErrors(): iterable
    {
        yield 'storage api' => ['{"error": {"code": 403, "message": "No access.", "errors": [{"reason": "forbidden"}]}}', 'forbidden: No access.'];
        yield 'oauth' => ['{"error": "invalid_grant", "error_description": "Bad Request"}', 'invalid_grant: Bad Request'];
        yield 'transport' => ['cURL error 60: SSL certificate problem', 'cURL error 60: SSL certificate problem'];
    }

    #[DataProvider('googleErrors')]
    public function testErrorReasonIsLoggedAndShownInDebugMode(string $googleMessage, string $reason): void
    {
        $bucket = $this->createStub(Bucket::class);
        $bucket->method('upload')->willThrowException(new ServiceException($googleMessage, 400));
        $logger = new class extends AbstractLogger {
            /** @var list<array<string, mixed>> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = $context;
            }
        };
        $client = $this->createStub(StorageClient::class);
        $client->method('bucket')->willReturn($bucket);

        try {
            $this->store(new GoogleCloudStorageProvider($client, 'podcast-media', $logger, debug: true));
            self::fail('An exception was expected.');
        } catch (HttpException $exception) {
            self::assertSame(502, $exception->getStatusCode());
            self::assertStringEndsWith($reason, $exception->getMessage());
        }
        self::assertSame($reason, $logger->records[0]['reason']);
        self::assertSame('covers/test/abc.png', $logger->records[0]['storage_key']);
    }

    public function testDeleteFileIgnoresAMissingObject(): void
    {
        $object = $this->createMock(StorageObject::class);
        $object->expects(self::once())->method('delete')->willThrowException(new NotFoundException('not found', 404));
        $bucket = $this->createStub(Bucket::class);
        $bucket->method('object')->willReturn($object);

        $this->provider($bucket)->deleteFile('covers/test/abc.png');
    }

    public function testSignedUrlIsShortLived(): void
    {
        $expires = new \DateTimeImmutable('+15 minutes');
        $object = $this->createMock(StorageObject::class);
        $object->expects(self::once())->method('signedUrl')->with($expires, ['version' => 'v4'])->willReturn('https://storage.googleapis.com/signed');
        $bucket = $this->createMock(Bucket::class);
        $bucket->expects(self::once())->method('object')->with('covers/test/abc.png')->willReturn($object);

        self::assertSame('https://storage.googleapis.com/signed', $this->provider($bucket)->signedUrl('covers/test/abc.png', $expires));
    }

    public function testMissingBucketNameAnswers501WithoutCallingGoogle(): void
    {
        $client = $this->createMock(StorageClient::class);
        $client->expects(self::never())->method('bucket');

        try {
            new GoogleCloudStorageProvider($client, '')->deleteFile('covers/a.png');
            self::fail('An exception was expected.');
        } catch (HttpException $exception) {
            self::assertSame(501, $exception->getStatusCode());
        }
    }

    private function provider(Bucket $bucket): GoogleCloudStorageProvider
    {
        $client = $this->createMock(StorageClient::class);
        $client->expects(self::once())->method('bucket')->with('podcast-media')->willReturn($bucket);

        return new GoogleCloudStorageProvider($client, 'podcast-media');
    }

    private function store(GoogleCloudStorageProvider $provider): void
    {
        $provider->storeFile(new UploadedFile($this->file, 'My Cover.png', 'image/png', test: true), 'covers/test/abc.png', 'image/png');
    }
}
