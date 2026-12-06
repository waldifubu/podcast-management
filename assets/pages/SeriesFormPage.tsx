import { useNavigate, useParams } from "react-router";
import LoadFailedAlert from "../components/LoadFailedAlert";
import LoadingCard from "../components/LoadingCard";
import SeriesForm from "../components/SeriesForm";
import { useUserConfig } from "../spa/config";
import { api, paths } from "../spa/paths";
import { useApiResource } from "../spa/useApiResource";
import type { FormPageProps } from "../types/pages";
import type { SeriesFormValues } from "../types/series";

/**
 * Creates a series (/create), or edits one (/series/edit/:seriesId). In edit mode the page loads the current
 * values from the API first, then shows the same form, which saves with PUT instead of POST.
 */
export default function SeriesFormPage({ mode }: FormPageProps) {
    const { seriesId = "" } = useParams();
    const navigate = useNavigate();
    const { csrfTokens, categories, seriesTypes } = useUserConfig();
    const state = useApiResource<SeriesFormValues>(mode === "edit" ? api.series(seriesId) : null);

    const form = (initialValues: SeriesFormValues | null) => (
        <SeriesForm
            mode={mode}
            submitUrl={mode === "create" ? api.seriesCreate() : api.series(seriesId)}
            submitMethod={mode === "create" ? "POST" : "PUT"}
            csrfToken={csrfTokens.series}
            categories={categories}
            types={seriesTypes}
            cancelTo={mode === "create" ? paths.home() : paths.seriesDetail(seriesId)}
            onSaved={(savedId) => navigate(paths.seriesDetail(savedId))}
            initialValues={initialValues}
        />
    );

    if (mode === "create") {
        return (
            <>
                <title>Create podcast | Podcast Management</title>
                {form(null)}
            </>
        );
    }

    return (
        <>
            <title>Edit podcast | Podcast Management</title>
            {state.status === "loading" && <LoadingCard text="Loading the podcast…" />}
            {state.status === "failed" && (
                <LoadFailedAlert subject="Podcast" notFound={state.notFound} backTo={paths.home()} backLabel="Back to the list" />
            )}
            {/* The key creates a new form when the user opens another series, so the form state starts fresh. */}
            {state.status === "loaded" && <div key={seriesId}>{form(state.data)}</div>}
        </>
    );
}
