import { useState, type FormEvent } from "react";
import { Alert, Button, Card, Col, Form, Row, Spinner } from "react-bootstrap";
import { Link } from "react-router";
import Swal from "sweetalert2";
import FieldErrors from "./FieldErrors";
import InfoTooltip from "./InfoTooltip";
import KeywordInput from "./KeywordInput";
import PersonCreditsEditor from "./PersonCreditsEditor";
import YesNoToggle from "./YesNoToggle";
import { episodeHelp, episodeTypeDescriptions } from "../content/episodeHelp";
import type { EpisodeFormProps } from "../types/components";
import type { EpisodeField, EpisodeFieldErrors, EpisodePayload, EpisodeSavedResponse, EpisodeType } from "../types/episode";
import { http } from "../spa/http";
import { handleSaveError } from "../utils/api";
import LinkButton from "./LinkButton";

/**
 * The episode form, used to add an episode and to edit one. Fields and layout follow EpisodeCreate.tsx of the old
 * project, without the cover and file upload.
 */
export default function EpisodeForm({
    mode,
    series,
    submitUrl,
    submitMethod,
    csrfToken,
    episodeTypes,
    onSaved,
    initialValues,
}: EpisodeFormProps) {
    const [episodeNumber, setEpisodeNumber] = useState(initialValues.episodeNumber === null ? "" : String(initialValues.episodeNumber));
    const [seasonNumber, setSeasonNumber] = useState(initialValues.seasonNumber === null ? "" : String(initialValues.seasonNumber));
    const [seasonName, setSeasonName] = useState(initialValues.seasonName);
    const [explicit, setExplicit] = useState(initialValues.explicit);
    const [title, setTitle] = useState(initialValues.title);
    const [description, setDescription] = useState(initialValues.description);
    const [content, setContent] = useState(initialValues.content);
    const [publishedAt, setPublishedAt] = useState(initialValues.publishedAt ?? "");
    const [keywords, setKeywords] = useState<string[]>(initialValues.keywords);
    const [episodeType, setEpisodeType] = useState<EpisodeType>(initialValues.episodeType);
    const [author, setAuthor] = useState(initialValues.author);
    const [guests, setGuests] = useState(initialValues.guests);
    const [errors, setErrors] = useState<EpisodeFieldErrors>({});
    const [isSubmitting, setIsSubmitting] = useState(false);

    const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setIsSubmitting(true);
        setErrors({});

        const payload: EpisodePayload = {
            _token: csrfToken,
            episodeNumber: episodeNumber.trim() === "" ? null : Number(episodeNumber),
            seasonNumber: seasonNumber.trim() === "" ? null : Number(seasonNumber),
            seasonName,
            explicit,
            title,
            description,
            content,
            publishedAt: publishedAt === "" ? null : publishedAt,
            keywords,
            episodeType,
            author,
            guests,
        };

        try {
            await http.request<EpisodeSavedResponse>({ url: submitUrl, method: submitMethod, data: payload });
            await Swal.fire({
                icon: "success",
                title: mode === "create" ? "Episode created" : "Episode saved",
                text: mode === "create" ? `"${title}" was saved as a draft of "${series.title}".` : `"${title}" was saved.`,
                showConfirmButton: false,
                timer: 2000,
            });
            onSaved();
        } catch (error) {
            setErrors(await handleSaveError<EpisodeField>(error, "episode"));
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <Card className="shadow-sm">
                <Card.Header>
                    <div className="d-flex flex-wrap justify-content-between align-items-end gap-2">
                        <div>
                            <h1 className="h4 mb-0">{mode === "create" ? "Add Episode" : "Edit Episode"}</h1>
                            <div className="small text-body-secondary">
                                {mode === "create" ? "to" : "of"} <Link to={series.detailPath}>{series.title}</Link>
                            </div>
                        </div>
                        <div className="text-body-secondary">
                            {series.episodeCount} {series.episodeCount === 1 ? "episode" : "episodes"}
                        </div>
                    </div>
                </Card.Header>
                <Card.Body>
                    <Form noValidate onSubmit={handleSubmit}>
                        <Row className="align-items-end">
                            <Form.Group as={Col} xs={6} md={2} className="mb-3" controlId="seasonNumber">
                                <Form.Label>
                                    Season <InfoTooltip id="season-number-help" text={episodeHelp.seasonNumber} />
                                </Form.Label>
                                <Form.Control
                                    type="number"
                                    min={1}
                                    step={1}
                                    value={seasonNumber}
                                    onChange={(event) => setSeasonNumber(event.target.value)}
                                    isInvalid={!!errors.seasonNumber}
                                />
                                <FieldErrors errors={errors.seasonNumber} />
                            </Form.Group>
                            <Form.Group as={Col} xs={6} md={3} className="mb-3" controlId="seasonName">
                                <Form.Label>
                                    Season title <InfoTooltip id="season-name-help" text={episodeHelp.seasonName} />
                                </Form.Label>
                                <Form.Control
                                    value={seasonName}
                                    onChange={(event) => setSeasonName(event.target.value)}
                                    maxLength={255}
                                    isInvalid={!!errors.seasonName}
                                />
                                <FieldErrors errors={errors.seasonName} />
                            </Form.Group>
                            <Form.Group as={Col} xs={8} md={3} className="mb-3" controlId="episodeNumber">
                                <Form.Label>
                                    Episode no. <InfoTooltip id="episode-number-help" text={episodeHelp.episodeNumber} />
                                </Form.Label>
                                <Form.Control
                                    type="number"
                                    min={1}
                                    step="any"
                                    value={episodeNumber}
                                    onChange={(event) => setEpisodeNumber(event.target.value)}
                                    isInvalid={!!errors.episodeNumber}
                                    required={series.type === "serial"}
                                />
                                <FieldErrors errors={errors.episodeNumber} />
                            </Form.Group>
                            <Col xs="auto" className="mb-3">
                                <div className="mb-1">
                                    Explicit
                                    <InfoTooltip id="episode-explicit-help" text={episodeHelp.explicit} />
                                </div>
                                <YesNoToggle name="explicit" value={explicit} onChange={setExplicit} />
                            </Col>
                        </Row>

                        <Form.Group className="mb-3" controlId="title">
                            <Form.Label>Episode title</Form.Label>
                            <Form.Control
                                value={title}
                                onChange={(event) => setTitle(event.target.value)}
                                isInvalid={!!errors.title}
                                maxLength={255}
                                required
                                autoFocus
                            />
                            <FieldErrors errors={errors.title} />
                        </Form.Group>

                        <Form.Group className="mb-3" controlId="description">
                            <Form.Label>
                                Description <small className="text-body-secondary">(text)</small>
                                <InfoTooltip id="episode-description-help" text={episodeHelp.description} />
                            </Form.Label>
                            <Form.Control
                                as="textarea"
                                rows={4}
                                value={description}
                                onChange={(event) => setDescription(event.target.value)}
                                isInvalid={!!errors.description}
                                maxLength={4000}
                                required
                            />
                            <Form.Text muted>{description.length} / 4000 characters</Form.Text>
                            <FieldErrors errors={errors.description} />
                        </Form.Group>

                        <Form.Group className="mb-3" controlId="content">
                            <Form.Label>
                                Content <small className="text-body-secondary">(like the description, but with HTML)</small>
                                <InfoTooltip id="episode-content-help" text={episodeHelp.content} />
                            </Form.Label>
                            <Form.Control
                                as="textarea"
                                rows={6}
                                className="font-monospace"
                                value={content}
                                onChange={(event) => setContent(event.target.value)}
                                isInvalid={!!errors.content}
                                required
                            />
                            <FieldErrors errors={errors.content} />
                        </Form.Group>

                        <Form.Group className="mb-3" controlId="publishedAt">
                            <Form.Label>
                                Published <InfoTooltip id="episode-published-help" text={episodeHelp.publishedAt} />
                            </Form.Label>
                            <Form.Control
                                type="date"
                                value={publishedAt}
                                onChange={(event) => setPublishedAt(event.target.value)}
                                isInvalid={!!errors.publishedAt}
                                required
                            />
                            <FieldErrors errors={errors.publishedAt} />
                        </Form.Group>

                        <Form.Group className="mb-3" controlId="keywords">
                            <Form.Label>Keywords</Form.Label>
                            <KeywordInput id="keywords" keywords={keywords} onChange={setKeywords} isInvalid={!!errors.keywords} />
                            <Form.Text muted>Example: crime, thriller, mystery, detective, maritime, radio play</Form.Text>
                            <FieldErrors errors={errors.keywords} />
                        </Form.Group>

                        <Form.Group className="mb-3" controlId="guests">
                            <Form.Label>
                                People <InfoTooltip id="episode-guests-help" text={episodeHelp.guests} />
                            </Form.Label>
                            <PersonCreditsEditor
                                id="guests"
                                credits={guests}
                                onChange={setGuests}
                                inherited={series.people}
                                inheritedLabel="Team of the podcast (taken from the podcast, always listed):"
                                addLabel="Add guest"
                                emptyText="No guests. Add a person who takes part in this episode only."
                                errors={errors.guests}
                            />
                        </Form.Group>

                        <Form.Group className="mb-3" controlId="episodeType">
                            <Form.Label>Episode type</Form.Label>
                            <Form.Select
                                value={episodeType}
                                onChange={(event) => setEpisodeType(event.target.value as EpisodeType)}
                                isInvalid={!!errors.episodeType}
                            >
                                {episodeTypes.map((type) => (
                                    <option key={type} value={type}>
                                        {episodeTypeDescriptions[type].label}
                                    </option>
                                ))}
                            </Form.Select>
                            <FieldErrors errors={errors.episodeType} />
                            <Alert variant="light" className="mt-2 mb-0 small">
                                <strong>{episodeTypeDescriptions[episodeType].label}:</strong> {episodeTypeDescriptions[episodeType].text}
                            </Alert>
                        </Form.Group>

                        <Form.Group className="mb-4" controlId="author">
                            <Form.Label>
                                Author <InfoTooltip id="episode-author-help" text={episodeHelp.author} />
                            </Form.Label>
                            <Form.Control
                                value={author}
                                onChange={(event) => setAuthor(event.target.value)}
                                isInvalid={!!errors.author}
                                maxLength={255}
                                required
                            />
                            <FieldErrors errors={errors.author} />
                        </Form.Group>

                        <Alert variant="info" className="small">
                            {episodeHelp.upload}
                        </Alert>

                        <div className="d-flex gap-2">
                            <Button type="submit" disabled={isSubmitting}>
                                {isSubmitting && <Spinner size="sm" className="me-2" />}
                                {isSubmitting ? "Submitting…" : mode === "create" ? "Create" : "Save changes"}
                            </Button>
                            <LinkButton to={series.detailPath} variant="outline-secondary">
                                Cancel
                            </LinkButton>
                        </div>
                    </Form>
                </Card.Body>
        </Card>
    );
}
