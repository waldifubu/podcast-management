<?php

namespace App\Tests\StorageProvider;

use App\StorageProvider\TeraboxCloudStorageProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The provider talks to terabox-api.js. The HTTP client is a mock: no service needed.
 */
final class TeraboxCloudStorageProviderTest extends TestCase
{
    private const string API_KEY = 'api-key-api-key-api-key-api-key-0123';
    private const string SIGNING_KEY = 'signing-key-signing-key-signing-0123';

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->files, is_file(...)));
    }

    public function testUploadSendsTheFileWithKeyAndChecksum(): void
    {
        $seen = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$seen): MockResponse {
            $seen = ['method' => $method, 'url' => $url, 'headers' => $options['normalized_headers'], 'body' => $options['body']];

            return new MockResponse('{"size":5}', ['http_code' => 201]);
        });

        $stored = $this->provider($client)->storeFile($this->upload('audio'), 'radioplays/my-show/a b.mp3', 'audio/mpeg');

        self::assertSame(['radioplays/my-show/a b.mp3', 5], [$stored->storageKey, $stored->sizeInBytes]);
        self::assertSame('PUT', $seen['method']);
        self::assertSame('http://127.0.0.1:3100/files/radioplays/my-show/a%20b.mp3', $seen['url']);
        self::assertContains('Authorization: Bearer '.self::API_KEY, $seen['headers']['authorization']);
        self::assertContains('X-Checksum-Sha256: '.hash('sha256', 'audio'), $seen['headers']['x-checksum-sha256']);
    }

    public function testExistingFileIsAConflict(): void
    {
        $provider = $this->provider(new MockHttpClient(new MockResponse('{"error":"exists"}', ['http_code' => 409])));

        $this->expectException(ConflictHttpException::class);
        $provider->storeFile($this->upload('audio'), 'covers/a.png', 'image/png');
    }

    public function testServiceErrorsBecomeBadGateway(): void
    {
        foreach ([new MockResponse('{"error":"Prüfsumme"}', ['http_code' => 422]), new MockResponse('', ['error' => 'connection refused'])] as $response) {
            try {
                $this->provider(new MockHttpClient($response))->storeFile($this->upload('audio'), 'covers/a.png', 'image/png');
                self::fail('Expected an exception.');
            } catch (HttpException $exception) {
                self::assertSame(502, $exception->getStatusCode());
            }
        }
    }

    public function testDeleteAcceptsAGoneFileAndChecksTheKey(): void
    {
        $methods = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$methods): MockResponse {
            $methods[] = $method;

            return new MockResponse('', ['http_code' => 204]);
        });
        $provider = $this->provider($client);

        $provider->deleteFile('covers/a.png');

        self::assertSame(['DELETE'], $methods);
        $this->expectException(HttpException::class);
        $this->provider(new MockHttpClient(new MockResponse('', ['http_code' => 500])))->deleteFile('covers/a.png');
    }

    public function testWithoutAnApiKeyEverythingAnswers501(): void
    {
        $provider = new TeraboxCloudStorageProvider();

        self::assertFalse($provider->isConfigured());
        foreach ([static fn () => $provider->deleteFile('a/b.png'), fn () => $provider->storeFile($this->upload('x'), 'a/b.png', 'image/png')] as $call) {
            try {
                $call();
                self::fail('Expected an exception.');
            } catch (HttpException $exception) {
                self::assertSame(501, $exception->getStatusCode());
            }
        }
    }

    public function testSignedUrlMatchesTheSignatureOfTheService(): void
    {
        $expires = new \DateTimeImmutable('@1800000000');

        $url = $this->provider(new MockHttpClient())->signedUrl('radioplays/my-show/a b.mp3', $expires);

        $signature = hash_hmac('sha256', "radioplays/my-show/a b.mp3\n1800000000", self::SIGNING_KEY);
        self::assertSame('https://media.example.com/t/radioplays/my-show/a%20b.mp3?exp=1800000000&sig='.$signature, $url);
    }

    public function testSignedUrlFallsBackToTheServiceAddress(): void
    {
        $provider = new TeraboxCloudStorageProvider(null, 'http://127.0.0.1:3100/', self::API_KEY, self::SIGNING_KEY, null);

        self::assertStringStartsWith('http://127.0.0.1:3100/t/covers/a.png?exp=', $provider->signedUrl('covers/a.png', new \DateTimeImmutable('+1 hour')));
    }

    private function provider(MockHttpClient $client): TeraboxCloudStorageProvider
    {
        return new TeraboxCloudStorageProvider($client, null, self::API_KEY, self::SIGNING_KEY, 'https://media.example.com/');
    }

    private function upload(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'tb');
        file_put_contents($path, $content);
        $this->files[] = $path;

        return new UploadedFile($path, 'a.mp3', test: true);
    }
}
