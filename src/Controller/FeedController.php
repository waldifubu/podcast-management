<?php

namespace App\Controller;

use App\Entity\Series;
use App\Enum\PublicationStatus;
use App\Feed\RssFeedBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * The RSS feed of a series: a public feed for podcast apps and a download for logged-in editors.
 */
final class FeedController extends AbstractController
{
    /**
     * The public feed. It lists the published episodes of a published series. The URL contains the id, not the slug,
     * so subscriptions survive a new slug. access_control allows GET and HEAD of this URL without a login.
     */
    #[Route('/feed/{id}.xml', name: 'feed', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_GET])]
    public function feed(Series $series, Request $request, RssFeedBuilder $builder): Response
    {
        if (PublicationStatus::Published !== $series->status) {
            throw $this->createNotFoundException('The podcast is not published.');
        }

        $response = new Response($this->xml($series, $request, $builder, onlyPublished: true), Response::HTTP_OK, [
            'Content-Type' => 'application/rss+xml; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        // The ttl tag tells apps how long to wait, so shared caches may keep the feed that long too.
        $response->setPublic();
        $response->setMaxAge($series->ttl * 60);
        $response->setLastModified($series->updatedAt);

        return $response;
    }

    /**
     * Returns the feed as a download named "<title>.xml". It lists all episodes that have a radioplay, drafts too.
     */
    #[Route('/api/series/{id}/rss', name: 'api_series_rss', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_GET])]
    public function download(Series $series, Request $request, RssFeedBuilder $builder): Response
    {
        $response = new Response($this->xml($series, $request, $builder, onlyPublished: false), Response::HTTP_OK, [
            'Content-Type' => 'application/rss+xml; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Content-Disposition', self::disposition($series->title));
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    private function xml(Series $series, Request $request, RssFeedBuilder $builder, bool $onlyPublished): string
    {
        $baseUrl = $request->getSchemeAndHttpHost();

        return $builder->build(
            $series,
            // Also the download names the public URL as the address of the feed.
            feedUrl: $this->generateUrl('feed', ['id' => $series->id->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL),
            siteUrl: $baseUrl.'/series/'.$series->id->toRfc4122(),
            baseUrl: $baseUrl,
            onlyPublished: $onlyPublished,
        );
    }

    /**
     * The file name is "<title>.xml". It keeps the letters of the title, also non-ASCII ones (filename*),
     * and drops what file systems and headers do not allow.
     */
    private static function disposition(string $title): string
    {
        $name = trim((string) preg_replace(['#[\x00-\x1F\x7F/\\\\:*?"<>|%]+#u', '#\s+#u'], ' ', $title));
        $name = ('' === $name ? 'feed' : $name).'.xml';
        $fallback = (string) preg_replace('/[^\x20-\x7E]+/', '_', $name);

        return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, $fallback);
    }
}
