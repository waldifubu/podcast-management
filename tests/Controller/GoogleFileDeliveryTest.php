<?php

namespace App\Tests\Controller;

use App\Entity\Cover;
use App\Entity\Embeddable\MediaFile;
use App\Enum\StorageType;
use App\StorageProvider\GoogleCloudStorageProvider;
use App\StorageProvider\LocalfileProvider;
use App\StorageProvider\StorageProviderRegistry;
use App\StorageProvider\TeraboxCloudStorageProvider;
use App\Tests\ResetsDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Google\Cloud\Core\Exception\NotFoundException;
use Google\Cloud\Core\Exception\ServiceException;
use Google\Cloud\Storage\Bucket;
use Google\Cloud\Storage\StorageClient;
use Google\Cloud\Storage\StorageObject;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * GET /api/file/{uuid} for covers in the google storage. The Google client is mocked: no network requests.
 */
final class GoogleFileDeliveryTest extends WebTestCase
{
    use ResetsDatabase;

    private const string CONTENT = 'png bytes';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private Cover $cover;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = $this->resetDatabase();
        $this->cover = new Cover(new MediaFile('n2/abc.png', 'Mein Cover.png', 'image/png', \strlen(self::CONTENT), hash('sha256', self::CONTENT), StorageType::Google));
    }

    public function testFileIsStreamedThroughTheApp(): void
    {
        $object = $this->createMock(StorageObject::class);
        $object->expects(self::once())->method('downloadAsStream')->willReturn(Utils::streamFor(self::CONTENT));
        $this->useGoogle($object);

        $this->client->request('GET', '/api/file/'.$this->cover->id);

        $response = $this->client->getResponse();
        self::assertResponseIsSuccessful();
        self::assertSame(self::CONTENT, $this->client->getInternalResponse()->getContent());
        self::assertSame('image/png', $response->headers->get('Content-Type'));
        self::assertSame((string) \strlen(self::CONTENT), $response->headers->get('Content-Length'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('"'.hash('sha256', self::CONTENT).'"', $response->headers->get('ETag'));
        self::assertStringStartsWith('inline; filename=Mein_Cover.png', (string) $response->headers->get('Content-Disposition'));
    }

    /**
     * @return iterable<string, array{string, string, string}> the Range header, the range that Google must get, the body that Google returns
     */
    public static function ranges(): iterable
    {
        yield 'first bytes' => ['bytes=0-2', 'bytes=0-2', 'png'];
        yield 'middle' => ['bytes=2-4', 'bytes=2-4', 'g b'];
        yield 'open end' => ['bytes=5-', 'bytes=5-8', 'ytes'];
        yield 'suffix' => ['bytes=-3', 'bytes=6-8', 'tes'];
        yield 'end after the file is cut' => ['bytes=7-99', 'bytes=7-8', 'es'];
    }

    #[DataProvider('ranges')]
    public function testRangeIsPassedToGoogleAndAnswered206(string $header, string $googleRange, string $body): void
    {
        $object = $this->createMock(StorageObject::class);
        $object->expects(self::once())->method('downloadAsStream')
            ->with(['restOptions' => ['headers' => ['Range' => $googleRange]]])
            ->willReturn(Utils::streamFor($body));
        $this->useGoogle($object);

        $this->client->request('GET', '/api/file/'.$this->cover->id, server: ['HTTP_RANGE' => $header]);

        $response = $this->client->getResponse();
        self::assertResponseStatusCodeSame(206);
        self::assertSame($body, $this->client->getInternalResponse()->getContent());
        self::assertSame((string) \strlen($body), $response->headers->get('Content-Length'));
        [$first, $last] = explode('-', substr($googleRange, 6));
        self::assertSame(\sprintf('bytes %s-%s/%d', $first, $last, \strlen(self::CONTENT)), $response->headers->get('Content-Range'));
        self::assertSame('bytes', $response->headers->get('Accept-Ranges'));
    }

    public function testRangeOutsideTheFileAnswers416WithoutDownloading(): void
    {
        $object = $this->createMock(StorageObject::class);
        $object->expects(self::never())->method('downloadAsStream');
        $this->useGoogle($object);

        foreach (['bytes=9-', 'bytes=20-30', 'bytes=-0'] as $header) {
            $this->client->request('GET', '/api/file/'.$this->cover->id, server: ['HTTP_RANGE' => $header]);

            self::assertResponseStatusCodeSame(416);
            self::assertSame('bytes */'.\strlen(self::CONTENT), $this->client->getResponse()->headers->get('Content-Range'));
        }
    }

    public function testUnsupportedRangeHeadersAreIgnored(): void
    {
        $object = $this->createStub(StorageObject::class);
        $object->method('downloadAsStream')->willReturnCallback(static fn (): mixed => Utils::streamFor(self::CONTENT));
        $this->useGoogle($object);

        foreach (['bytes=0-1,3-4', 'items=0-1', 'bytes=5-2', 'bytes=-'] as $header) {
            $this->client->request('GET', '/api/file/'.$this->cover->id, server: ['HTTP_RANGE' => $header]);

            self::assertResponseStatusCodeSame(200, $header);
            self::assertSame(self::CONTENT, $this->client->getInternalResponse()->getContent());
            self::assertSame('bytes', $this->client->getResponse()->headers->get('Accept-Ranges'));
        }
    }

    public function testRangeWithAnotherIfRangeEtagSendsTheWholeFile(): void
    {
        $object = $this->createStub(StorageObject::class);
        $object->method('downloadAsStream')->willReturn(Utils::streamFor(self::CONTENT));
        $this->useGoogle($object);

        $this->client->request('GET', '/api/file/'.$this->cover->id, server: ['HTTP_RANGE' => 'bytes=0-2', 'HTTP_IF_RANGE' => '"old"']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(self::CONTENT, $this->client->getInternalResponse()->getContent());
    }

    public function testMatchingEtagAnswers304WithoutDownloading(): void
    {
        $object = $this->createMock(StorageObject::class);
        $object->expects(self::never())->method('downloadAsStream');
        $this->useGoogle($object);

        $this->client->request('GET', '/api/file/'.$this->cover->id, server: ['HTTP_IF_NONE_MATCH' => '"'.hash('sha256', self::CONTENT).'"']);

        self::assertResponseStatusCodeSame(304);
    }

    public function testMissingObjectAnswers404(): void
    {
        $object = $this->createStub(StorageObject::class);
        $object->method('downloadAsStream')->willThrowException(new NotFoundException('not found', 404));
        $this->useGoogle($object);

        $this->client->request('GET', '/api/file/'.$this->cover->id);

        self::assertResponseStatusCodeSame(404);
    }

    public function testGoogleErrorAnswers502(): void
    {
        $object = $this->createStub(StorageObject::class);
        $object->method('downloadAsStream')->willThrowException(new ServiceException('{"error": "invalid_grant", "error_description": "Bad Request"}', 400));
        $this->useGoogle($object);

        $this->client->request('GET', '/api/file/'.$this->cover->id);

        self::assertResponseStatusCodeSame(502);
    }

    public function testSignedUrlRedirectWhenEnabled(): void
    {
        $object = $this->createStub(StorageObject::class);
        $object->method('signedUrl')->willReturn('https://storage.googleapis.com/signed');
        $this->useGoogle($object, signedUrls: true);

        $this->client->request('GET', '/api/file/'.$this->cover->id);

        self::assertResponseRedirects('https://storage.googleapis.com/signed');
    }

    public function testSignedUrlWithoutSigningKeyAnswersAClearError(): void
    {
        $object = $this->createStub(StorageObject::class);
        $object->method('signedUrl')->willThrowException(new \RuntimeException('Credentials fetcher does not implement Google\Auth\SignBlobInterface'));
        $this->useGoogle($object, signedUrls: true);

        $this->client->request('GET', '/api/file/'.$this->cover->id);

        self::assertResponseStatusCodeSame(500);
        self::assertStringContainsString('GOOGLE_SIGNED_URLS=0', (string) $this->client->getResponse()->getContent());
    }

    private function useGoogle(StorageObject $object, bool $signedUrls = false): void
    {
        $bucket = $this->createStub(Bucket::class);
        $bucket->method('object')->willReturn($object);
        $client = $this->createStub(StorageClient::class);
        $client->method('bucket')->willReturn($bucket);

        static::getContainer()->set(StorageProviderRegistry::class, new StorageProviderRegistry(
            new LocalfileProvider(sys_get_temp_dir()),
            new GoogleCloudStorageProvider($client, 'podcast-media', signedUrls: $signedUrls),
            new TeraboxCloudStorageProvider(),
        ));

        // Persist after replacing the registry: the flush starts MediaFileCleaner, which needs the registry.
        $this->entityManager->persist($this->cover);
        $this->entityManager->flush();
    }
}
