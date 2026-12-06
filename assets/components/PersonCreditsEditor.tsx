import { useState } from "react";
import { Alert, Badge, Button, Form, Spinner } from "react-bootstrap";
import { Link } from "react-router";
import { useUserConfig } from "../spa/config";
import { api, paths } from "../spa/paths";
import { useApiResource } from "../spa/useApiResource";
import type { PersonCreditsEditorProps } from "../types/components";
import type { Person, PersonCredit } from "../types/person";

/**
 * Edits the people of a podcast or an episode: one row per person with its own group and role.
 * "inherited" rows (the team of the podcast in the episode form) are shown first and cannot be changed here.
 */
export default function PersonCreditsEditor({ id, credits, onChange, inherited = [], inheritedLabel, addLabel, emptyText, errors }: PersonCreditsEditorProps) {
    const { personGroups } = useUserConfig();
    const [reloadKey, setReloadKey] = useState(0);
    const state = useApiResource<Person[]>(api.persons(), reloadKey);

    const change = (index: number, patch: Partial<PersonCredit>) => {
        onChange(credits.map((credit, position) => (position === index ? { ...credit, ...patch } : credit)));
    };

    // A new row takes the group and the role that the person usually has. The user can change both afterwards.
    const choosePerson = (index: number, person: Person | undefined) => {
        const row = credits[index];
        change(index, row.personId === "" && person ? { personId: person.id, group: person.group, role: person.role } : { personId: person?.id ?? "" });
    };

    const changeGroup = (index: number, group: string) => {
        const roles = personGroups.find((option) => option.group === group)?.roles ?? [];
        change(index, { group, role: roles.includes(credits[index].role) ? credits[index].role : (roles[0] ?? "") });
    };

    if (state.status === "loading") {
        return <Spinner size="sm" aria-label="Loading people" />;
    }
    if (state.status === "failed") {
        return <Alert variant="warning">The people could not be loaded.</Alert>;
    }

    const people = state.data;

    return (
        <div id={id}>
            {inherited.length > 0 && (
                <div className="mb-2">
                    <div className="small text-body-secondary mb-1">{inheritedLabel}</div>
                    <div className="d-flex flex-wrap gap-2">
                        {inherited.map((credit, index) => (
                            <Badge key={`${credit.personId}-${credit.group}-${credit.role}-${index}`} bg="secondary" className="fw-normal">
                                {credit.name ?? people.find((person) => person.id === credit.personId)?.name} · {credit.role}
                            </Badge>
                        ))}
                    </div>
                </div>
            )}

            {credits.length === 0 && <div className="small text-body-secondary mb-2">{emptyText}</div>}

            {credits.map((credit, index) => {
                const roles = personGroups.find((option) => option.group === credit.group)?.roles ?? [];
                return (
                    <div key={index} className="row g-2 mb-2 align-items-center">
                        <div className="col-md-4">
                            <Form.Select
                                aria-label={`Person ${index + 1}`}
                                value={credit.personId}
                                onChange={(event) => choosePerson(index, people.find((person) => person.id === event.target.value))}
                                isInvalid={!!errors && credit.personId === ""}
                            >
                                <option value="">Choose a person…</option>
                                {people.map((person) => (
                                    <option key={person.id} value={person.id}>
                                        {person.name}
                                    </option>
                                ))}
                            </Form.Select>
                        </div>
                        <div className="col-6 col-md-3">
                            <Form.Select aria-label={`Group of person ${index + 1}`} value={credit.group} onChange={(event) => changeGroup(index, event.target.value)}>
                                {personGroups.map((option) => (
                                    <option key={option.group} value={option.group}>
                                        {option.group}
                                    </option>
                                ))}
                            </Form.Select>
                        </div>
                        <div className="col-6 col-md-3">
                            <Form.Select aria-label={`Role of person ${index + 1}`} value={credit.role} onChange={(event) => change(index, { role: event.target.value })}>
                                {roles.map((role) => (
                                    <option key={role} value={role}>
                                        {role}
                                    </option>
                                ))}
                            </Form.Select>
                        </div>
                        <div className="col-md-2">
                            <Button variant="outline-danger" size="sm" onClick={() => onChange(credits.filter((_, position) => position !== index))}>
                                <i className="bi bi-trash" aria-hidden="true" /> Remove
                            </Button>
                        </div>
                    </div>
                );
            })}

            {errors && errors.length > 0 && (
                <div className="invalid-feedback d-block mb-2">
                    {errors.map((error) => (
                        <div key={error}>{error}</div>
                    ))}
                </div>
            )}

            <div className="d-flex flex-wrap align-items-center gap-3">
                <Button variant="outline-primary" size="sm" disabled={people.length === 0} onClick={() => onChange([...credits, { personId: "", group: "Cast", role: "Host" }])}>
                    <i className="bi bi-person-plus" aria-hidden="true" /> {addLabel}
                </Button>
                <span className="small text-body-secondary">
                    {people.length === 0 ? "There are no people yet. " : "A person is missing? "}
                    <Link to={paths.personNew()} target="_blank">
                        Create a person
                    </Link>
                    {" "}
                    (new tab), then{" "}
                    <Button variant="link" size="sm" className="p-0 align-baseline" onClick={() => setReloadKey((key) => key + 1)}>
                        refresh the list
                    </Button>
                    .
                </span>
            </div>
        </div>
    );
}
