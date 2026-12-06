<?php

namespace App\Controller;

use App\Dto\EpisodeInput;
use App\Entity\Episode;
use App\Entity\Series;
use App\Enum\SeriesType;
use App\Service\MediaUrlResolver;
use App\Service\PersonCreditResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * The episode API of the SPA. A new episode is a draft: it can be published only after a radioplay was uploaded,
 * and the upload does not exist yet. The routes return 422 with "violations" when the input is invalid.
 */
final class EpisodeController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PersonCreditResolver $personCredits,
    ) {
    }

    #[Route('/api/series/{id}/episodes', name: 'api_episode_create', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_POST], format: 'json')]
    #[IsCsrfTokenValid('episode', tokenKey: '_token')]
    public function create(Series $series, #[MapRequestPayload] EpisodeInput $input): JsonResponse
    {
        $episode = new Episode($series, $input->title);
        $this->apply($input, $episode);
        $this->entityManager->persist($episode);
        $this->entityManager->flush();

        return $this->json(['id' => $episode->id->toRfc4122(), 'guid' => $episode->guid->toRfc4122()], Response::HTTP_CREATED);
    }

    /**
     * Returns the values of the episode form, the id of its series and the current cover. The edit page loads them.
     */
    #[Route('/api/episodes/{id}', name: 'api_episode_show', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_GET], format: 'json')]
    public function show(Episode $episode, MediaUrlResolver $urls): JsonResponse
    {
        return $this->json([
            'seriesId' => $episode->series->id->toRfc4122(),
            'cover' => null === $episode->cover ? null : $urls->describeCover($episode->cover),
            'radioplay' => null === $episode->radioplay ? null : $urls->describeRadioplay($episode->radioplay),
            'values' => [
                'episodeNumber' => $episode->episodeNumber,
                'seasonNumber' => $episode->seasonNumber,
                'seasonName' => $episode->seasonName ?? '',
                'explicit' => $episode->explicit,
                'title' => $episode->title,
                'description' => $episode->description,
                'content' => $episode->content,
                'publishedAt' => $episode->publishedAt?->format('Y-m-d'),
                'keywords' => $episode->keywords,
                'episodeType' => $episode->episodeType->value,
                'author' => $episode->author ?? '',
                'guests' => PersonCreditResolver::describe($episode->guests),
            ],
        ]);
    }

    /**
     * The guid stays as it is, so that podcast apps keep recognizing the episode.
     */
    #[Route('/api/episodes/{id}', name: 'api_episode_update', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_PUT], format: 'json')]
    #[IsCsrfTokenValid('episode', tokenKey: '_token')]
    public function update(Episode $episode, #[MapRequestPayload] EpisodeInput $input): JsonResponse
    {
        $this->apply($input, $episode);
        $this->entityManager->flush();

        return $this->json(['id' => $episode->id->toRfc4122(), 'guid' => $episode->guid->toRfc4122()]);
    }

    private function apply(EpisodeInput $input, Episode $episode): void
    {
        // Apple Podcasts requires episode numbers in serial shows.
        if (SeriesType::Serial === $episode->series->type && null === $input->episodeNumber) {
            $violations = new ConstraintViolationList([
                new ConstraintViolation('A serial podcast needs an episode number.', null, [], $input, 'episodeNumber', null),
            ]);

            throw new UnprocessableEntityHttpException(previous: new ValidationFailedException($input, $violations));
        }

        $episode->title = $input->title;
        $episode->description = trim($input->description);
        $episode->content = trim($input->content);
        $episode->author = trim($input->author);
        $episode->keywords = array_values(array_unique(array_map(trim(...), $input->keywords)));
        $episode->episodeNumber = $input->episodeNumber;
        $episode->seasonNumber = $input->seasonNumber;
        $episode->seasonName = null === $input->seasonName || '' === trim($input->seasonName) ? null : trim($input->seasonName);
        $episode->episodeType = $input->episodeType;
        $episode->explicit = $input->explicit;
        $episode->publishedAt = null !== $input->publishedAt ? DatePoint::createFromInterface($input->publishedAt) : null;
        $episode->replaceGuests($this->personCredits->resolve($input->guests, 'guests', $input));
    }
}
