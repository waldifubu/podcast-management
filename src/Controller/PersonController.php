<?php

namespace App\Controller;

use App\Dto\PersonInput;
use App\Entity\EpisodePerson;
use App\Entity\Person;
use App\Entity\SeriesPerson;
use App\Person\PersonTaxonomy;
use App\Repository\PersonRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * The people of podcast:person. Like series, they belong to no user: every logged-in user can edit them.
 * Invalid input answers 422 with "violations".
 */
final class PersonController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/api/persons', name: 'api_person_list', methods: [Request::METHOD_GET], format: 'json')]
    public function list(PersonRepository $persons): JsonResponse
    {
        return $this->json(array_map(self::describe(...), $persons->findAllByName()));
    }

    #[Route('/api/persons/{id}', name: 'api_person_show', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_GET], format: 'json')]
    public function show(Person $person): JsonResponse
    {
        return $this->json(self::describe($person));
    }

    #[Route('/api/persons', name: 'api_person_create', methods: [Request::METHOD_POST], format: 'json')]
    #[IsCsrfTokenValid('person', tokenKey: '_token')]
    public function create(#[MapRequestPayload] PersonInput $input): JsonResponse
    {
        $person = new Person($input->name);
        $this->apply($input, $person);
        $this->entityManager->persist($person);
        $this->entityManager->flush();

        return $this->json(self::describe($person), Response::HTTP_CREATED);
    }

    #[Route('/api/persons/{id}', name: 'api_person_update', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_PUT], format: 'json')]
    #[IsCsrfTokenValid('person', tokenKey: '_token')]
    public function update(Person $person, #[MapRequestPayload] PersonInput $input): JsonResponse
    {
        $person->name = $input->name;
        $this->apply($input, $person);
        $this->entityManager->flush();

        return $this->json(self::describe($person));
    }

    #[Route('/api/persons/{id}', name: 'api_person_delete', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_DELETE], format: 'json')]
    #[IsCsrfTokenValid('person', tokenKey: '_token')]
    public function delete(Person $person): Response
    {
        // SQLite does not enforce ON DELETE CASCADE unless foreign keys are switched on, so the assignments are deleted here.
        foreach ([SeriesPerson::class, EpisodePerson::class] as $assignment) {
            $this->entityManager->createQuery(\sprintf('DELETE FROM %s a WHERE a.person = :person', $assignment))->setParameter('person', $person->id, UuidType::NAME)->execute();
        }
        $this->entityManager->remove($person);
        $this->entityManager->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function apply(PersonInput $input, Person $person): void
    {
        // The taxonomy spelling is stored ("Co-Host"), whatever case the client sent. PersonInput checked that it exists.
        $person->group = PersonTaxonomy::group($input->group) ?? PersonTaxonomy::DEFAULT_GROUP;
        $person->role = PersonTaxonomy::role($person->group, $input->role) ?? PersonTaxonomy::DEFAULT_ROLE;
        $person->href = '' === trim((string) $input->href) ? null : trim((string) $input->href);
        $person->img = '' === trim((string) $input->img) ? null : trim((string) $input->img);
    }

    /**
     * @return array{id: string, name: string, group: string, role: string, href: ?string, img: ?string}
     */
    private static function describe(Person $person): array
    {
        return [
            'id' => $person->id->toRfc4122(),
            'name' => $person->name,
            'group' => $person->group,
            'role' => $person->role,
            'href' => $person->href,
            'img' => $person->img,
        ];
    }
}
