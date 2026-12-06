// The URLs of the SPA routes and of the API, in one place. The route patterns in App.tsx use the same shape.

export const paths = {
    home: () => "/",
    /** The login and the registration are pages of the app, but their forms post to the server routes of the same URL. */
    login: () => "/login",
    register: () => "/register",
    seriesNew: () => "/create",
    seriesDetail: (seriesId: string) => `/series/${seriesId}`,
    seriesEdit: (seriesId: string) => `/series/edit/${seriesId}`,
    /** The id is the id of the series that gets the episode. */
    episodeNew: (seriesId: string) => `/episode/add/${seriesId}`,
    episodeEdit: (episodeId: string) => `/episode/edit/${episodeId}`,
    persons: () => "/persons",
    personNew: () => "/person/create",
    personEdit: (personId: string) => `/person/edit/${personId}`,
};

export const api = {
    seriesList: () => "/api/series",
    seriesCreate: () => "/api/series",
    series: (seriesId: string) => `/api/series/${seriesId}`,
    seriesDetails: (seriesId: string) => `/api/series/${seriesId}/details`,
    /** The RSS feed as a download named "<title>.xml". */
    seriesRss: (seriesId: string) => `/api/series/${seriesId}/rss`,
    episodeCreate: (seriesId: string) => `/api/series/${seriesId}/episodes`,
    episode: (episodeId: string) => `/api/episodes/${episodeId}`,
    persons: () => "/api/persons",
    person: (personId: string) => `/api/persons/${personId}`,
    seriesPublish: (seriesId: string) => `/api/series/${seriesId}/publish`,
    seriesUnpublish: (seriesId: string) => `/api/series/${seriesId}/unpublish`,
    episodePublish: (episodeId: string) => `/api/episodes/${episodeId}/publish`,
    episodeUnpublish: (episodeId: string) => `/api/episodes/${episodeId}/unpublish`,
    seriesCover: (seriesId: string) => `/api/series/${seriesId}/cover`,
    episodeCover: (episodeId: string) => `/api/episodes/${episodeId}/cover`,
    episodeRadioplay: (episodeId: string) => `/api/episodes/${episodeId}/radioplay`,
};
