<?php

namespace App\Controller;

use App\Dto\SeriesInput;
use App\Entity\Episode;
use App\Entity\Series;
use App\Repository\SeriesRepository;
use App\Service\MediaUrlResolver;
use App\Service\PersonCreditResolver;
use App\Service\SeriesSlugGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The series API of the SPA. Every logged-in user can create and edit every series; access_control requires the login.
 * The routes return 422 with the violations in the "violations" key (RFC 7807) when the input is invalid.
 */
final class SeriesController extends AbstractController
{
    public function __construct(
        private readonly ValidatorInterface $validator,
        private readonly EntityManagerInterface $entityManager,
        private readonly PersonCreditResolver $personCredits,
    ) {
    }

    /**
     * Returns all series, newest first, for the list on the home page.
     */
    #[Route('/api/series', name: 'api_series_list', methods: [Request::METHOD_GET], format: 'json')]
    public function list(SeriesRepository $seriesRepository): JsonResponse
    {
        return $this->json(array_map(
            static fn (array $row): array => [
                'id' => $row['series']->id->toRfc4122(),
                'slug' => $row['series']->slug,
                'title' => $row['series']->title,
                'status' => $row['series']->status->value,
                'language' => $row['series']->language,
                'category' => $row['series']->category?->value,
                'parentCategory' => $row['series']->category?->parent()?->value,
                'episodeCount' => $row['episodeCount'],
                'createdAt' => $row['series']->createdAt->format(\DATE_ATOM),
            ],
            $seriesRepository->findAllWithEpisodeCount(),
        ));
    }

    /**
     * Returns the series with all its episodes, ordered by episode number. The detail page loads it.
     */
    #[Route('/api/series/{id}/details', name: 'api_series_details', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_GET], format: 'json')]
    public function details(Series $series, MediaUrlResolver $mediaUrlResolver): JsonResponse
    {
        return $this->json([
            'id' => $series->id->toRfc4122(),
            'slug' => $series->slug,
            'title' => $series->title,
            'description' => $series->description,
            'status' => $series->status->value,
            'language' => $series->language,
            'type' => $series->type->value,
            'category' => $series->category?->value,
            'parentCategory' => $series->category?->parent()?->value,
            'author' => $series->author,
            'ownerName' => $series->ownerName,
            'ownerEmail' => $series->ownerEmail,
            'websiteUrl' => $series->websiteUrl,
            'preferredPath' => $series->preferredPath,
            'cover' => null === $series->cover ? null : $mediaUrlResolver->describeCover($series->cover),
            'copyright' => $series->copyright,
            'explicit' => $series->explicit,
            'complete' => $series->complete,
            'locked' => $series->locked,
            'blocked' => $series->blocked,
            'ttl' => $series->ttl,
            'frequency' => $series->frequency,
            'keywords' => $series->keywords,
            'people' => PersonCreditResolver::describe($series->people),
            'publishedAt' => $series->publishedAt?->format(\DATE_ATOM),
            'createdAt' => $series->createdAt->format(\DATE_ATOM),
            'updatedAt' => $series->updatedAt->format(\DATE_ATOM),
            'episodes' => array_map(static fn (Episode $episode): array => [
                'id' => $episode->id->toRfc4122(),
                'seasonNumber' => $episode->seasonNumber,
                'episodeNumber' => $episode->episodeNumber,
                'title' => $episode->title,
                'episodeType' => $episode->episodeType->value,
                'explicit' => $episode->explicit,
                'status' => $episode->status->value,
                'audio' => null === $episode->radioplay ? null : [
                    'filename' => $episode->radioplay->file->originalFilename,
                    'url' => $mediaUrlResolver->url($episode->radioplay),
                    'durationInSeconds' => $episode->radioplay->durationInSeconds,
                ],
                'image' => null === $episode->cover ? null : [
                    'filename' => $episode->cover->file->originalFilename,
                    'url' => $mediaUrlResolver->url($episode->cover),
                ],
                'publishedAt' => $episode->publishedAt?->format(\DATE_ATOM),
                'createdAt' => $episode->createdAt->format(\DATE_ATOM),
            ], $series->episodesByNumber()),
        ]);
    }

    /**
     * Returns the values of the series form. The edit page loads them.
     */
    #[Route('/api/series/{id}', name: 'api_series_show', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_GET], format: 'json')]
    public function show(Series $series): JsonResponse
    {
        return $this->json([
            'title' => $series->title,
            'description' => $series->description,
            'author' => $series->author ?? '',
            'copyright' => $series->copyright ?? '',
            'ownerName' => $series->ownerName ?? '',
            'ownerEmail' => $series->ownerEmail,
            'websiteUrl' => $series->websiteUrl ?? '',
            'preferredPath' => $series->preferredPath ?? '',
            'language' => $series->language,
            'type' => $series->type->value,
            'category' => $series->category?->value,
            'explicit' => $series->explicit,
            'complete' => $series->complete,
            'locked' => $series->locked,
            'blocked' => $series->blocked,
            'ttl' => $series->ttl,
            'frequency' => $series->frequency ?? '',
            'publishedAt' => $series->publishedAt?->format(\DATE_ATOM),
            'keywords' => $series->keywords,
            'people' => PersonCreditResolver::describe($series->people),
        ]);
    }

    #[Route('/api/series', name: 'api_series_create', methods: [Request::METHOD_POST], format: 'json')]
    #[IsCsrfTokenValid('series', tokenKey: '_token')]
    public function create(#[MapRequestPayload] SeriesInput $input, SeriesSlugGenerator $slugGenerator): JsonResponse
    {
        $series = new Series($slugGenerator->generate($input->title), $input->title, $input->language);
        $this->apply($input, $series);
        $this->entityManager->persist($series);
        $this->entityManager->flush();

        return $this->json(['id' => $series->id->toRfc4122(), 'slug' => $series->slug], Response::HTTP_CREATED);
    }

    /**
     * The slug stays as it is, so that page links keep working. The feed URL contains the id.
     */
    #[Route('/api/series/{id}', name: 'api_series_update', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_PUT], format: 'json')]
    #[IsCsrfTokenValid('series', tokenKey: '_token')]
    public function update(Series $series, #[MapRequestPayload] SeriesInput $input): JsonResponse
    {
        $this->apply($input, $series);
        $this->entityManager->flush();

        return $this->json(['id' => $series->id->toRfc4122(), 'slug' => $series->slug]);
    }

    private function apply(SeriesInput $input, Series $series): void
    {
        $series->title = $input->title;
        $series->description = trim($input->description);
        $series->author = self::nullIfBlank($input->author);
        $series->copyright = self::nullIfBlank($input->copyright);
        $series->ownerName = self::nullIfBlank($input->ownerName);
        $series->ownerEmail = trim($input->ownerEmail);
        $series->websiteUrl = self::nullIfBlank($input->websiteUrl);
        $series->preferredPath = self::nullIfBlank($input->preferredPath);
        $series->language = $input->language;
        $series->type = $input->type;
        $series->category = $input->category;
        $series->explicit = $input->explicit;
        $series->complete = $input->complete;
        $series->locked = $input->locked;
        $series->blocked = $input->blocked;
        $series->ttl = $input->ttl;
        $series->frequency = self::nullIfBlank($input->frequency);
        $series->publishedAt = null !== $input->publishedAt ? DatePoint::createFromInterface($input->publishedAt) : null;
        $series->keywords = array_values(array_unique(array_map(trim(...), $input->keywords)));
        $series->replacePeople($this->personCredits->resolve($input->people, 'people', $input));

        $violations = $this->validator->validate($series);
        if (\count($violations) > 0) {
            throw new \LogicException(\sprintf('The series is invalid although the input was valid: %s', $violations));
        }
    }

    private static function nullIfBlank(?string $value): ?string
    {
        $value = null !== $value ? trim($value) : null;

        return '' === $value ? null : $value;
    }
}
