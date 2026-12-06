<?php

namespace App\Controller;

use App\Entity\Episode;
use App\Entity\Series;
use App\Service\PublicationChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Publishes and unpublishes series and episodes. Publishing needs the data that PublicationChecker lists:
 * otherwise the answer is 422 with the problems in "violations", in the same shape as the forms use.
 */
final class PublicationController extends AbstractController
{
    public function __construct(
        private readonly PublicationChecker $checker,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/api/series/{id}/publish', name: 'api_series_publish', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_POST], format: 'json')]
    #[IsCsrfTokenValid('series', tokenKey: '_token')]
    public function publishSeries(Series $series): JsonResponse
    {
        $problems = $this->checker->seriesProblems($series);
        if ([] !== $problems) {
            return self::problems('The podcast cannot be published yet.', $problems);
        }

        $series->publish();
        $this->entityManager->flush();

        return $this->json(['status' => $series->status->value]);
    }

    #[Route('/api/series/{id}/unpublish', name: 'api_series_unpublish', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_POST], format: 'json')]
    #[IsCsrfTokenValid('series', tokenKey: '_token')]
    public function unpublishSeries(Series $series): JsonResponse
    {
        $series->unpublish();
        $this->entityManager->flush();

        return $this->json(['status' => $series->status->value]);
    }

    #[Route('/api/episodes/{id}/publish', name: 'api_episode_publish', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_POST], format: 'json')]
    #[IsCsrfTokenValid('episode', tokenKey: '_token')]
    public function publishEpisode(Episode $episode): JsonResponse
    {
        $problems = $this->checker->episodeProblems($episode);
        if ([] !== $problems) {
            return self::problems('The episode cannot be published yet.', $problems);
        }

        $episode->publish();
        $this->entityManager->flush();

        return $this->json(['status' => $episode->status->value, 'publishedAt' => $episode->publishedAt?->format(\DATE_ATOM)]);
    }

    #[Route('/api/episodes/{id}/unpublish', name: 'api_episode_unpublish', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_POST], format: 'json')]
    #[IsCsrfTokenValid('episode', tokenKey: '_token')]
    public function unpublishEpisode(Episode $episode): JsonResponse
    {
        $episode->unpublish();
        $this->entityManager->flush();

        return $this->json(['status' => $episode->status->value]);
    }

    /**
     * @param array<string, string> $problems
     */
    private static function problems(string $title, array $problems): JsonResponse
    {
        $violations = [];
        foreach ($problems as $field => $message) {
            $violations[] = ['propertyPath' => $field, 'title' => $message];
        }

        return new JsonResponse(['title' => $title, 'violations' => $violations], Response::HTTP_UNPROCESSABLE_ENTITY, ['Content-Type' => 'application/problem+json']);
    }
}
