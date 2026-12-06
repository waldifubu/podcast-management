<?php

namespace App\StorageProvider;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Stores media files at TeraBox through the Node service terabox-api.js (default http://127.0.0.1:3100). Delivery: /t/.
 */
final class TeraboxCloudStorageProvider extends AbstractNodeServiceStorageProvider
{
    public function __construct(
        ?HttpClientInterface $httpClient = null,
        #[Autowire('%env(default::TERABOX_API_URL)%')]
        ?string $apiUrl = null,
        #[Autowire('%env(default::TERABOX_API_KEY)%')]
        ?string $apiKey = null,
        #[Autowire('%env(default::TERABOX_SIGNING_KEY)%')]
        ?string $signingKey = null,
        #[Autowire('%env(default::TERABOX_PUBLIC_BASE_URL)%')]
        ?string $publicBaseUrl = null,
        LoggerInterface $logger = new NullLogger(),
    ) {
        parent::__construct($httpClient, $apiUrl, $apiKey, $signingKey, $publicBaseUrl, $logger);
    }

    protected function serviceName(): string
    {
        return 'TeraBox';
    }

    protected function envPrefix(): string
    {
        return 'TERABOX';
    }

    protected function deliveryPrefix(): string
    {
        return 't';
    }

    protected function defaultApiUrl(): string
    {
        return 'http://127.0.0.1:3100';
    }
}
