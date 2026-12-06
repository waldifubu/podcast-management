import axios from "axios";

/**
 * The HTTP client of the SPA. The server answers 401 when the session has expired; the login form is a
 * server-rendered page, so the client then loads it.
 */
export const http = axios.create({
    headers: { Accept: "application/json" },
});

http.interceptors.response.use(undefined, (error: unknown) => {
    if (axios.isAxiosError(error) && error.response?.status === 401) {
        window.location.assign("/login");
    }
    return Promise.reject(error);
});
