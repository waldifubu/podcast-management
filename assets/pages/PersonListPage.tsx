import { useState } from "react";
import { Button, Card, Table } from "react-bootstrap";
import Swal from "sweetalert2";
import LinkButton from "../components/LinkButton";
import LoadFailedAlert from "../components/LoadFailedAlert";
import LoadingCard from "../components/LoadingCard";
import { useUserConfig } from "../spa/config";
import { http } from "../spa/http";
import { api, paths } from "../spa/paths";
import { useApiResource } from "../spa/useApiResource";
import type { Person } from "../types/person";

/** The list of all people (podcast:person), with edit and delete. */
export default function PersonListPage() {
    const { csrfTokens } = useUserConfig();
    const [reloadKey, setReloadKey] = useState(0);
    const state = useApiResource<Person[]>(api.persons(), reloadKey);

    const remove = async (person: Person) => {
        const answer = await Swal.fire({
            icon: "warning",
            title: "Delete this person?",
            text: `"${person.name}" will be removed.`,
            showCancelButton: true,
            confirmButtonText: "Delete",
        });
        if (!answer.isConfirmed) {
            return;
        }
        try {
            await http.delete(api.person(person.id), { data: { _token: csrfTokens.person } });
            setReloadKey((key) => key + 1);
        } catch {
            await Swal.fire({ icon: "error", title: "The person was not deleted", text: "Please try again later." });
        }
    };

    return (
        <>
            <title>People | Podcast Management</title>
            <div className="d-flex align-items-center justify-content-between mb-3">
                <h1 className="h3 mb-0">People</h1>
                <LinkButton to={paths.personNew()}>
                    <i className="bi bi-person-circle me-2" aria-hidden="true" />
                    Create person
                </LinkButton>
            </div>

            {state.status === "loading" && <LoadingCard text="Loading the people…" />}
            {state.status === "failed" && <LoadFailedAlert subject="People" notFound={false} backTo={paths.home()} backLabel="Back to the podcasts" />}
            {state.status === "loaded" && state.data.length === 0 && (
                <Card body className="text-center text-body-secondary py-5">
                    <p className="mb-3">There are no people yet.</p>
                    <LinkButton to={paths.personNew()}>Create person</LinkButton>
                </Card>
            )}
            {state.status === "loaded" && state.data.length > 0 && (
                <Card className="shadow-sm">
                    <Table hover responsive className="mb-0 align-middle">
                        <thead>
                            <tr>
                                <th style={{ width: 56 }} />
                                <th>Name</th>
                                <th>Group</th>
                                <th>Role</th>
                                <th>Link</th>
                                <th className="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {state.data.map((person) => (
                                <tr key={person.id}>
                                    <td>
                                        {person.img !== null ? (
                                            <img src={person.img} alt="" className="rounded-circle border" style={{ width: 40, height: 40, objectFit: "cover" }} />
                                        ) : (
                                            <i className="bi bi-person-circle fs-3 text-body-secondary" aria-hidden="true" />
                                        )}
                                    </td>
                                    <td className="fw-semibold">{person.name}</td>
                                    <td>{person.group}</td>
                                    <td>{person.role}</td>
                                    <td>
                                        {person.href !== null ? (
                                            <a href={person.href} target="_blank" rel="noreferrer">
                                                {person.href.replace(/^https:\/\//, "")}
                                            </a>
                                        ) : (
                                            "–"
                                        )}
                                    </td>
                                    <td className="text-end text-nowrap">
                                        <LinkButton to={paths.personEdit(person.id)} size="sm" variant="outline-primary" className="me-1">
                                            Edit
                                        </LinkButton>
                                        <Button size="sm" variant="outline-danger" onClick={() => remove(person)}>
                                            Delete
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                </Card>
            )}
        </>
    );
}
