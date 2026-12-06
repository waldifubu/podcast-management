import type { MouseEvent } from "react";
import { Card, Table } from "react-bootstrap";
import { Link, useNavigate } from "react-router";
import RssIcon from "../components/RssIcon";
import LoadFailedAlert from "../components/LoadFailedAlert";
import LoadingCard from "../components/LoadingCard";
import StatusBadge from "../components/StatusBadge";
import { api, paths } from "../spa/paths";
import { useApiResource } from "../spa/useApiResource";
import type { SeriesListItem } from "../types/series";
import { formatCategory, formatDateTime } from "../utils/format";
import LinkButton from "../components/LinkButton";

/** The list of all podcasts. */
export default function HomePage() {
    const navigate = useNavigate();
    const state = useApiResource<SeriesListItem[]>(api.seriesList());

    /**
     * Opens the detail page when the user clicks anywhere in a row. Clicks on links and buttons keep their own target.
     * Keyboard users reach the detail page through the link in the title cell.
     */
    const openRow = (event: MouseEvent<HTMLTableRowElement>, path: string) => {
        if ((event.target as HTMLElement).closest("a, button")) {
            return;
        }
        if (event.ctrlKey || event.metaKey) {
            window.open(path, "_blank");
            return;
        }
        navigate(path);
    };

    return (
        <>
            <title>Podcasts | Podcast Management</title>
            <div className="d-flex align-items-center justify-content-between mb-3">
                <h1 className="h3 mb-0">Podcasts</h1>
                <div className="d-flex gap-2">
                    <LinkButton to={paths.personNew()} variant="outline-primary">
                        <i className="bi bi-person-circle me-2" aria-hidden="true" />
                        Create Person
                    </LinkButton>
                    <LinkButton to={paths.seriesNew()} variant="outline-primary">
                        <RssIcon className="me-2" />
                        Create Podcast
                    </LinkButton>
                </div>
            </div>

            {state.status === "loading" && <LoadingCard text="Loading the podcasts…" />}
            {state.status === "failed" && (
                <LoadFailedAlert subject="Podcast list" notFound={false} backTo={paths.home()} backLabel="Try again" />
            )}
            {state.status === "loaded" && state.data.length === 0 && (
                <Card body className="text-center text-body-secondary py-5">
                    <p className="mb-3">There are no podcasts yet.</p>
                    <LinkButton to={paths.seriesNew()} variant="outline-primary">
                        Create the first podcast
                    </LinkButton>
                </Card>
            )}
            {state.status === "loaded" && state.data.length > 0 && (
                <Card className="shadow-sm">
                    <Table hover responsive className="mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>Title</th>
                                <th>Status</th>
                                <th>Language</th>
                                <th>Category</th>
                                <th>Created</th>
                                <th className="text-end">Episodes</th>
                                <th className="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {state.data.map((item) => (
                                <tr key={item.id} className="row-link" onClick={(event) => openRow(event, paths.seriesDetail(item.id))}>
                                    <td>
                                        <Link to={paths.seriesDetail(item.id)} className="fw-semibold text-body text-decoration-none">
                                            {item.title}
                                        </Link>
                                        <div className="small text-body-secondary">{item.slug}</div>
                                    </td>
                                    <td>
                                        <StatusBadge status={item.status} />
                                    </td>
                                    <td>{item.language}</td>
                                    <td>{formatCategory(item.category, item.parentCategory)}</td>
                                    <td className="text-nowrap">{formatDateTime(item.createdAt)}</td>
                                    <td className="text-end">{item.episodeCount}</td>
                                    <td className="text-end text-nowrap">
                                        <LinkButton to={paths.seriesEdit(item.id)} size="sm" variant="outline-primary" className="me-2">
                                            Edit
                                        </LinkButton>
                                        <LinkButton to={paths.episodeNew(item.id)} size="sm" variant="outline-success">
                                            Add Episode
                                        </LinkButton>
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
