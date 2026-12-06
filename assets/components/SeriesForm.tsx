import { useMemo, useState, type ChangeEvent, type FormEvent } from "react";
import { Alert, Badge, Button, Card, Col, Collapse, Form, InputGroup, Row, Spinner, Table } from "react-bootstrap";
import Swal from "sweetalert2";
import FieldErrors from "./FieldErrors";
import InfoTooltip from "./InfoTooltip";
import KeywordInput from "./KeywordInput";
import PersonCreditsEditor from "./PersonCreditsEditor";
import YesNoToggle from "./YesNoToggle";
import { frequencyExamples, frequencyLinks, rruleParts, seriesHelp, typeDescriptions } from "../content/seriesHelp";
import type { SeriesFormProps } from "../types/components";
import type {
    CategoryOption,
    SeriesField,
    SeriesFieldErrors,
    SeriesFormValues,
    SeriesPayload,
    SeriesSavedResponse,
    SeriesType,
} from "../types/series";
import { http } from "../spa/http";
import { handleSaveError } from "../utils/api";
import LinkButton from "./LinkButton";

const toggles = [
    { field: "explicit", label: "Explicit" },
    { field: "complete", label: "Complete" },
    { field: "locked", label: "Locked" },
    { field: "blocked", label: "Blocked" },
] as const;

/** Formats a date for an input of type datetime-local, in the local time zone of the browser. */
const toLocalInputValue = (date: Date): string => {
    const local = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);
    return local.toISOString().slice(0, 16);
};

type TextAndToggleValues = Omit<SeriesFormValues, "category" | "ttl" | "publishedAt">;

const defaultValues: SeriesFormValues = {
    title: "",
    description: "",
    author: "",
    copyright: "",
    ownerName: "",
    ownerEmail: "",
    websiteUrl: "",
    preferredPath: "",
    language: "en",
    type: "episodic",
    category: null,
    explicit: false,
    complete: false,
    locked: true,
    blocked: false,
    ttl: 60,
    frequency: "",
    publishedAt: null,
    keywords: [],
    people: [],
};

/** Splits a stored category into the values of the two selects. */
const splitCategory = (category: string | null, categories: CategoryOption[]): { main: string; sub: string } => {
    const option = categories.find((candidate) => candidate.value === category);
    if (!option) {
        return { main: "", sub: "" };
    }
    return option.parent === null ? { main: option.value, sub: "" } : { main: option.parent, sub: option.value };
};

/**
 * The series form. The create page and the edit page both use it; the edit page passes the loaded values.
 */
export default function SeriesForm({
    cancelTo,
    onSaved,
    mode,
    submitUrl,
    submitMethod,
    csrfToken,
    categories,
    types,
    initialValues,
}: SeriesFormProps) {
    const initial = initialValues ?? defaultValues;
    const initialCategory = splitCategory(initial.category, categories);
    const { category: _category, ttl: _ttl, publishedAt: _publishedAt, ...initialFormData } = initial;

    const [formData, setFormData] = useState<TextAndToggleValues>(initialFormData);
    const [mainCategory, setMainCategory] = useState(initialCategory.main);
    const [subCategory, setSubCategory] = useState(initialCategory.sub);
    const [ttl, setTtl] = useState(String(initial.ttl));
    // The value of the datetime-local input: local time without time zone, or "" for no date.
    const [publishedAt, setPublishedAt] = useState(initial.publishedAt ? toLocalInputValue(new Date(initial.publishedAt)) : "");
    const [errors, setErrors] = useState<SeriesFieldErrors>({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [showFrequencyHelp, setShowFrequencyHelp] = useState(false);

    const mainCategories = useMemo(() => categories.filter((category) => category.parent === null), [categories]);
    const subCategories = useMemo(
        () => categories.filter((category) => category.parent !== null && category.parent === mainCategory),
        [categories, mainCategory],
    );

    const update = <K extends keyof typeof formData>(field: K, value: (typeof formData)[K]) => {
        setFormData((current) => ({ ...current, [field]: value }));
    };

    const handleText = (event: ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => {
        update(event.target.name as "title", event.target.value);
    };

    const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setIsSubmitting(true);
        setErrors({});

        const payload: SeriesPayload = {
            ...formData,
            preferredPath: formData.preferredPath.trim(),
            _token: csrfToken,
            category: subCategory || mainCategory || null,
            ttl: Number(ttl),
            // new Date() reads the input value as local time; toISOString() sends it as UTC.
            publishedAt: publishedAt !== "" ? new Date(publishedAt).toISOString() : null,
        };

        try {
            const response = await http.request<SeriesSavedResponse>({ url: submitUrl, method: submitMethod, data: payload });
            await Swal.fire({
                icon: "success",
                title: mode === "create" ? "Podcast created" : "Podcast saved",
                text: mode === "create" ? `"${formData.title}" was saved as a draft.` : `"${formData.title}" was saved.`,
                showConfirmButton: false,
                timer: 2000,
            });
            onSaved(response.data.id);
        } catch (error) {
            setErrors(await handleSaveError<SeriesField>(error, "podcast"));
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <Card className="shadow-sm">
                <Card.Header>
                    <h1 className="h4 mb-0">{mode === "create" ? "Create podcast" : `Edit ${initial.title}`}</h1>
                </Card.Header>
                <Card.Body>
                    <Form noValidate onSubmit={handleSubmit}>
                        <Form.Group className="mb-3" controlId="title">
                            <Form.Label>
                                Title <InfoTooltip id="title-help" text={seriesHelp.title} />
                            </Form.Label>
                            <Form.Control
                                name="title"
                                value={formData.title}
                                onChange={handleText}
                                isInvalid={!!errors.title}
                                maxLength={255}
                                required
                                autoFocus
                            />
                            <FieldErrors errors={errors.title} />
                        </Form.Group>

                        <Form.Group className="mb-3" controlId="description">
                            <Form.Label>
                                Description <InfoTooltip id="description-help" text={seriesHelp.description} />
                            </Form.Label>
                            <Form.Control
                                as="textarea"
                                rows={5}
                                name="description"
                                value={formData.description}
                                onChange={handleText}
                                isInvalid={!!errors.description}
                                maxLength={4000}
                                required
                            />
                            <Form.Text muted>{formData.description.length} / 4000 characters</Form.Text>
                            <FieldErrors errors={errors.description} />
                        </Form.Group>

                        <Row>
                            <Form.Group as={Col} md={6} className="mb-3" controlId="author">
                                <Form.Label>
                                    Author <InfoTooltip id="author-help" text={seriesHelp.author} />
                                </Form.Label>
                                <Form.Control name="author" value={formData.author} onChange={handleText} isInvalid={!!errors.author} />
                                <FieldErrors errors={errors.author} />
                            </Form.Group>
                            <Form.Group as={Col} md={6} className="mb-3" controlId="copyright">
                                <Form.Label>Copyright</Form.Label>
                                <Form.Control
                                    name="copyright"
                                    value={formData.copyright}
                                    onChange={handleText}
                                    isInvalid={!!errors.copyright}
                                />
                                <FieldErrors errors={errors.copyright} />
                            </Form.Group>
                        </Row>

                        <Row>
                            <Form.Group as={Col} md={6} className="mb-3" controlId="ownerName">
                                <Form.Label>
                                    Owner <InfoTooltip id="owner-help" text={seriesHelp.owner} />
                                </Form.Label>
                                <Form.Control
                                    name="ownerName"
                                    value={formData.ownerName}
                                    onChange={handleText}
                                    isInvalid={!!errors.ownerName}
                                />
                                <FieldErrors errors={errors.ownerName} />
                            </Form.Group>
                            <Form.Group as={Col} md={6} className="mb-3" controlId="ownerEmail">
                                <Form.Label>Owner email</Form.Label>
                                <Form.Control
                                    type="email"
                                    name="ownerEmail"
                                    required
                                    value={formData.ownerEmail}
                                    onChange={handleText}
                                    isInvalid={!!errors.ownerEmail}
                                />
                                <FieldErrors errors={errors.ownerEmail} />
                            </Form.Group>
                        </Row>

                        <Row>
                            <Form.Group as={Col} className="mb-3" controlId="websiteUrl">
                                <Form.Label>
                                    Website <InfoTooltip id="website-help" text={seriesHelp.websiteUrl} />
                                </Form.Label>
                                <Form.Control
                                    type="url"
                                    name="websiteUrl"
                                    value={formData.websiteUrl}
                                    onChange={handleText}
                                    placeholder="https://www.example.com/my-podcast"
                                    maxLength={255}
                                    isInvalid={!!errors.websiteUrl}
                                />
                                <FieldErrors errors={errors.websiteUrl} />
                            </Form.Group>
                        </Row>

                        <Row>
                            <Form.Group as={Col} className="mb-3" controlId="preferredPath">
                                <Form.Label>
                                    Preferred path <InfoTooltip id="preferred-path-help" text={seriesHelp.preferredPath} />
                                </Form.Label>
                                <Form.Control
                                    name="preferredPath"
                                    value={formData.preferredPath}
                                    onChange={handleText}
                                    placeholder="night-stories/media"
                                    maxLength={100}
                                    isInvalid={!!errors.preferredPath}
                                />
                                <FieldErrors errors={errors.preferredPath} />
                            </Form.Group>
                        </Row>

                        <Row>
                            <Form.Group as={Col} md={4} className="mb-3" controlId="language">
                                <Form.Label>
                                    Language <InfoTooltip id="language-help" text={seriesHelp.language} />
                                </Form.Label>
                                <Form.Control
                                    name="language"
                                    value={formData.language}
                                    onChange={handleText}
                                    isInvalid={!!errors.language}
                                    required
                                />
                                <FieldErrors errors={errors.language} />
                            </Form.Group>
                            <Form.Group as={Col} md={8} className="mb-3" controlId="type">
                                <Form.Label>Type</Form.Label>
                                <Form.Select
                                    value={formData.type}
                                    onChange={(event) => update("type", event.target.value as SeriesType)}
                                    isInvalid={!!errors.type}
                                >
                                    {types.map((type) => (
                                        <option key={type} value={type}>
                                            {type.charAt(0).toUpperCase() + type.slice(1)}
                                        </option>
                                    ))}
                                </Form.Select>
                                <FieldErrors errors={errors.type} />
                                <Alert variant="light" className="mt-2 mb-0 small">
                                    <p className="mb-1">{typeDescriptions[formData.type].summary}</p>
                                    <p className="mb-0">{typeDescriptions[formData.type].downloads}</p>
                                </Alert>
                            </Form.Group>
                        </Row>

                        <Row>
                            <Form.Group as={Col} md={6} className="mb-3" controlId="mainCategory">
                                <Form.Label>Category</Form.Label>
                                <Form.Select
                                    value={mainCategory}
                                    onChange={(event) => {
                                        setMainCategory(event.target.value);
                                        setSubCategory("");
                                    }}
                                    isInvalid={!!errors.category}
                                >
                                    <option value="">No category</option>
                                    {mainCategories.map((category) => (
                                        <option key={category.value} value={category.value}>
                                            {category.value}
                                        </option>
                                    ))}
                                </Form.Select>
                                <FieldErrors errors={errors.category} />
                            </Form.Group>
                            <Form.Group as={Col} md={6} className="mb-3" controlId="subCategory">
                                <Form.Label>Subcategory</Form.Label>
                                <Form.Select
                                    value={subCategory}
                                    onChange={(event) => setSubCategory(event.target.value)}
                                    disabled={subCategories.length === 0}
                                >
                                    <option value="">{subCategories.length === 0 ? "No subcategories" : "No subcategory"}</option>
                                    {subCategories.map((category) => (
                                        <option key={category.value} value={category.value}>
                                            {category.value}
                                        </option>
                                    ))}
                                </Form.Select>
                            </Form.Group>
                        </Row>

                        <Row>
                            <Form.Group as={Col} md={4} className="mb-3" controlId="ttl">
                                <Form.Label>
                                    TTL (minutes) <InfoTooltip id="ttl-help" text={seriesHelp.ttl} />
                                </Form.Label>
                                <Form.Control
                                    type="number"
                                    min={1}
                                    max={10080}
                                    value={ttl}
                                    onChange={(event) => setTtl(event.target.value)}
                                    isInvalid={!!errors.ttl}
                                    required
                                />
                                <FieldErrors errors={errors.ttl} />
                            </Form.Group>
                            <Form.Group as={Col} md={8} className="mb-3" controlId="publishedAt">
                                <Form.Label>
                                    Publication date <InfoTooltip id="published-at-help" text={seriesHelp.publishedAt} />
                                </Form.Label>
                                <InputGroup hasValidation>
                                    <Form.Control
                                        type="datetime-local"
                                        value={publishedAt}
                                        onChange={(event) => setPublishedAt(event.target.value)}
                                        isInvalid={!!errors.publishedAt}
                                    />
                                    <Button variant="outline-secondary" onClick={() => setPublishedAt(toLocalInputValue(new Date()))}>
                                        Now
                                    </Button>
                                    <Button variant="outline-secondary" onClick={() => setPublishedAt("")} disabled={publishedAt === ""}>
                                        Clear
                                    </Button>
                                    <FieldErrors errors={errors.publishedAt} />
                                </InputGroup>
                            </Form.Group>
                        </Row>

                        <Form.Group className="mb-3" controlId="frequency">
                            <Form.Label>
                                Update frequency <InfoTooltip id="frequency-help" text={seriesHelp.frequency} />
                            </Form.Label>
                            <Form.Control
                                name="frequency"
                                value={formData.frequency}
                                onChange={handleText}
                                isInvalid={!!errors.frequency}
                                maxLength={100}
                                placeholder="FREQ=WEEKLY"
                            />
                            <FieldErrors errors={errors.frequency} />
                            <div className="small text-body-secondary mt-2">Examples:</div>
                            <ul className="list-unstyled small mb-0">
                                {frequencyExamples.map(({ rule, description }) => (
                                    <li key={rule ?? "complete"} className="my-1">
                                        <Badge
                                            pill
                                            bg="info"
                                            as="button"
                                            type="button"
                                            className="border-0 me-2"
                                            onClick={() =>
                                                rule !== null
                                                    ? update("frequency", rule)
                                                    : setFormData((current) => ({ ...current, frequency: "", complete: true }))
                                            }
                                        >
                                            {rule ?? "true"}
                                        </Badge>
                                        means {description}
                                    </li>
                                ))}
                            </ul>
                            <Button
                                variant="link"
                                size="sm"
                                className="px-0"
                                onClick={() => setShowFrequencyHelp((shown) => !shown)}
                                aria-controls="frequency-rrule-help"
                                aria-expanded={showFrequencyHelp}
                            >
                                {showFrequencyHelp ? "Hide" : "Show"} how to write your own rule
                            </Button>
                            <Collapse in={showFrequencyHelp}>
                                <div id="frequency-rrule-help">
                                    <p className="small mb-2">
                                        A rule is a list of PART=VALUE pairs, separated by semicolons. It always starts with FREQ.
                                        Several values in one part are separated by commas.
                                    </p>
                                    <Table size="sm" bordered className="small mb-2">
                                        <tbody>
                                            {rruleParts.map(({ part, description }) => (
                                                <tr key={part}>
                                                    <th scope="row" className="text-nowrap">
                                                        <code>{part}</code>
                                                    </th>
                                                    <td>{description}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </Table>
                                    <p className="small mb-0">
                                        More: <a href={frequencyLinks.tag} target="_blank" rel="noreferrer">podcast:updateFrequency</a>
                                        {" and "}
                                        <a href={frequencyLinks.rrule} target="_blank" rel="noreferrer">RRULE in RFC 5545</a>.
                                    </p>
                                </div>
                            </Collapse>
                        </Form.Group>

                        <Form.Group className="mb-3" controlId="keywords">
                            <Form.Label>Keywords</Form.Label>
                            <KeywordInput
                                id="keywords"
                                keywords={formData.keywords}
                                onChange={(keywords) => update("keywords", keywords)}
                                isInvalid={!!errors.keywords}
                            />
                            <Form.Text muted>Example: crime, thriller, mystery, detective, radio play</Form.Text>
                            <FieldErrors errors={errors.keywords} />
                        </Form.Group>

                        <Form.Group className="mb-3" controlId="people">
                            <Form.Label>
                                People <InfoTooltip id="series-people-help" text={seriesHelp.people} />
                            </Form.Label>
                            <PersonCreditsEditor
                                id="people"
                                credits={formData.people}
                                onChange={(people) => update("people", people)}
                                addLabel="Add person"
                                emptyText="Nobody is assigned yet."
                                errors={errors.people}
                            />
                        </Form.Group>

                        <Row className="mb-4 gy-3">
                            {toggles.map(({ field, label }) => (
                                <Col key={field} xs={6} md={3}>
                                    <div className="mb-1">
                                        {label}
                                        <InfoTooltip id={`${field}-help`} text={seriesHelp[field]} />
                                    </div>
                                    <YesNoToggle name={field} value={formData[field]} onChange={(value) => update(field, value)} />
                                </Col>
                            ))}
                        </Row>

                        <div className="d-flex gap-2">
                            <Button type="submit" disabled={isSubmitting}>
                                {isSubmitting && <Spinner size="sm" className="me-2" />}
                                {mode === "create" ? "Create podcast" : "Save changes"}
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
