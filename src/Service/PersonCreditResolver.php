<?php

namespace App\Service;

use App\Dto\PersonCreditInput;
use App\Entity\EpisodePerson;
use App\Entity\Person;
use App\Entity\SeriesPerson;
use App\Person\PersonTaxonomy;
use App\Repository\PersonRepository;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Turns the people of a form (ids, group, role) into entities. An unknown person id answers 422 for the field.
 */
final readonly class PersonCreditResolver
{
    public function __construct(
        private PersonRepository $persons,
    ) {
    }

    /**
     * @param list<PersonCreditInput> $credits
     *
     * @return list<array{person: Person, group: string, role: string}> with the group and the role spelled as in the taxonomy
     */
    public function resolve(array $credits, string $field, object $input): array
    {
        $resolved = [];
        foreach ($credits as $index => $credit) {
            $person = $this->persons->find($credit->personId);
            if (null === $person) {
                throw new UnprocessableEntityHttpException(previous: new ValidationFailedException($input, new ConstraintViolationList([
                    new ConstraintViolation('This person does not exist.', null, [], $input, \sprintf('%s[%d].personId', $field, $index), $credit->personId),
                ])));
            }

            $group = PersonTaxonomy::group($credit->group) ?? PersonTaxonomy::DEFAULT_GROUP;
            $resolved[] = ['person' => $person, 'group' => $group, 'role' => PersonTaxonomy::role($group, $credit->role) ?? PersonTaxonomy::DEFAULT_ROLE];
        }

        return $resolved;
    }

    /**
     * The people of a series or an episode as the API returns them.
     *
     * @param iterable<SeriesPerson|EpisodePerson> $credits
     *
     * @return list<array{personId: string, name: string, img: ?string, href: ?string, group: string, role: string}>
     */
    public static function describe(iterable $credits): array
    {
        $described = [];
        foreach ($credits as $credit) {
            $described[] = ['personId' => $credit->person->id->toRfc4122(), 'name' => $credit->person->name, 'img' => $credit->person->img, 'href' => $credit->person->href, 'group' => $credit->group, 'role' => $credit->role];
        }

        return $described;
    }
}
