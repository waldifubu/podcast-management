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
};

export const api = {
    seriesList: () => "/api/series",
    seriesCreate: () => "/api/series",
    series: (seriesId: string) => `/api/series/${seriesId}`,
    seriesDetails: (seriesId: string) => `/api/series/${seriesId}/details`,
    episodeCreate: (seriesId: string) => `/api/series/${seriesId}/episodes`,
    episode: (episodeId: string) => `/api/episodes/${episodeId}`,
    episodeCover: (episodeId: string) => `/api/episodes/${episodeId}/cover`,
};
