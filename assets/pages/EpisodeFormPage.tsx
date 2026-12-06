import { useNavigate, useParams } from "react-router";
import CoverUploadCard from "../components/CoverUploadCard";
import RadioplayUploadCard from "../components/RadioplayUploadCard";
import EpisodeForm from "../components/EpisodeForm";
import LoadFailedAlert from "../components/LoadFailedAlert";
import LoadingCard from "../components/LoadingCard";
import { useUserConfig } from "../spa/config";
import { api, paths } from "../spa/paths";
import { useApiResource } from "../spa/useApiResource";
import type { EpisodeFormValues, EpisodeResource, EpisodeSeriesSummary } from "../types/episode";
import type { FormPageProps } from "../types/pages";
import type { SeriesDetails } from "../types/series";

/** Today in the local time zone, as the value of an input of type date. */
const today = (): string => {
    const now = new Date();
    return new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 10);
};

/** The number after the highest existing episode number, or 1. */
const nextEpisodeNumber = (series: SeriesDetails): number =>
    Math.floor(Math.max(series.episodes.length, ...series.episodes.map((episode) => episode.episodeNumber ?? 0))) + 1;

/**
 * Adds an episode (/episode/add/:seriesId), or edits one (/episode/edit/:episodeId).
 * The page loads the episode in edit mode, then its series (the URL has only the episode id), then it shows
 * the same form in both modes. The form saves with PUT in edit mode, with POST in create mode.
 */
export default function EpisodeFormPage({ mode }: FormPageProps) {
    const params = useParams();
    const episodeId = params.episodeId ?? "";
    const navigate = useNavigate();
    const { csrfTokens, episodeTypes } = useUserConfig();
    const episodeState = useApiResource<EpisodeResource>(mode === "edit" ? api.episode(episodeId) : null);
    const seriesId = mode === "create" ? (params.seriesId ?? "") : episodeState.status === "loaded" ? episodeState.data.seriesId : "";
    const seriesState = useApiResource<SeriesDetails>(seriesId === "" ? null : api.seriesDetails(seriesId));

    const title = <title>{`${mode === "create" ? "Add episode" : "Edit episode"} | Podcast Management`}</title>;

    // The series is loaded after the episode in edit mode: until then, seriesId is empty and seriesState keeps "loading".
    if (mode === "edit" && episodeState.status === "failed") {
        return <LoadFailedAlert subject="Episode" notFound={episodeState.notFound} backTo={paths.home()} backLabel="Back to the list" />;
    }

    if (seriesState.status === "loading" || (mode === "edit" && episodeState.status === "loading")) {
        return (
            <>
                {title}
                <LoadingCard text={mode === "create" ? "Loading the podcast…" : "Loading the episode…"} />
            </>
        );
    }

    if (seriesState.status === "failed") {
        return <LoadFailedAlert subject="Podcast" notFound={seriesState.notFound} backTo={paths.home()} backLabel="Back to the list" />;
    }

    const seriesData = seriesState.data;
    const series: EpisodeSeriesSummary = {
        title: seriesData.title,
        type: seriesData.type,
        explicit: seriesData.explicit,
        author: seriesData.author ?? "",
        episodeCount: seriesData.episodes.length,
        people: seriesData.people,
        detailPath: paths.seriesDetail(seriesId),
    };

    const initialValues: EpisodeFormValues =
        mode === "edit" && episodeState.status === "loaded"
            ? episodeState.data.values
            : {
                  episodeNumber: nextEpisodeNumber(seriesData),
                  seasonNumber: null,
                  seasonName: "",
                  explicit: seriesData.explicit,
                  title: "",
                  description: "",
                  content: "",
                  publishedAt: today(),
                  keywords: [],
                  episodeType: "full",
                  author: seriesData.author ?? "",
                  guests: [],
              };

    return (
        <>
            {title}
            <EpisodeForm
                key={`${seriesId}/${episodeId}`}
                mode={mode}
                series={series}
                submitUrl={mode === "create" ? api.episodeCreate(seriesId) : api.episode(episodeId)}
                submitMethod={mode === "create" ? "POST" : "PUT"}
                csrfToken={csrfTokens.episode}
                episodeTypes={episodeTypes}
                onSaved={() => navigate(paths.seriesDetail(seriesId))}
                initialValues={initialValues}
            />
            {mode === "edit" && episodeState.status === "loaded" && (
                <CoverUploadCard
                    key={episodeId}
                    uploadUrl={api.episodeCover(episodeId)}
                    csrfToken={csrfTokens.media}
                    cover={episodeState.data.cover}
                    defaultPath={seriesData.preferredPath}
                />
            )}
            {mode === "edit" && episodeState.status === "loaded" && (
                <RadioplayUploadCard
                    key={`radioplay-${episodeId}`}
                    uploadUrl={api.episodeRadioplay(episodeId)}
                    csrfToken={csrfTokens.media}
                    radioplay={episodeState.data.radioplay}
                    defaultPath={seriesData.preferredPath}
                />
            )}
        </>
    );
}
