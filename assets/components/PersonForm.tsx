import { useState, type FormEvent } from "react";
import { Button, Card, Col, Form, Row, Spinner } from "react-bootstrap";
import Swal from "sweetalert2";
import FieldErrors from "./FieldErrors";
import InfoTooltip from "./InfoTooltip";
import LinkButton from "./LinkButton";
import PersonAvatar from "./PersonAvatar";
import { personHelp } from "../content/personHelp";
import { http } from "../spa/http";
import type { PersonFormProps } from "../types/components";
import type { Person, PersonField, PersonFieldErrors, PersonPayload } from "../types/person";
import { handleSaveError } from "../utils/api";

/**
 * The person form, used to create a person and to edit one. The fields are the ones of podcast:person:
 * name, group, role, href and img.
 */
export default function PersonForm({ mode, submitUrl, submitMethod, csrfToken, groups, cancelTo, onSaved, initialValues }: PersonFormProps) {
    const [name, setName] = useState(initialValues.name);
    const [group, setGroup] = useState(initialValues.group);
    const [role, setRole] = useState(initialValues.role);
    const [href, setHref] = useState(initialValues.href);
    const [img, setImg] = useState(initialValues.img);
    const [errors, setErrors] = useState<PersonFieldErrors>({});
    const [isSubmitting, setIsSubmitting] = useState(false);

    const roles = groups.find((option) => option.group === group)?.roles ?? [];

    // A role belongs to one group, so a new group starts with its first role.
    const changeGroup = (value: string) => {
        setGroup(value);
        const nextRoles = groups.find((option) => option.group === value)?.roles ?? [];
        if (!nextRoles.includes(role)) {
            setRole(nextRoles[0] ?? "");
        }
    };

    const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setIsSubmitting(true);
        setErrors({});

        const payload: PersonPayload = { _token: csrfToken, name, group, role, href: href.trim(), img: img.trim() };

        try {
            const response = await http.request<Person>({ url: submitUrl, method: submitMethod, data: payload });
            await Swal.fire({
                icon: "success",
                title: mode === "create" ? "Person created" : "Person saved",
                text: `"${response.data.name}" was saved.`,
                showConfirmButton: false,
                timer: 2000,
            });
            onSaved();
        } catch (error) {
            setErrors(await handleSaveError<PersonField>(error, "person"));
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <Card className="shadow-sm">
            <Card.Header>
                <h1 className="h4 mb-0">{mode === "create" ? "Create person" : "Edit person"}</h1>
                <div className="small text-body-secondary">A person of interest to a podcast: a host, a guest, a voice actor and so on (podcast:person).</div>
            </Card.Header>
            <Card.Body>
                <Form noValidate onSubmit={handleSubmit}>
                    <Form.Group className="mb-3" controlId="name">
                        <Form.Label>
                            Name <InfoTooltip id="person-name-help" text={personHelp.name} />
                        </Form.Label>
                        <Form.Control value={name} onChange={(event) => setName(event.target.value)} isInvalid={!!errors.name} maxLength={128} required autoFocus />
                        <FieldErrors errors={errors.name} />
                    </Form.Group>

                    <Row>
                        <Form.Group as={Col} md={6} className="mb-3" controlId="group">
                            <Form.Label>
                                Default group <InfoTooltip id="person-group-help" text={personHelp.group} />
                            </Form.Label>
                            <Form.Select value={group} onChange={(event) => changeGroup(event.target.value)} isInvalid={!!errors.group}>
                                {groups.map((option) => (
                                    <option key={option.group} value={option.group}>
                                        {option.group}
                                    </option>
                                ))}
                            </Form.Select>
                            <FieldErrors errors={errors.group} />
                        </Form.Group>
                        <Form.Group as={Col} md={6} className="mb-3" controlId="role">
                            <Form.Label>
                                Default role <InfoTooltip id="person-role-help" text={personHelp.role} />
                            </Form.Label>
                            <Form.Select value={role} onChange={(event) => setRole(event.target.value)} isInvalid={!!errors.role}>
                                {roles.map((option) => (
                                    <option key={option} value={option}>
                                        {option}
                                    </option>
                                ))}
                            </Form.Select>
                            <FieldErrors errors={errors.role} />
                        </Form.Group>
                    </Row>

                    <Form.Group className="mb-3" controlId="href">
                        <Form.Label>
                            Link (href) <InfoTooltip id="person-href-help" text={personHelp.href} />
                        </Form.Label>
                        <Form.Control
                            type="url"
                            value={href}
                            onChange={(event) => setHref(event.target.value)}
                            placeholder="https://www.example.com/jane-doe"
                            maxLength={255}
                            isInvalid={!!errors.href}
                        />
                        <FieldErrors errors={errors.href} />
                    </Form.Group>

                    <Form.Group className="mb-4" controlId="img">
                        <Form.Label>
                            Picture (img) <InfoTooltip id="person-img-help" text={personHelp.img} />
                        </Form.Label>
                        <div className="d-flex gap-3 align-items-start">
                            <PersonAvatar img={img.trim().startsWith("https://") ? img.trim() : null} size={56} />
                            <div className="flex-grow-1">
                                <Form.Control
                                    type="url"
                                    value={img}
                                    onChange={(event) => setImg(event.target.value)}
                                    placeholder="https://www.example.com/jane-doe.jpg"
                                    maxLength={255}
                                    isInvalid={!!errors.img}
                                />
                                <FieldErrors errors={errors.img} />
                            </div>
                        </div>
                    </Form.Group>

                    <div className="d-flex gap-2">
                        <Button type="submit" disabled={isSubmitting}>
                            {isSubmitting && <Spinner size="sm" className="me-2" />}
                            {isSubmitting ? "Submitting…" : mode === "create" ? "Create" : "Save changes"}
                        </Button>
                        <LinkButton to={cancelTo} variant="outline-secondary">
                            Cancel
                        </LinkButton>
                    </div>
                </Form>
            </Card.Body>
        </Card>
    );
}
