import { lazy, Suspense, type ComponentType } from "react";
import { Container } from "react-bootstrap";
import { createBrowserRouter, Outlet, RouterProvider, type RouteObject } from "react-router";
import "./App.css";
import AppNavbar from "./components/AppNavbar";
import LoadingCard from "./components/LoadingCard";
import { AppConfigContext } from "./spa/config";
import RouteError from "./spa/RouteError";
import type { AppConfig } from "./types/app";

// Each page is a separate chunk that loads when its route is first visited. The Suspense in the layout route below
// shows a loading card while a chunk loads.
const HomePage: ComponentType = lazy(() => import("./pages/HomePage"));
const SeriesDetailPage: ComponentType = lazy(() => import("./pages/SeriesDetailPage"));
const SeriesFormPage = lazy(() => import("./pages/SeriesFormPage"));
const EpisodeFormPage = lazy(() => import("./pages/EpisodeFormPage"));
const PersonListPage: ComponentType = lazy(() => import("./pages/PersonListPage"));
const PersonFormPage = lazy(() => import("./pages/PersonFormPage"));
const NotFoundPage: ComponentType = lazy(() => import("./pages/NotFoundPage"));
const LoginPage: ComponentType = lazy(() => import("./pages/LoginPage"));
const RegisterPage: ComponentType = lazy(() => import("./pages/RegisterPage"));

/**
 * The pages for logged-in users. The server sends the app for every path (SpaController), so a reload or a deep link
 * works, and it redirects anonymous visitors to /login. The patterns match the helpers in paths.ts.
 */
const routes: RouteObject[] = [
    { path: "/", element: <HomePage /> },
    { path: "/create", element: <SeriesFormPage mode="create" /> },
    { path: "/series/:seriesId", element: <SeriesDetailPage /> },
    { path: "/series/edit/:seriesId", element: <SeriesFormPage mode="edit" /> },
    { path: "/episode/add/:seriesId", element: <EpisodeFormPage mode="create" /> },
    { path: "/episode/edit/:episodeId", element: <EpisodeFormPage mode="edit" /> },
    { path: "/persons", element: <PersonListPage /> },
    { path: "/person/create", element: <PersonFormPage mode="create" /> },
    { path: "/person/edit/:personId", element: <PersonFormPage mode="edit" /> },
    { path: "*", element: <NotFoundPage /> },
];

/**
 * The pages for anonymous visitors, without the navigation bar. Their forms post to the server routes of the same
 * URL (the firewall logs in, SecurityController and RegistrationController), and the server renders the app again.
 */
const authRoutes: RouteObject[] = [
    { path: "/login", element: <LoginPage /> },
    { path: "/register", element: <RegisterPage /> },
];

// Layouts are routes without a path: the pages are their children. While a lazy page loads, the Suspense fallback
// is shown.
const router = createBrowserRouter([
    {
        element: (
            <Suspense fallback={<LoadingCard text="Loading…" />}>
                <Outlet />
            </Suspense>
        ),
        errorElement: <RouteError />,
        children: authRoutes,
    },
    {
        // The pages for logged-in users: the navigation bar and the page in the Outlet.
        element: (
            <>
                <AppNavbar />
                <Container as="main" className="py-4">
                    <Suspense fallback={<LoadingCard text="Loading…" />}>
                        <Outlet />
                    </Suspense>
                </Container>
            </>
        ),
        errorElement: <RouteError />,
        children: routes,
    },
]);

/** The root of the SPA. index.tsx mounts it with the data of the shell page. */
export default function App(config: AppConfig) {
    return (
        <AppConfigContext value={config}>
            <RouterProvider router={router} />
        </AppConfigContext>
    );
}
