import { Badge, Button, Card, Col, Row, Table } from "react-bootstrap";
import { useState } from "react";
import { Link, useParams } from "react-router";
import CoverUploadCard from "../components/CoverUploadCard";
import LoadFailedAlert from "../components/LoadFailedAlert";
import LoadingCard from "../components/LoadingCard";
import PersonAvatar from "../components/PersonAvatar";
import MediaCell from "../components/MediaCell";
import StatusBadge from "../components/StatusBadge";
import { api, paths } from "../spa/paths";
import { useUserConfig } from "../spa/config";
import { useApiResource } from "../spa/useApiResource";
import type { SeriesDetails } from "../types/series";
import { changePublication } from "../utils/publication";
import { capitalize, formatCategory, formatDate, formatDateTime } from "../utils/format";
import LinkButton from "../components/LinkButton";

const yesNo = (value: boolean): string => (value ? "Yes" : "No");

/**
 * The detail page of a podcast (/series/:seriesId): its data and the list of all its episodes, loaded from the API.
 */
export default function SeriesDetailPage() {
    const { seriesId = "" } = useParams();
    const { csrfTokens } = useUserConfig();
    const [reloadKey, setReloadKey] = useState(0);
    const [busy, setBusy] = useState(false);
    const state = useApiResource<SeriesDetails>(api.seriesDetails(seriesId), reloadKey);

    const togglePublication = async (url: string, token: string, subject: string, publishing: boolean) => {
        setBusy(true);
        if (await changePublication(url, token, subject, publishing)) {
            setReloadKey((key) => key + 1);
        }
        setBusy(false);
    };

    if (state.status === "loading") {
        return <LoadingCard text="Loading the podcast…" />;
    }

    if (state.status === "failed") {
        return <LoadFailedAlert subject="Podcast" notFound={state.notFound} backTo={paths.home()} backLabel="Back to the list" />;
    }

    const series = state.data;
    const details: [string, string][] = [
        ["Language", series.language],
        ["Type", capitalize(series.type)],
        ["Category", formatCategory(series.category, series.parentCategory)],
        ["Author", series.author ?? "–"],
        ["Owner", [series.ownerName, series.ownerEmail].filter(Boolean).join(", ") || "–"],
        ["Website", series.websiteUrl ?? "–"],
        ["Copyright", series.copyright ?? "–"],
        ["Update frequency", series.frequency ?? "–"],
        ["TTL", `${series.ttl} minutes`],
        ["Explicit / Complete", `${yesNo(series.explicit)} / ${yesNo(series.complete)}`],
        ["Locked / Blocked", `${yesNo(series.locked)} / ${yesNo(series.blocked)}`],
        ["Publication date", formatDateTime(series.publishedAt)],
        ["Created / Updated", `${formatDateTime(series.createdAt)} / ${formatDateTime(series.updatedAt)}`],
    ];

    return (
        <>
            <title>{`${series.title} | Podcast Management`}</title>
            <div className="mb-2">
                <Link to={paths.home()} className="small">
                    ‹ All podcasts
                </Link>
            </div>

            <Card className="shadow-sm mb-4">
                <Card.Header className="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <h1 className="h4 mb-0">
                            {series.title} <StatusBadge status={series.status} />
                        </h1>
                        <div className="small text-body-secondary">{series.slug}</div>
                    </div>
                    <div className="d-flex gap-2">
                        {series.status === "published" ? (
                            <Button
                                size="sm"
                                variant="outline-warning"
                                disabled={busy}
                                onClick={() => togglePublication(api.seriesUnpublish(series.id), csrfTokens.series, "Podcast", false)}
                            >
                                Unpublish
                            </Button>
                        ) : (
                            <Button
                                size="sm"
                                variant="success"
                                disabled={busy}
                                onClick={() => togglePublication(api.seriesPublish(series.id), csrfTokens.series, "Podcast", true)}
                            >
                                Publish
                            </Button>
                        )}
                        <LinkButton to={paths.seriesEdit(series.id)} variant="outline-primary" size="sm">
                            Edit
                        </LinkButton>
                        <LinkButton to={paths.episodeNew(series.id)} variant="outline-success" size="sm">
                            Add Episode
                        </LinkButton>
                    </div>
                </Card.Header>
                <Card.Body>
                    {series.description !== "" && <p style={{ whiteSpace: "pre-line" }}>{series.description}</p>}
                    <Row as="dl" className="mb-0 mt-3 small text-body-secondary">
                        {details.map(([label, value]) => (
                            <Col key={label} sm={6} lg={4} className="mb-2">
                                <dt className="text-body-secondary fw-normal">{label}</dt>
                                <dd className="mb-0">{value}</dd>
                            </Col>
                        ))}
                    </Row>
                    {series.people.length > 0 && (
                        <div className="mt-3">
                            <div className="small text-body-secondary mb-2">People</div>
                            <div className="d-flex flex-wrap gap-3">
                                {series.people.map((credit, index) => (
                                    <div key={`${credit.personId}-${credit.group}-${credit.role}-${index}`} className="d-flex align-items-center gap-2">
                                        <PersonAvatar img={credit.img} />
                                        <div className="lh-sm">
                                            <div className="fw-semibold">
                                                {credit.href ? (
                                                    <a href={credit.href} target="_blank" rel="noreferrer">
                                                        {credit.name}
                                                    </a>
                                                ) : (
                                                    credit.name
                                                )}
                                            </div>
                                            <div className="small text-body-secondary">{credit.role}</div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                    {series.keywords.length > 0 && (
                        <div className="mt-2 d-flex flex-wrap gap-1">
                            {series.keywords.map((keyword) => (
                                <Badge key={keyword} bg="info">
                                    {keyword}
                                </Badge>
                            ))}
                        </div>
                    )}
                </Card.Body>
            </Card>

            <CoverUploadCard
                key={series.id}
                subject="podcast"
                collapsible
                uploadUrl={api.seriesCover(series.id)}
                csrfToken={csrfTokens.media}
                cover={series.cover}
                defaultPath={series.preferredPath}
            />

            <div className="d-flex align-items-center justify-content-between mb-2 mt-4">
                <h2 className="h5 mb-0">Episodes ({series.episodes.length})</h2>
            </div>

            {series.episodes.length === 0 ? (
                <Card body className="text-center text-body-secondary py-5">
                    <p className="mb-3">This podcast has no episodes yet.</p>
                    <LinkButton to={paths.episodeNew(series.id)} variant="outline-success">
                        Add Episode
                    </LinkButton>
                </Card>
            ) : (
                <Card className="shadow-sm">
                    <Table hover responsive className="mb-0 align-middle">
                        <thead>
                            <tr>
                                <th className="text-end">Season</th>
                                <th className="text-end">No.</th>
                                <th>Title</th>
                                <th>Type</th>
                                <th>Explicit</th>
                                <th>Status</th>
                                <th className="text-center">Audio</th>
                                <th className="text-center">Image</th>
                                <th>Published</th>
                                <th>Created</th>
                                <th className="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {series.episodes.map((episode) => (
                                <tr key={episode.id}>
                                    <td className="text-end text-nowrap">{episode.seasonNumber ?? "–"}</td>
                                    <td className="text-end text-nowrap">
                                        {episode.episodeNumber ?? "–"}
                                    </td>
                                    <td className="fw-semibold">{episode.title}</td>
                                    <td>{capitalize(episode.episodeType)}</td>
                                    <td>{yesNo(episode.explicit)}</td>
                                    <td>
                                        <StatusBadge status={episode.status} />
                                    </td>
                                    <td className="text-center">
                                        <MediaCell label="Audio" file={episode.audio} />
                                    </td>
                                    <td className="text-center">
                                        <MediaCell label="Image" file={episode.image} />
                                    </td>
                                    <td className="text-nowrap">{formatDate(episode.publishedAt)}</td>
                                    <td className="text-nowrap">{formatDateTime(episode.createdAt)}</td>
                                    <td className="text-end text-nowrap">
                                        {episode.status === "published" ? (
                                            <Button
                                                size="sm"
                                                variant="outline-warning"
                                                className="me-1"
                                                disabled={busy}
                                                onClick={() => togglePublication(api.episodeUnpublish(episode.id), csrfTokens.episode, "Episode", false)}
                                            >
                                                Unpublish
                                            </Button>
                                        ) : (
                                            <Button
                                                size="sm"
                                                variant="outline-success"
                                                className="me-1"
                                                disabled={busy}
                                                onClick={() => togglePublication(api.episodePublish(episode.id), csrfTokens.episode, "Episode", true)}
                                            >
                                                Publish
                                            </Button>
                                        )}
                                        <LinkButton to={paths.episodeEdit(episode.id)} size="sm" variant="outline-primary">
                                            Edit
                                        </LinkButton>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                </Card>
            )}

            <p className="small text-body-secondary mt-2 mb-0">
                {series.episodes.length === 1 ? "1 episode" : `${series.episodes.length} episodes`} ·{" "}
                {series.episodes.filter((episode) => episode.status === "published").length} published
            </p>

            {/* A normal link: the server answers with Content-Disposition: attachment, so the browser downloads the file. */}
            <div className="mt-3">
                <Button as="a" href={api.seriesRss(series.id)} variant="outline-secondary" download>
                    <i className="bi bi-arrow-down me-2" aria-hidden="true" />
                    Download RSS
                </Button>
            </div>
        </>
    );
}
