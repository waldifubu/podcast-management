<?php

namespace App\StorageProvider;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Stores media files at Filen through the Node service filen-api.js (default http://127.0.0.1:3101). Delivery: /f/.
 * The service answers 201 (stored), 409 (name exists) and 422 (wrong checksum or empty file). A delete moves the file to the Filen trash.
 */
final class FilenCloudStorageProvider extends AbstractNodeServiceStorageProvider
{
    public function __construct(
        ?HttpClientInterface $httpClient = null,
        #[Autowire('%env(default::FILEN_API_URL)%')]
        ?string $apiUrl = null,
        #[Autowire('%env(default::FILEN_API_KEY)%')]
        ?string $apiKey = null,
        #[Autowire('%env(default::FILEN_SIGNING_KEY)%')]
        ?string $signingKey = null,
        #[Autowire('%env(default::FILEN_PUBLIC_BASE_URL)%')]
        ?string $publicBaseUrl = null,
        LoggerInterface $logger = new NullLogger(),
    ) {
        parent::__construct($httpClient, $apiUrl, $apiKey, $signingKey, $publicBaseUrl, $logger);
    }

    protected function serviceName(): string
    {
        return 'Filen';
    }

    protected function envPrefix(): string
    {
        return 'FILEN';
    }

    protected function deliveryPrefix(): string
    {
        return 'f';
    }

    protected function defaultApiUrl(): string
    {
        return 'http://127.0.0.1:3101';
    }
}
