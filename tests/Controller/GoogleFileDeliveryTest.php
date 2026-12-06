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
